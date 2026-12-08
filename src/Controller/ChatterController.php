<?php

declare(strict_types=1);

namespace App\Controller;

use App\Core\Chatter\ChatterFiles;
use App\Core\Chatter\RecordResolver;
use App\Entity\Company;
use App\Entity\Module;
use App\Entity\RecordActivity;
use App\Entity\RecordAttachment;
use App\Entity\RecordMessage;
use App\Entity\User;
use App\Routing\RouteRequirements;
use App\Shared\Enum\ActivityKind;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Fil d'activité des fiches du moteur : notes internes (mentions, pièces
 * jointes), activités planifiées (à faire, appel, réunion…) et historique des
 * modifications tiré du journal d'audit. Visible et alimenté par quiconque
 * voit la fiche ; « Mes activités » rassemble ce qui est attribué à chacun.
 *
 * Une personne mentionnée, ou à qui l'on attribue une activité, en est avertie
 * par un message direct de la Discussion quand ce module est installé.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(path: '/api/chatter', name: 'chatter_')]
class ChatterController extends AbstractController
{
    private const RECORD = '/records/{module}/{resource}/{id}';
    private const RECORD_REQ = ['module' => '[a-z][a-z0-9_]*', 'resource' => '[a-z][a-z0-9-]*', 'id' => RouteRequirements::UUID];
    /** Champs techniques absents de l'historique. */
    private const HIDDEN = ['createdAt', 'updatedAt', 'createdBy', 'updatedBy', 'position', 'company', 'id'];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly RecordResolver $records,
        private readonly ChatterFiles $files,
        private readonly \App\Core\Notification\Notifier $notifier,
    ) {
    }

    #[Route(path: self::RECORD, name: 'record', requirements: self::RECORD_REQ, methods: ['GET'])]
    public function record(string $module, string $resource, string $id, Request $request): Response
    {
        $record = $this->resolveOr404($module, $resource, $id, $request);
        $me = $this->getUserOrThrow();

        $items = [];
        /** @var RecordMessage $message */
        foreach ($this->em->getRepository(RecordMessage::class)->findBy(['recordId' => $id, 'resourceKey' => $record['key']], ['createdAt' => 'DESC'], 200) as $message) {
            $items[] = ['type' => 'message', 'at' => $message->getCreatedAt()?->format(\DATE_ATOM)] + $this->message($message, $me);
        }
        $open = [];
        /** @var RecordActivity $activity */
        foreach ($this->em->getRepository(RecordActivity::class)->findBy(['recordId' => $id, 'resourceKey' => $record['key']], ['dueDate' => 'ASC']) as $activity) {
            if ($activity->isDone()) {
                $items[] = ['type' => 'activity', 'at' => $activity->getDoneAt()->format(\DATE_ATOM)] + $this->activity($activity, $me);
            } else {
                $open[] = $this->activity($activity, $me);
            }
        }
        foreach ($this->history($id, $record['fields']) as $entry) {
            $items[] = $entry;
        }
        usort($items, static fn (array $a, array $b) => strcmp((string) $b['at'], (string) $a['at']));

        return $this->json([
            'record' => ['key' => $record['key'], 'id' => $id, 'label' => $record['label'], 'route' => $record['route']],
            'activities' => $open,
            'timeline' => array_slice($items, 0, 300),
            'kinds' => array_map(static fn (ActivityKind $k) => $k->value, ActivityKind::cases()),
        ]);
    }

    #[Route(path: self::RECORD.'/messages', name: 'post', requirements: self::RECORD_REQ, methods: ['POST'])]
    public function post(string $module, string $resource, string $id, Request $request): Response
    {
        $record = $this->resolveOr404($module, $resource, $id, $request);
        $me = $this->getUserOrThrow();
        // Formulaire (fichiers joints) ou JSON.
        $multipart = !str_contains((string) $request->headers->get('Content-Type'), 'json');
        $data = $multipart ? $request->request->all() : (json_decode($request->getContent(), true) ?: []);
        $body = is_string($data['body'] ?? null) ? $data['body'] : null;
        if (null !== $body && mb_strlen($body) > RecordMessage::BODY_MAX) {
            return $this->refuse('chatter.message.too_long');
        }
        /** @var list<UploadedFile> $uploads */
        $uploads = array_values(array_filter((array) ($multipart ? $request->files->get('files', []) : []), static fn ($f) => $f instanceof UploadedFile));
        if (count($uploads) > ChatterFiles::MAX_FILES) {
            return $this->refuse('chatter.file.too_many');
        }
        foreach ($uploads as $upload) {
            if (null !== ($error = $this->files->refusal($upload))) {
                return $this->refuse($error);
            }
        }
        if ((null === $body || '' === trim($body)) && [] === $uploads) {
            return $this->refuse('chatter.message.empty');
        }

        $company = $this->currentCompany($request, $this->em);
        $mentioned = $this->mentionable(array_values(array_filter((array) ($data['mentions'] ?? []), 'is_string')), $company, $me, $module);
        $message = (new RecordMessage())->setRecord($record['key'], $id)->setAuthor($me)->setBody($body)->setMentions(array_map(static fn (User $u) => (string) $u->getId(), $mentioned));
        foreach ($uploads as $upload) {
            $message->addAttachment($this->files->store($upload));
        }
        $this->em->persist($message);
        $this->em->flush();
        foreach ($mentioned as $user) {
            $this->notify($me, $user, 'chatter.notify.mention', $record, (string) $body);
        }

        return $this->json(['type' => 'message', 'at' => $message->getCreatedAt()?->format(\DATE_ATOM)] + $this->message($message, $me), 201);
    }

    #[Route(path: '/messages/{id}', name: 'message_update', requirements: ['id' => RouteRequirements::UUID], methods: ['PUT'])]
    public function updateMessage(string $id, Request $request): Response
    {
        $message = $this->ownMessage($id, $request);
        $body = (json_decode($request->getContent(), true) ?: [])['body'] ?? null;
        if (!is_string($body) || ('' === trim($body) && $message->getAttachments()->isEmpty())) {
            return $this->refuse('chatter.message.empty');
        }
        if (mb_strlen($body) > RecordMessage::BODY_MAX) {
            return $this->refuse('chatter.message.too_long');
        }
        $message->setBody($body)->setEditedAt(new \DateTime());
        $this->em->flush();

        return $this->json(['type' => 'message', 'at' => $message->getCreatedAt()?->format(\DATE_ATOM)] + $this->message($message, $this->getUserOrThrow()));
    }

    #[Route(path: '/messages/{id}', name: 'message_delete', requirements: ['id' => RouteRequirements::UUID], methods: ['DELETE'])]
    public function deleteMessage(string $id, Request $request): Response
    {
        $message = $this->ownMessage($id, $request);
        foreach ($message->getAttachments() as $attachment) {
            $this->files->remove($attachment);
        }
        $this->em->remove($message);
        $this->em->flush();

        return new Response(null, Response::HTTP_NO_CONTENT);
    }

    #[Route(path: self::RECORD.'/activities', name: 'plan', requirements: self::RECORD_REQ, methods: ['POST'])]
    public function plan(string $module, string $resource, string $id, Request $request): Response
    {
        $record = $this->resolveOr404($module, $resource, $id, $request);
        $me = $this->getUserOrThrow();
        $company = $this->currentCompany($request, $this->em);
        $activity = (new RecordActivity())->setRecord($record['key'], $id, $record['label'])->setCompany($company)->setAssignedTo($me);
        if (null !== ($error = $this->fill($activity, json_decode($request->getContent(), true) ?: [], $company, $module))) {
            return $error;
        }
        $this->em->persist($activity);
        $this->em->flush();
        $this->notifyAssignee($me, $activity, $record);

        return $this->json($this->activity($activity, $me), 201);
    }

    #[Route(path: '/activities/{id}', name: 'activity_update', requirements: ['id' => RouteRequirements::UUID], methods: ['PUT'])]
    public function updateActivity(string $id, Request $request): Response
    {
        [$activity, $record] = $this->editableActivity($id, $request);
        $me = $this->getUserOrThrow();
        $before = $activity->getAssignedTo()?->getId();
        if (null !== ($error = $this->fill($activity, json_decode($request->getContent(), true) ?: [], $this->currentCompany($request, $this->em), explode(':', $activity->getResourceKey())[0]))) {
            return $error;
        }
        $this->em->flush();
        if ($activity->getAssignedTo()?->getId() !== $before) {
            $this->notifyAssignee($me, $activity, $record);
        }

        return $this->json($this->activity($activity, $me));
    }

    #[Route(path: '/activities/{id}/done', name: 'activity_done', requirements: ['id' => RouteRequirements::UUID], methods: ['POST'])]
    public function done(string $id, Request $request): Response
    {
        [$activity] = $this->editableActivity($id, $request);
        $me = $this->getUserOrThrow();
        $feedback = (json_decode($request->getContent(), true) ?: [])['feedback'] ?? null;
        $activity->markDone($me, is_string($feedback) ? mb_substr($feedback, 0, 5000) : null);
        $this->em->flush();

        return $this->json(['type' => 'activity', 'at' => $activity->getDoneAt()->format(\DATE_ATOM)] + $this->activity($activity, $me));
    }

    #[Route(path: '/activities/{id}', name: 'activity_delete', requirements: ['id' => RouteRequirements::UUID], methods: ['DELETE'])]
    public function deleteActivity(string $id, Request $request): Response
    {
        [$activity] = $this->editableActivity($id, $request);
        $this->em->remove($activity);
        $this->em->flush();

        return new Response(null, Response::HTTP_NO_CONTENT);
    }

    /**
     * Mes activités (ou celles d'un autre, pour un administrateur) : en retard,
     * aujourd'hui, à venir ; le lien ouvre la fiche.
     */
    #[Route(path: '/activities', name: 'mine', methods: ['GET'])]
    public function mine(Request $request): Response
    {
        $me = $this->getUserOrThrow();
        $state = (string) $request->query->get('state', 'open');
        $today = (new \DateTimeImmutable('today'))->format('Y-m-d');
        $qb = $this->em->createQueryBuilder()->select('a')->from(RecordActivity::class, 'a')
            ->where('a.assignedTo = :me AND a.doneAt IS NULL')->setParameter('me', $me)
            ->orderBy('a.dueDate', 'ASC')->setMaxResults(200);
        match ($state) {
            'late' => $qb->andWhere('a.dueDate < :today')->setParameter('today', $today),
            'today' => $qb->andWhere('a.dueDate = :today')->setParameter('today', $today),
            'upcoming' => $qb->andWhere('a.dueDate > :today')->setParameter('today', $today),
            default => null,
        };
        $rows = array_map(fn (RecordActivity $a) => $this->activity($a, $me) + [
            'record' => ['key' => $a->getResourceKey(), 'id' => $a->getRecordId(), 'label' => $a->getRecordLabel(), 'route' => '/'.str_replace(':', '/', $a->getResourceKey()).'/'.$a->getRecordId()],
            'module' => explode(':', $a->getResourceKey())[0],
        ], $qb->getQuery()->getResult());

        $counts = $this->em->getConnection()->fetchAssociative(
            'SELECT SUM(CASE WHEN due_date < :t THEN 1 ELSE 0 END) AS late, SUM(CASE WHEN due_date = :t THEN 1 ELSE 0 END) AS today, SUM(CASE WHEN due_date > :t THEN 1 ELSE 0 END) AS upcoming
             FROM record_activities WHERE assigned_to_id = :me AND done_at IS NULL',
            ['t' => $today, 'me' => (string) $me->getId()],
        ) ?: [];

        return $this->json(['data' => $rows, 'counts' => ['late' => (int) ($counts['late'] ?? 0), 'today' => (int) ($counts['today'] ?? 0), 'upcoming' => (int) ($counts['upcoming'] ?? 0)]]);
    }

    #[Route(path: '/attachments/{id}', name: 'attachment', requirements: ['id' => RouteRequirements::UUID], methods: ['GET'])]
    public function attachment(string $id, Request $request): Response
    {
        $attachment = $this->em->getRepository(RecordAttachment::class)->find($id);
        $message = $attachment?->getMessage();
        if (null === $message) {
            throw $this->createNotFoundException();
        }
        [$module, $resource] = explode(':', $message->getResourceKey()) + [1 => ''];
        $this->resolveOr404($module, $resource, $message->getRecordId(), $request);
        $path = $this->files->absolutePath($attachment);
        if (null === $path) {
            throw $this->createNotFoundException();
        }
        $inline = $attachment->isImage() || 'application/pdf' === $attachment->getMimeType();
        $response = new BinaryFileResponse($path);
        $response->headers->set('Content-Type', $inline ? $attachment->getMimeType() : 'application/octet-stream');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Content-Security-Policy', "default-src 'none'; sandbox");
        $response->headers->set('Cache-Control', 'private, max-age=3600');
        $ascii = (string) preg_replace('/[^\x20-\x7E]/', '_', $attachment->getName());
        $response->setContentDisposition($inline && !$request->query->getBoolean('download') ? ResponseHeaderBag::DISPOSITION_INLINE : ResponseHeaderBag::DISPOSITION_ATTACHMENT, $attachment->getName(), str_replace(['/', '\\', '%'], '_', $ascii));

        return $response;
    }

    /** Personnes à mentionner ou à qui attribuer une activité : utilisateurs actifs de la société. */
    #[Route(path: '/users', name: 'users', methods: ['GET'])]
    public function users(Request $request): Response
    {
        $me = $this->getUserOrThrow();
        $company = $this->currentCompany($request, $this->em);
        $q = mb_strtolower(trim((string) $request->query->get('q', '')));
        $qb = $this->em->createQueryBuilder()->select('u')->from(User::class, 'u')->where('u.isActive = true')->orderBy('u.firstName')->addOrderBy('u.lastName')->setMaxResults(50);
        if (null !== $company) {
            $qb->join('u.authorizedCompanies', 'c')->andWhere('c = :company')->setParameter('company', $company);
        }
        if ('' !== $q) {
            $qb->andWhere('LOWER(u.firstName) LIKE :q OR LOWER(u.lastName) LIKE :q OR LOWER(u.email) LIKE :q')->setParameter('q', '%'.$q.'%');
        }

        $module = (string) $request->query->get('module', '');
        $users = array_values(array_filter($qb->getQuery()->getResult(), static fn (User $u) => $u->getId() !== $me->getId() && ('' === $module || $u->isAdmin() || ($u->getModuleAccess($module)?->hasAtLeastAccessLevel('READ') ?? false))));
        // Soi-même toujours en tête : un administrateur n'est pas forcément parmi
        // les comptes autorisés de la société affichée, et la liste est bornée.
        $matchesMe = '' === $q || str_contains(mb_strtolower($me->getFirstName().' '.$me->getLastName().' '.$me->getEmail()), $q);
        if ($matchesMe) {
            array_unshift($users, $me);
        }
        // Homonymes : l'adresse email les distingue dans la liste.
        $names = array_count_values(array_map(static fn (User $u): string => self::person($u)['name'], $users));

        return $this->json(array_map(static fn (User $u) => self::person($u) + ['me' => $u->getId() === $me->getId()] + ($names[self::person($u)['name']] > 1 ? ['detail' => $u->getEmail()] : []), $users));
    }

    // ── Mécanique ───────────────────────────────────────────────────────────

    /** @return array<string, mixed> */
    private function resolveOr404(string $module, string $resource, string $id, Request $request): array
    {
        $record = $this->records->resolve($module, $resource, $id, $request->getLocale(), $this->currentCompany($request, $this->em));
        if (null === $record) {
            throw $this->createNotFoundException($this->getTranslator()->trans('chatter.record.not_found', [], 'validators'));
        }

        return $record;
    }

    private function ownMessage(string $id, Request $request): RecordMessage
    {
        $message = $this->em->getRepository(RecordMessage::class)->find($id);
        if (!$message instanceof RecordMessage) {
            throw $this->createNotFoundException();
        }
        [$module, $resource] = explode(':', $message->getResourceKey()) + [1 => ''];
        $this->resolveOr404($module, $resource, $message->getRecordId(), $request);
        $me = $this->getUserOrThrow();
        if ($message->getAuthor()?->getId() !== $me->getId() && !$me->isAdmin()) {
            throw $this->createAccessDeniedException($this->getTranslator()->trans('chatter.message.not_yours', [], 'validators'));
        }

        return $message;
    }

    /** @return array{0: RecordActivity, 1: array<string, mixed>} */
    private function editableActivity(string $id, Request $request): array
    {
        $activity = $this->em->getRepository(RecordActivity::class)->find($id);
        if (!$activity instanceof RecordActivity) {
            throw $this->createNotFoundException();
        }
        [$module, $resource] = explode(':', $activity->getResourceKey()) + [1 => ''];
        $record = $this->resolveOr404($module, $resource, $activity->getRecordId(), $request);
        $me = $this->getUserOrThrow();
        if (!in_array($me->getId(), [$activity->getAssignedTo()?->getId(), $activity->getCreatedBy()?->getId()], true) && !$me->isAdmin()) {
            throw $this->createAccessDeniedException($this->getTranslator()->trans('chatter.activity.not_yours', [], 'validators'));
        }
        if ($activity->isDone()) {
            throw new \Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException($this->getTranslator()->trans('chatter.activity.done', [], 'validators'));
        }

        return [$activity, $record];
    }

    /** @param array<string, mixed> $data */
    private function fill(RecordActivity $activity, array $data, ?Company $company, string $module): ?Response
    {
        if (array_key_exists('kind', $data)) {
            $kind = ActivityKind::tryFrom((string) $data['kind']);
            if (null === $kind) {
                return $this->refuse('chatter.activity.kind', 'kind');
            }
            $activity->setKind($kind);
        }
        if (array_key_exists('summary', $data)) {
            $activity->setSummary((string) $data['summary']);
        }
        if ('' === $activity->getSummary()) {
            $activity->setSummary($this->getTranslator()->trans('chatter_activity_kind.'.$activity->getKind()->value, [], 'enums'));
        }
        if (array_key_exists('note', $data)) {
            $activity->setNote(is_string($data['note']) ? mb_substr($data['note'], 0, 5000) : null);
        }
        if (array_key_exists('dueDate', $data)) {
            $date = is_string($data['dueDate']) ? \DateTime::createFromFormat('!Y-m-d', substr($data['dueDate'], 0, 10)) : false;
            if (false === $date) {
                return $this->refuse('chatter.activity.date', 'dueDate');
            }
            $activity->setDueDate($date);
        }
        if (null === $activity->getDueDate()) {
            $activity->setDueDate(new \DateTime('today'));
        }
        if (array_key_exists('assignedToId', $data)) {
            $users = $this->mentionable(array_values(array_filter([(string) $data['assignedToId']])), $company, null, $module);
            if ([] === $users) {
                return $this->refuse('chatter.activity.assignee', 'assignedToId');
            }
            $activity->setAssignedTo($users[0]);
        }

        return null;
    }

    /**
     * Utilisateurs actifs de la société qui lisent le module de la fiche, parmi
     * des identifiants (mentions, attribution) : on n'avertit pas d'une fiche
     * quelqu'un qui ne pourrait pas l'ouvrir.
     *
     * @param list<string> $ids
     *
     * @return list<User>
     */
    private function mentionable(array $ids, ?Company $company, ?User $except, string $module): array
    {
        $ids = array_values(array_filter(array_unique($ids), static fn (string $id) => \Symfony\Component\Uid\Uuid::isValid($id)));
        if ([] === $ids) {
            return [];
        }
        $users = [];
        foreach ($this->em->getRepository(User::class)->findBy(['id' => $ids]) as $user) {
            /** @var User $user */
            $reads = $user->isAdmin() || ($user->getModuleAccess($module)?->hasAtLeastAccessLevel('READ') ?? false);
            if ($user->isActive() && $reads && (null === $company || $user->isAdmin() || $user->isAuthorizedForCompany($company)) && $user->getId() !== $except?->getId()) {
                $users[] = $user;
            }
        }

        return $users;
    }

    /**
     * Historique de la fiche : création et modifications du journal d'audit,
     * champs nommés comme à l'écran, choix traduits.
     *
     * @param array<string, array{label: string, options: array<string, string>}> $fields
     *
     * @return list<array<string, mixed>>
     */
    private function history(string $id, array $fields): array
    {
        $rows = $this->em->getConnection()->fetchAllAssociative(
            'SELECT id, action, changes, user_id, user_label, occurred_at FROM audit_log WHERE entity_id = :id AND action IN (\'create\', \'update\') ORDER BY occurred_at DESC LIMIT 150',
            ['id' => $id],
        );
        // Auteur nommé comme ailleurs dans le fil (prénom nom), libellé de l'audit en repli.
        $ids = array_values(array_unique(array_filter(array_column($rows, 'user_id'))));
        $names = [];
        foreach ([] === $ids ? [] : $this->em->getRepository(User::class)->findBy(['id' => $ids]) as $user) {
            $names[(string) $user->getId()] = self::person($user);
        }
        $out = [];
        foreach ($rows as $row) {
            $changes = [];
            foreach (json_decode((string) ($row['changes'] ?? '[]'), true) ?: [] as $field => $pair) {
                if (in_array($field, self::HIDDEN, true) || !is_array($pair) || 2 !== count($pair)) {
                    continue;
                }
                $definition = $fields[$field] ?? null;
                [$before, $after] = array_values($pair);
                $changes[] = [
                    'field' => $field,
                    'label' => $definition['label'] ?? self::humanize($field),
                    'before' => self::display($before, $definition['options'] ?? []),
                    'after' => self::display($after, $definition['options'] ?? []),
                ];
            }
            if ('update' === $row['action'] && [] === $changes) {
                continue;
            }
            $out[] = [
                'type' => 'create' === $row['action'] ? 'created' : 'changed',
                'id' => (string) $row['id'],
                'at' => (new \DateTimeImmutable((string) $row['occurred_at']))->format(\DATE_ATOM),
                'author' => $names[(string) $row['user_id']] ?? ['id' => $row['user_id'], 'name' => (string) ($row['user_label'] ?? ''), 'initials' => self::initials((string) ($row['user_label'] ?? ''))],
                'changes' => 'create' === $row['action'] ? [] : $changes,
            ];
        }

        return $out;
    }

    private static function display(mixed $value, array $options): ?string
    {
        if (null === $value || '' === $value) {
            return null;
        }
        if (is_bool($value)) {
            return $value ? '✓' : '✗';
        }
        if (is_array($value)) {
            return isset($value['label']) || isset($value['name']) ? (string) ($value['label'] ?? $value['name']) : null;
        }
        $text = (string) $value;
        if (isset($options[$text])) {
            return $options[$text];
        }
        // Dates enregistrées par l'audit (AAAA-MM-JJT…) : la date seule si l'heure est minuit.
        if (preg_match('/^(\d{4}-\d{2}-\d{2})T00:00:00/', $text, $m)) {
            return $m[1];
        }

        return mb_strlen($text) > 140 ? mb_substr($text, 0, 139).'…' : $text;
    }

    /** @return array<string, mixed> */
    private function message(RecordMessage $message, User $me): array
    {
        return [
            'id' => $message->getId(),
            'author' => null === $message->getAuthor() ? null : self::person($message->getAuthor()),
            'body' => $message->getBody(),
            'mentions' => $message->getMentions(),
            'mentionsMe' => in_array((string) $me->getId(), $message->getMentions(), true),
            'editedAt' => $message->getEditedAt()?->format(\DATE_ATOM),
            'mine' => $message->getAuthor()?->getId() === $me->getId(),
            'attachments' => array_values(array_map(static fn (RecordAttachment $a) => [
                'id' => $a->getId(), 'name' => $a->getName(), 'mimeType' => $a->getMimeType(), 'size' => $a->getSize(),
                'image' => $a->isImage(), 'url' => '/api/chatter/attachments/'.$a->getId(),
            ], $message->getAttachments()->toArray())),
        ];
    }

    /** @return array<string, mixed> */
    private function activity(RecordActivity $activity, User $me): array
    {
        $due = $activity->getDueDate();
        $today = new \DateTimeImmutable('today');

        return [
            'id' => $activity->getId(),
            'kind' => $activity->getKind()->value,
            'summary' => $activity->getSummary(),
            'note' => $activity->getNote(),
            'dueDate' => $due?->format('Y-m-d'),
            'state' => $activity->isDone() ? 'done' : (null === $due ? 'upcoming' : match (true) {
                $due->format('Y-m-d') < $today->format('Y-m-d') => 'late',
                $due->format('Y-m-d') === $today->format('Y-m-d') => 'today',
                default => 'upcoming',
            }),
            'assignedTo' => null === $activity->getAssignedTo() ? null : self::person($activity->getAssignedTo()),
            'author' => null === $activity->getCreatedBy() ? null : self::person($activity->getCreatedBy()),
            'doneBy' => null === $activity->getDoneBy() ? null : self::person($activity->getDoneBy()),
            'doneAt' => $activity->getDoneAt()?->format(\DATE_ATOM),
            'feedback' => $activity->getFeedback(),
            'editable' => !$activity->isDone() && ($me->isAdmin() || in_array($me->getId(), [$activity->getAssignedTo()?->getId(), $activity->getCreatedBy()?->getId()], true)),
        ];
    }

    /** @return array{id: string, name: string, initials: string} */
    private static function person(User $user): array
    {
        $name = trim($user->getFirstName().' '.$user->getLastName()) ?: (string) $user->getUsername();

        return ['id' => (string) $user->getId(), 'name' => $name, 'initials' => self::initials($name), 'photo' => $user->getPhoto()];
    }

    private static function initials(string $name): string
    {
        $parts = preg_split('/\s+/u', trim($name)) ?: [];
        $letters = '';
        foreach (array_slice(array_filter($parts), 0, 2) as $part) {
            $letters .= mb_strtoupper(mb_substr($part, 0, 1));
        }

        return $letters ?: '·';
    }

    private static function humanize(string $field): string
    {
        return ucfirst(strtolower(trim((string) preg_replace('/([a-z])([A-Z])/', '$1 $2', $field))));
    }

    private function notifyAssignee(User $me, RecordActivity $activity, array $record): void
    {
        $assignee = $activity->getAssignedTo();
        if (null !== $assignee && $assignee->getId() !== $me->getId()) {
            $this->notify($me, $assignee, 'chatter.notify.activity', $record, $activity->getSummary().' · '.$activity->getDueDate()?->format('d/m/Y'));
        }
    }

    /**
     * Avertit une personne par un message direct de la Discussion (si le
     * module est installé) : qui, sur quelle fiche, un extrait, le lien.
     */
    private function notify(User $from, User $to, string $key, array $record, string $excerpt): void
    {
        $short = trim((string) preg_replace('/\s+/u', ' ', $excerpt));
        $short = mb_strlen($short) > 140 ? mb_substr($short, 0, 139).'…' : $short;
        // Centre de notifications (toujours) ; message direct de la Discussion en plus si elle est installée.
        $this->notifier->notify($to, 'chatter.notify.mention' === $key ? 'mention' : 'activity', 'chatter.notify.mention' === $key ? 'chatter.mention' : 'chatter.activity',
            ['%record%' => $record['label'], '%excerpt%' => $short], $record['route'] ?? null, $from, $from->getDefaultCompany());
        $class = 'App\\Modules\\Discuss\\Application\\Discussion';
        if (!class_exists($class) || null === $this->em->getRepository(Module::class)->findOneBy(['code' => 'discuss', 'installed' => true, 'enabled' => true])) {
            return;
        }
        try {
            $discussion = new $class($this->em);
            $channel = $discussion->openDirect($from, [$to]);
            $excerpt = trim((string) preg_replace('/\s+/u', ' ', $excerpt));
            $text = $this->getTranslator()->trans($key, ['%record%' => $record['label'], '%excerpt%' => mb_strlen($excerpt) > 280 ? mb_substr($excerpt, 0, 279).'…' : $excerpt], 'validators');
            $discussion->post($channel, $from, $text."\n".$record['route'], [(string) $to->getId()]);
            $this->em->flush();
        } catch (\Throwable $e) {
            // L'avertissement est un plus : il ne fait jamais échouer la note ou l'activité.
            $this->logErr($e);
        }
    }

    private function refuse(string $key, string $field = 'body'): Response
    {
        $message = $this->getTranslator()->trans($key, ['%max%' => ChatterFiles::MAX_FILES], 'validators');

        return $this->json(['title' => $message, 'violations' => [$field => [$message]]], Response::HTTP_UNPROCESSABLE_ENTITY);
    }
}
