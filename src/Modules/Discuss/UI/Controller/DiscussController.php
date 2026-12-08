<?php

declare(strict_types=1);

namespace App\Modules\Discuss\UI\Controller;

use App\Controller\AbstractController;
use App\Entity\User;
use App\Modules\Discuss\Application\AttachmentStorage;
use App\Modules\Discuss\Application\Discussion;
use App\Modules\Discuss\Application\PresenceTracker;
use App\Modules\Discuss\Application\Presenter;
use App\Modules\Discuss\Application\SharedDocuments;
use App\Modules\Discuss\Domain\Entity\Attachment;
use App\Modules\Discuss\Domain\Entity\Channel;
use App\Modules\Discuss\Domain\Entity\ChannelMember;
use App\Modules\Discuss\Domain\Entity\Message;
use App\Modules\Discuss\Domain\Entity\Presence;
use App\Modules\Discuss\Domain\Enum\AttachmentKind;
use App\Modules\Discuss\Domain\Enum\ChannelKind;
use App\Modules\Discuss\Domain\Enum\MemberRole;
use App\Modules\Discuss\Domain\Enum\MessageKind;
use App\Modules\Discuss\Security\ChannelVoter;
use App\Routing\RouteRequirements;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;

/**
 * API de la discussion : conversations (canaux publics et privés, messages
 * directs), membres, messages (texte, mentions, réponses, pièces jointes,
 * notes vocales), réactions, lecture et non-lus, recherche.
 *
 * L'écran interroge `GET /channels/{id}/messages?since=<repère>` toutes les
 * quelques secondes : seuls les messages créés ou changés depuis reviennent.
 *
 * Les droits tiennent à l'appartenance à la conversation (`ChannelVoter`) :
 * le module est ouvert à tout utilisateur actif (`access: all` du manifeste).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(path: '/api/discuss', name: 'discuss_')]
class DiscussController extends AbstractController
{
    private const PAGE = 50;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Discussion $discussion,
        private readonly AttachmentStorage $storage,
        private readonly PresenceTracker $presence,
        private readonly SharedDocuments $documents,
    ) {
    }

    // ── Conversations ───────────────────────────────────────────────────────

    /** Conversations de l'utilisateur (archivées avec `archived=true`), la plus récente d'abord. */
    #[Route(path: '/channels', name: 'channels', methods: ['GET'])]
    public function channels(Request $request): Response
    {
        $me = $this->me();
        $archived = 'true' === $request->query->get('archived');
        $channels = $this->em->createQuery(sprintf(
            'SELECT c, mb, u FROM %s c JOIN c.members mine LEFT JOIN c.members mb LEFT JOIN mb.user u WHERE mine.user = :me AND c.archived = :archived',
            Channel::class,
        ))->setParameter('me', $me)->setParameter('archived', $archived)->getResult();
        // Première visite : on entre dans le plus ancien canal public (« Général »).
        if ([] === $channels && !$archived && 0 === (int) $this->em->createQuery(sprintf('SELECT COUNT(m.id) FROM %s m WHERE m.user = :me', ChannelMember::class))->setParameter('me', $me)->getSingleScalarResult()) {
            $general = $this->em->getRepository(Channel::class)->findOneBy(['kind' => ChannelKind::PUBLIC, 'archived' => false], ['createdAt' => 'ASC']);
            if ($general instanceof Channel) {
                $this->discussion->join($general, $me);
                $this->em->flush();
                $channels = [$general];
            }
        }
        $counts = $this->discussion->unreadCounts($me);
        $last = $this->lastMessages($channels);
        usort($channels, static fn (Channel $a, Channel $b) => ($b->getLastMessageAt() ?? $b->getCreatedAt()) <=> ($a->getLastMessageAt() ?? $a->getCreatedAt()));

        return $this->json(array_map(
            fn (Channel $c) => Presenter::channel($c, $me, $counts[(string) $c->getId()] ?? null, $last[(string) $c->getId()] ?? null),
            $channels,
        ));
    }

    /** Canaux publics que l'utilisateur peut rejoindre. */
    #[Route(path: '/channels/browse', name: 'browse', methods: ['GET'], priority: 10)]
    public function browse(): Response
    {
        $me = $this->me();
        $channels = $this->em->createQuery(sprintf(
            'SELECT c FROM %s c WHERE c.kind = :public AND c.archived = false AND NOT EXISTS (SELECT 1 FROM %s m WHERE m.channel = c AND m.user = :me) ORDER BY c.name ASC',
            Channel::class, ChannelMember::class,
        ))->setParameter('public', ChannelKind::PUBLIC)->setParameter('me', $me)->getResult();

        return $this->json(array_map(static fn (Channel $c) => Presenter::channel($c, $me), $channels));
    }

    /** Nouveau canal : `name`, `description`, `kind` public|private, `memberIds`. */
    #[Route(path: '/channels', name: 'channel_create', methods: ['POST'])]
    public function createChannel(Request $request): Response
    {
        $me = $this->me();
        $this->denyAccessUnlessGranted(ChannelVoter::USE, $me);
        $data = $this->payload($request);
        $name = self::text($data['name'] ?? null, Channel::NAME_MAX + 1);
        $kind = ChannelKind::tryFrom((string) ($data['kind'] ?? 'public'));
        if (null === $name) {
            return $this->refuse('name', 'resource.field.required');
        }
        $name = ltrim($name, '#');
        if (mb_strlen($name) > Channel::NAME_MAX) {
            return $this->refuse('name', 'discuss.channel.name_too_long');
        }
        if (null === $kind || ChannelKind::DIRECT === $kind) {
            return $this->refuse('kind', 'resource.field.invalid');
        }
        if ($this->nameTaken($name)) {
            return $this->refuse('name', 'discuss.channel.name_taken');
        }
        $channel = $this->discussion->createChannel($me, $name, self::text($data['description'] ?? null, 255), $kind, $this->activeUsers($data['memberIds'] ?? []));
        $this->em->flush();

        return $this->json(Presenter::channel($channel, $me, null, null, true), Response::HTTP_CREATED);
    }

    /** Messages directs avec `userIds` (une ou plusieurs personnes) : conversation existante ou nouvelle. */
    #[Route(path: '/direct', name: 'direct', methods: ['POST'])]
    public function direct(Request $request): Response
    {
        $me = $this->me();
        $this->denyAccessUnlessGranted(ChannelVoter::USE, $me);
        $users = array_values(array_filter($this->activeUsers($this->payload($request)['userIds'] ?? []), static fn (User $u) => $u->getId() !== $me->getId()));
        if ([] === $users) {
            return $this->refuse('userIds', 'discuss.direct.people_required');
        }
        if (count($users) + 1 > Discussion::DIRECT_MAX) {
            return $this->refuse('userIds', 'discuss.direct.too_many', ['%max%' => Discussion::DIRECT_MAX]);
        }
        $channel = $this->discussion->openDirect($me, $users);
        $created = $this->em->getUnitOfWork()->isScheduledForInsert($channel);
        $channel->setArchived(false);
        $this->em->flush();

        return $this->json(Presenter::channel($channel, $me, null, null, true), $created ? Response::HTTP_CREATED : Response::HTTP_OK);
    }

    #[Route(path: '/channels/{id}', name: 'channel', requirements: ['id' => RouteRequirements::UUID], methods: ['GET'])]
    public function channel(string $id): Response
    {
        $channel = $this->channelOr404($id);
        $this->denyAccessUnlessGranted(ChannelVoter::VIEW, $channel);
        $me = $this->me();

        return $this->json(Presenter::channel($channel, $me, $this->discussion->unreadCounts($me)[(string) $channel->getId()] ?? null, null, true));
    }

    /** Renommer, décrire (propriétaire ou administrateur). */
    #[Route(path: '/channels/{id}', name: 'channel_update', requirements: ['id' => RouteRequirements::UUID], methods: ['PUT', 'PATCH'])]
    public function updateChannel(string $id, Request $request): Response
    {
        $channel = $this->channelOr404($id);
        $this->denyAccessUnlessGranted(ChannelVoter::MANAGE, $channel);
        $me = $this->me();
        $data = $this->payload($request);
        if (array_key_exists('name', $data)) {
            $name = self::text($data['name'], Channel::NAME_MAX + 1);
            $name = null === $name ? null : ltrim($name, '#');
            if (null === $name) {
                return $this->refuse('name', 'resource.field.required');
            }
            if (mb_strlen($name) > Channel::NAME_MAX) {
                return $this->refuse('name', 'discuss.channel.name_too_long');
            }
            if ($name !== $channel->getName()) {
                if ($this->nameTaken($name, $channel)) {
                    return $this->refuse('name', 'discuss.channel.name_taken');
                }
                $this->discussion->system($channel, $me, 'renamed', ['from' => (string) $channel->getName(), 'to' => $name]);
                $channel->setName($name);
            }
        }
        if (array_key_exists('description', $data)) {
            $channel->setDescription(self::text($data['description'], 255));
        }
        $this->em->flush();

        return $this->json(Presenter::channel($channel, $me, null, null, true));
    }

    #[Route(path: '/channels/{id}/join', name: 'join', requirements: ['id' => RouteRequirements::UUID], methods: ['POST'])]
    public function join(string $id): Response
    {
        $channel = $this->channelOr404($id);
        $this->denyAccessUnlessGranted(ChannelVoter::JOIN, $channel);
        $me = $this->me();
        $this->discussion->join($channel, $me);
        $this->em->flush();
        $this->discussion->markRead($channel, $me);
        $this->em->flush();

        return $this->json(Presenter::channel($channel, $me, null, null, true));
    }

    /** Quitter la conversation (un message direct se masque : il revient au prochain message). */
    #[Route(path: '/channels/{id}/leave', name: 'leave', requirements: ['id' => RouteRequirements::UUID], methods: ['POST'])]
    public function leave(string $id): Response
    {
        $channel = $this->channelOr404($id);
        $this->denyAccessUnlessGranted(ChannelVoter::VIEW, $channel);
        $me = $this->me();
        $member = $channel->memberOf($me);
        if (null === $member) {
            return $this->refuse('channel', 'discuss.channel.not_member');
        }
        if ($channel->isDirect()) {
            return $this->refuse('channel', 'discuss.direct.cannot_leave');
        }
        $this->discussion->leave($channel, $member);
        $this->em->flush();

        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
    }

    /** Inviter `userIds` : tout membre d'un canal public ; le propriétaire d'un canal privé. */
    #[Route(path: '/channels/{id}/members', name: 'invite', requirements: ['id' => RouteRequirements::UUID], methods: ['POST'])]
    public function invite(string $id, Request $request): Response
    {
        $channel = $this->channelOr404($id);
        $this->denyAccessUnlessGranted(ChannelKind::PUBLIC === $channel->getKind() ? ChannelVoter::POST : ChannelVoter::MANAGE, $channel);
        if ($channel->isDirect()) {
            return $this->refuse('userIds', 'discuss.direct.no_invite');
        }
        $me = $this->me();
        $added = $this->discussion->invite($channel, $me, $this->activeUsers($this->payload($request)['userIds'] ?? []));
        $this->em->flush();

        return $this->json(Presenter::channel($channel, $me, null, null, true) + ['added' => $added]);
    }

    /** Retirer un membre (propriétaire ou administrateur) ; `role` owner|member pour le promouvoir. */
    #[Route(path: '/channels/{id}/members/{userId}', name: 'member', requirements: ['id' => RouteRequirements::UUID, 'userId' => RouteRequirements::UUID], methods: ['DELETE', 'PUT'])]
    public function member(string $id, string $userId, Request $request): Response
    {
        $channel = $this->channelOr404($id);
        $this->denyAccessUnlessGranted(ChannelVoter::MANAGE, $channel);
        $me = $this->me();
        $user = $this->em->getRepository(User::class)->find($userId);
        $member = $user instanceof User ? $channel->memberOf($user) : null;
        if (null === $member) {
            throw $this->createNotFoundException();
        }
        if ('PUT' === $request->getMethod()) {
            $role = MemberRole::tryFrom((string) ($this->payload($request)['role'] ?? ''));
            if (null === $role) {
                return $this->refuse('role', 'resource.field.invalid');
            }
            $member->setRole($role);
        } else {
            $this->discussion->leave($channel, $member, $me);
        }
        $this->em->flush();

        return $this->json(Presenter::channel($channel, $me, null, null, true));
    }

    #[Route(path: '/channels/{id}/archive', name: 'archive', requirements: ['id' => RouteRequirements::UUID], methods: ['POST'])]
    public function archive(string $id, Request $request): Response
    {
        $channel = $this->channelOr404($id);
        $this->denyAccessUnlessGranted(ChannelVoter::MANAGE, $channel);
        $archived = false !== ($this->payload($request)['archived'] ?? true);
        $channel->setArchived($archived);
        $this->discussion->system($channel, $this->me(), $archived ? 'archived' : 'unarchived');
        $this->em->flush();

        return $this->json(Presenter::channel($channel, $this->me(), null, null, true));
    }

    /** Sourdine : la conversation ne compte plus dans le total des non-lus. */
    #[Route(path: '/channels/{id}/mute', name: 'mute', requirements: ['id' => RouteRequirements::UUID], methods: ['POST'])]
    public function mute(string $id, Request $request): Response
    {
        $channel = $this->channelOr404($id);
        $this->denyAccessUnlessGranted(ChannelVoter::VIEW, $channel);
        $member = $channel->memberOf($this->me());
        if (null === $member) {
            return $this->refuse('channel', 'discuss.channel.not_member');
        }
        $member->setMuted(false !== ($this->payload($request)['muted'] ?? true));
        $this->em->flush();

        return $this->json(Presenter::channel($channel, $this->me()));
    }

    #[Route(path: '/channels/{id}/read', name: 'read', requirements: ['id' => RouteRequirements::UUID], methods: ['POST'])]
    public function read(string $id): Response
    {
        $channel = $this->channelOr404($id);
        $this->denyAccessUnlessGranted(ChannelVoter::VIEW, $channel);
        $this->discussion->markRead($channel, $this->me());
        $this->em->flush();

        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
    }

    // ── Messages ────────────────────────────────────────────────────────────

    /**
     * Messages : les 50 derniers ; `before=<id>` les précédents ; `since=<repère>`
     * ceux créés ou changés depuis (suivi en direct). La réponse porte
     * `cursor`, le repère à renvoyer au prochain appel.
     */
    #[Route(path: '/channels/{id}/messages', name: 'messages', requirements: ['id' => RouteRequirements::UUID], methods: ['GET'])]
    public function messages(string $id, Request $request): Response
    {
        $channel = $this->channelOr404($id);
        $this->denyAccessUnlessGranted(ChannelVoter::VIEW, $channel);
        $me = $this->me();
        $qb = $this->em->createQueryBuilder()->select('m', 'a', 'u', 'r', 'ru', 'p')
            ->from(Message::class, 'm')
            ->leftJoin('m.author', 'u')->leftJoin('m.attachments', 'a')->leftJoin('m.reactions', 'r')->leftJoin('r.user', 'ru')->leftJoin('m.parent', 'p')
            ->where('m.channel = :c')->setParameter('c', $channel);
        $since = $request->query->get('since');
        $before = (string) $request->query->get('before', '');
        $hasMore = false;
        if (is_numeric($since)) {
            // Deux secondes de recouvrement : un enregistrement plus lent n'est jamais perdu (l'écran fusionne par identifiant).
            $messages = $qb->andWhere('m.changeMark > :since')->setParameter('since', (int) $since - 2000)->orderBy('m.id', 'ASC')->getQuery()->getResult();
        } else {
            $ids = $this->em->createQueryBuilder()->select('x.id')->from(Message::class, 'x')->where('x.channel = :c')->setParameter('c', $channel)
                ->orderBy('x.id', 'DESC')->setMaxResults(self::PAGE + 1);
            if (Uuid::isValid($before)) {
                $ids->andWhere('x.id < :before')->setParameter('before', Uuid::fromString($before), 'uuid');
            }
            $page = array_column($ids->getQuery()->getScalarResult(), 'id');
            $hasMore = count($page) > self::PAGE;
            $page = array_slice($page, 0, self::PAGE);
            $messages = [] === $page ? [] : $qb->andWhere('m.id IN (:ids)')->setParameter('ids', array_map('strval', $page))->orderBy('m.id', 'ASC')->getQuery()->getResult();
        }

        $context = Presenter::context($this->em, $messages, $me);
        // Lu jusqu'où, par membre : « Vu par… » sous mes messages (conversations de 50 personnes au plus).
        $reads = [];
        if ($channel->getMembers()->count() <= 50) {
            foreach ($channel->getMembers() as $member) {
                if (null !== $member->getUser() && $member->getUser()->getId() !== $me->getId() && null !== $member->getLastReadMessageId()) {
                    $reads[] = ['userId' => (string) $member->getUser()->getId(), 'name' => Discussion::name($member->getUser()), 'lastReadMessageId' => $member->getLastReadMessageId()->toRfc4122()];
                }
            }
        }
        $this->presence->seen($me);

        return $this->json([
            'data' => array_map(static fn (Message $m) => Presenter::message($m, $me, $context), $messages),
            'hasMore' => $hasMore,
            'cursor' => Message::now(),
            'typing' => $this->presence->typers((string) $channel->getId(), $me),
            'reads' => $reads,
        ]);
    }

    /**
     * Nouveau message, en JSON (`body`, `mentions`, `parentId`) ou en
     * multipart (mêmes champs, `files[]` et `voice` + `voiceDuration`).
     * Un message porte un texte ou au moins un fichier.
     */
    #[Route(path: '/channels/{id}/messages', name: 'post', requirements: ['id' => RouteRequirements::UUID], methods: ['POST'])]
    public function post(string $id, Request $request): Response
    {
        $channel = $this->channelOr404($id);
        $this->denyAccessUnlessGranted(ChannelVoter::POST, $channel);
        $me = $this->me();
        $json = str_contains((string) $request->headers->get('Content-Type'), 'json');
        $data = $json ? $this->payload($request) : $request->request->all();
        $body = isset($data['body']) && is_string($data['body']) ? rtrim($data['body']) : null;
        if (null !== $body && mb_strlen($body) > Message::BODY_MAX) {
            return $this->refuse('body', 'discuss.message.too_long', ['%max%' => Message::BODY_MAX]);
        }
        $mentions = is_array($data['mentions'] ?? null) ? array_values(array_filter($data['mentions'], static fn ($m) => is_string($m) && Uuid::isValid($m))) : [];
        $parent = null;
        if (isset($data['parentId']) && Uuid::isValid((string) $data['parentId'])) {
            $parent = $this->em->getRepository(Message::class)->find((string) $data['parentId']);
            if (!$parent instanceof Message || $parent->getChannel() !== $channel) {
                return $this->refuse('parentId', 'discuss.message.parent_invalid');
            }
        }

        $files = [];
        foreach ($json ? [] : $request->files->all('files') as $file) {
            if ($file instanceof UploadedFile) {
                $files[] = [$file, false];
            }
        }
        $voice = $json ? null : $request->files->get('voice');
        if ($voice instanceof UploadedFile) {
            $files[] = [$voice, true];
        }
        if (count($files) > AttachmentStorage::MAX_FILES) {
            return $this->refuse('files', 'discuss.file.too_many', ['%max%' => AttachmentStorage::MAX_FILES]);
        }
        foreach ($files as [$file, $isVoice]) {
            if (null !== ($refusal = $this->storage->refusal($file, $isVoice))) {
                return $this->refuse($isVoice ? 'voice' : 'files', $refusal, ['%name%' => $file->getClientOriginalName(), '%max%' => (int) (($isVoice ? AttachmentStorage::MAX_VOICE : AttachmentStorage::MAX_FILE) / 1048576)]);
            }
        }
        // Documents de la GED partagés sans les télécharger : copie de la version en cours.
        $documentIds = is_array($data['documentIds'] ?? null) ? array_values(array_filter($data['documentIds'], static fn ($d) => is_string($d) && Uuid::isValid($d))) : [];
        if (count($files) + count($documentIds) > AttachmentStorage::MAX_FILES) {
            return $this->refuse('files', 'discuss.file.too_many', ['%max%' => AttachmentStorage::MAX_FILES]);
        }
        $shared = [];
        foreach ($documentIds as $documentId) {
            $copy = $this->documents->copy($documentId, $me, $request, $this->em);
            if (!$copy instanceof UploadedFile) {
                return $this->refuse('documentIds', 'discuss.document.unavailable');
            }
            $shared[] = $copy;
        }
        if ((null === $body || '' === trim($body)) && [] === $files && [] === $shared) {
            return $this->refuse('body', 'discuss.message.empty');
        }

        $message = $this->discussion->post($channel, $me, $body, $mentions, $parent);
        foreach ($files as [$file, $isVoice]) {
            $message->addAttachment($this->storage->store($file, $isVoice, isset($data['voiceDuration']) ? (int) $data['voiceDuration'] : null));
        }
        foreach ($shared as $copy) {
            $message->addAttachment($this->storage->store($copy, false));
        }
        $this->em->flush();
        $this->presence->stopTyping((string) $channel->getId(), $me);

        return $this->json($this->present($message), Response::HTTP_CREATED);
    }

    /** Corriger son message (`body`, `mentions`) ; un message supprimé ou du système ne se modifie pas. */
    #[Route(path: '/messages/{id}', name: 'message_update', requirements: ['id' => RouteRequirements::UUID], methods: ['PUT', 'PATCH'])]
    public function updateMessage(string $id, Request $request): Response
    {
        $message = $this->messageOr404($id);
        $this->denyAccessUnlessGranted(ChannelVoter::POST, $message->getChannel());
        $me = $this->me();
        if (!$this->isAuthor($message, $me) || $message->isDeleted() || MessageKind::SYSTEM === $message->getKind()) {
            return $this->refuse('body', 'discuss.message.not_yours', [], Response::HTTP_FORBIDDEN);
        }
        $data = $this->payload($request);
        $body = isset($data['body']) && is_string($data['body']) ? rtrim($data['body']) : '';
        if ('' === trim($body) && $message->getAttachments()->isEmpty()) {
            return $this->refuse('body', 'discuss.message.empty');
        }
        if (mb_strlen($body) > Message::BODY_MAX) {
            return $this->refuse('body', 'discuss.message.too_long', ['%max%' => Message::BODY_MAX]);
        }
        if ($body !== (string) $message->getBody()) {
            $message->setBody('' === trim($body) ? null : $body)->setEditedAt(new \DateTimeImmutable());
            $members = [];
            foreach ($message->getChannel()->getMembers() as $m) {
                $members[(string) $m->getUser()?->getId()] = true;
            }
            $mentions = is_array($data['mentions'] ?? null) ? $data['mentions'] : $message->getMentions();
            $message->setMentions(array_values(array_filter($mentions, static fn ($m) => is_string($m) && isset($members[$m]))))->touch();
        }
        $this->em->flush();

        return $this->json($this->present($message));
    }

    /** Supprimer : son propre message, ou tout message pour le propriétaire du canal (modération). */
    #[Route(path: '/messages/{id}', name: 'message_delete', requirements: ['id' => RouteRequirements::UUID], methods: ['DELETE'])]
    public function deleteMessage(string $id): Response
    {
        $message = $this->messageOr404($id);
        $channel = $message->getChannel();
        $this->denyAccessUnlessGranted(ChannelVoter::VIEW, $channel);
        $me = $this->me();
        $moderator = !$channel->isDirect() && $this->isGranted(ChannelVoter::MANAGE, $channel);
        if (MessageKind::SYSTEM === $message->getKind() || (!$this->isAuthor($message, $me) && !$moderator)) {
            return $this->refuse('message', 'discuss.message.not_yours', [], Response::HTTP_FORBIDDEN);
        }
        if (!$message->isDeleted()) {
            foreach ($message->getAttachments()->toArray() as $attachment) {
                $this->storage->remove($attachment);
                $message->getAttachments()->removeElement($attachment);
            }
            $message->markDeleted();
            $this->em->flush();
        }

        return $this->json($this->present($message));
    }

    /** Ajoute ou retire une réaction (`emoji`). */
    #[Route(path: '/messages/{id}/reactions', name: 'react', requirements: ['id' => RouteRequirements::UUID], methods: ['POST'])]
    public function react(string $id, Request $request): Response
    {
        $message = $this->messageOr404($id);
        $this->denyAccessUnlessGranted(ChannelVoter::POST, $message->getChannel());
        $emoji = trim((string) ($this->payload($request)['emoji'] ?? ''));
        if ('' === $emoji || mb_strlen($emoji) > 8 || strlen($emoji) > Discussion::EMOJI_MAX || preg_match('/[\p{L}\p{N}<>&"\'\s]/u', $emoji)) {
            return $this->refuse('emoji', 'discuss.reaction.invalid');
        }
        if ($message->isDeleted() || MessageKind::SYSTEM === $message->getKind()) {
            return $this->refuse('emoji', 'discuss.reaction.not_allowed');
        }
        $this->discussion->react($message, $this->me(), $emoji);
        $this->em->flush();

        return $this->json($this->present($message));
    }

    /**
     * Fichier d'un message, pour un membre (ou un visiteur d'un canal public).
     * Images, sons et PDF s'affichent ; tout autre fichier se télécharge.
     */
    #[Route(path: '/attachments/{id}', name: 'attachment', requirements: ['id' => RouteRequirements::UUID], methods: ['GET'])]
    public function attachment(string $id, Request $request): Response
    {
        $attachment = $this->em->getRepository(Attachment::class)->find($id);
        if (!$attachment instanceof Attachment || null === $attachment->getMessage()) {
            throw $this->createNotFoundException();
        }
        $this->denyAccessUnlessGranted(ChannelVoter::VIEW, $attachment->getMessage()->getChannel());
        try {
            $path = $this->storage->absolutePath($attachment);
        } catch (\RuntimeException) {
            throw $this->createNotFoundException();
        }
        $mime = $attachment->getMimeType();
        $inline = AttachmentKind::IMAGE === $attachment->getKind() || AttachmentKind::VOICE === $attachment->getKind() || 'application/pdf' === $mime;
        $response = new BinaryFileResponse($path);
        $response->headers->set('Content-Type', $inline ? $mime : 'application/octet-stream');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Content-Security-Policy', "default-src 'none'; sandbox");
        $response->headers->set('Cache-Control', 'private, max-age=3600');
        $response->setContentDisposition(
            $inline && !$request->query->getBoolean('download') ? ResponseHeaderBag::DISPOSITION_INLINE : ResponseHeaderBag::DISPOSITION_ATTACHMENT,
            $attachment->getName(),
            self::asciiName($attachment->getName()),
        );

        return $response;
    }

    // ── Compteurs, personnes, recherche ─────────────────────────────────────

    /** Non-lus : total (hors conversations en sourdine), mentions, et détail par conversation. */
    #[Route(path: '/unread', name: 'unread', methods: ['GET'])]
    public function unread(): Response
    {
        $me = $this->me();
        $counts = $this->discussion->unreadCounts($me);
        $muted = array_column($this->em->getConnection()->fetchAllAssociative('SELECT channel_id FROM dsc_members WHERE user_id = :me AND muted = true', ['me' => (string) $me->getId()]), 'channel_id');
        $total = 0;
        $mentions = 0;
        foreach ($counts as $channel => $c) {
            $mentions += $c['mentions'];
            if (!in_array($channel, $muted, true)) {
                $total += $c['unread'];
            }
        }

        $this->presence->seen($me);
        $presence = $this->em->getRepository(Presence::class)->find($me->getId());

        return $this->json([
            'total' => $total,
            'mentions' => $mentions,
            'channels' => $counts,
            'dndUntil' => $presence instanceof Presence && $presence->isDnd() ? $presence->getDndUntil()?->format(\DATE_ATOM) : null,
            'latest' => $this->latestUnread($me, $counts, $muted),
        ]);
    }

    /**
     * Dernier message non lu d'une conversation non mise en sourdine, pour la
     * notification du navigateur.
     *
     * @param array<string, array{unread: int, mentions: int}> $counts
     * @param list<string>                                     $muted
     *
     * @return array<string, mixed>|null
     */
    private function latestUnread(User $me, array $counts, array $muted): ?array
    {
        $ids = array_keys(array_filter($counts, static fn (array $c, string $id) => $c['unread'] > 0 && !in_array($id, $muted, true), ARRAY_FILTER_USE_BOTH));
        if ([] === $ids) {
            return null;
        }
        $message = $this->em->createQueryBuilder()->select('m')->from(Message::class, 'm')
            ->where('IDENTITY(m.channel) IN (:ids) AND m.kind = :comment AND m.deletedAt IS NULL AND (m.author IS NULL OR m.author != :me)')
            ->setParameter('ids', $ids)->setParameter('comment', MessageKind::COMMENT)->setParameter('me', $me)
            ->orderBy('m.id', 'DESC')->setMaxResults(1)->getQuery()->getOneOrNullResult();
        if (!$message instanceof Message) {
            return null;
        }
        $first = $message->getAttachments()->first();

        return [
            'id' => (string) $message->getId(),
            'channelId' => (string) $message->getChannel()?->getId(),
            'channel' => Presenter::channel($message->getChannel(), $me)['name'],
            'direct' => $message->getChannel()?->isDirect() ?? false,
            'author' => Discussion::name($message->getAuthor()),
            'body' => mb_substr((string) $message->getBody(), 0, 140),
            'attachment' => false === $first ? null : $first->getKind()->value,
            'mention' => in_array((string) $me->getId(), $message->getMentions(), true),
        ];
    }

    /** Collègues à qui écrire ou à mentionner : utilisateurs actifs, recherche `q`. */
    #[Route(path: '/users', name: 'users', methods: ['GET'])]
    public function users(Request $request): Response
    {
        $q = mb_strtolower(trim((string) $request->query->get('q', '')));
        $qb = $this->em->createQueryBuilder()->select('u')->from(User::class, 'u')->where('u.isActive = true')->orderBy('u.firstName', 'ASC')->addOrderBy('u.lastName', 'ASC')->setMaxResults(50);
        if ('' !== $q) {
            $qb->andWhere("LOWER(CONCAT(u.firstName, ' ', u.lastName)) LIKE :q OR LOWER(u.email) LIKE :q OR LOWER(COALESCE(u.jobTitle, '')) LIKE :q")->setParameter('q', '%'.$q.'%');
        }

        // L'adresse distingue deux collègues du même nom dans le sélecteur.
        return $this->json(array_map(static fn (User $u) => Presenter::user($u) + ['email' => $u->getEmail()], $qb->getQuery()->getResult()));
    }

    /** Recherche dans les messages des conversations de l'utilisateur. */
    #[Route(path: '/search', name: 'search', methods: ['GET'])]
    public function search(Request $request): Response
    {
        $me = $this->me();
        $q = trim((string) $request->query->get('q', ''));
        if (mb_strlen($q) < 2) {
            return $this->json([]);
        }
        $messages = $this->em->createQuery(sprintf(
            'SELECT m FROM %s m JOIN m.channel c JOIN c.members mb WHERE mb.user = :me AND m.kind = :comment AND m.deletedAt IS NULL AND LOWER(m.body) LIKE :q ORDER BY m.id DESC',
            Message::class,
        ))->setParameter('me', $me)->setParameter('comment', MessageKind::COMMENT)->setParameter('q', '%'.mb_strtolower(addcslashes($q, '%_')).'%')->setMaxResults(50)->getResult();

        $context = Presenter::context($this->em, $messages, $me);

        return $this->json(array_map(static fn (Message $m) => Presenter::message($m, $me, $context) + ['channel' => Presenter::channel($m->getChannel(), $me)], $messages));
    }

    // ── Outils ──────────────────────────────────────────────────────────────

    private function me(): User
    {
        return $this->getUserOrThrow();
    }

    private function channelOr404(string $id): Channel
    {
        $channel = $this->em->getRepository(Channel::class)->find($id);
        if (!$channel instanceof Channel) {
            throw $this->createNotFoundException();
        }

        return $channel;
    }

    private function messageOr404(string $id): Message
    {
        $message = $this->em->getRepository(Message::class)->find($id);
        if (!$message instanceof Message) {
            throw $this->createNotFoundException();
        }

        return $message;
    }

    private function isAuthor(Message $message, User $me): bool
    {
        return null !== $message->getAuthor() && $message->getAuthor()->getId() === $me->getId();
    }

    private function nameTaken(string $name, ?Channel $except = null): bool
    {
        $qb = $this->em->createQueryBuilder()->select('COUNT(c.id)')->from(Channel::class, 'c')
            ->where('LOWER(c.name) = :name AND c.kind != :direct AND c.archived = false')
            ->setParameter('name', mb_strtolower($name))->setParameter('direct', ChannelKind::DIRECT);
        if (null !== $except) {
            $qb->andWhere('c.id != :id')->setParameter('id', $except->getId(), 'uuid');
        }

        return (int) $qb->getQuery()->getSingleScalarResult() > 0;
    }

    /** @return list<User> utilisateurs actifs parmi ces identifiants */
    private function activeUsers(mixed $ids): array
    {
        if (!is_array($ids)) {
            return [];
        }
        $ids = array_values(array_unique(array_filter($ids, static fn ($id) => is_string($id) && Uuid::isValid($id))));
        if ([] === $ids) {
            return [];
        }
        $users = [];
        foreach ($ids as $id) {
            $user = $this->em->getRepository(User::class)->find($id);
            if ($user instanceof User && $user->isActive()) {
                $users[] = $user;
            }
        }

        return $users;
    }

    /**
     * Dernier message de chaque conversation (aperçu de la liste).
     *
     * @param list<Channel> $channels
     *
     * @return array<string, Message>
     */
    private function lastMessages(array $channels): array
    {
        if ([] === $channels) {
            return [];
        }
        $ids = $this->em->getConnection()->fetchFirstColumn(
            'SELECT DISTINCT ON (channel_id) id FROM dsc_messages WHERE channel_id IN (?) ORDER BY channel_id, id DESC',
            [array_map(static fn (Channel $c) => (string) $c->getId(), $channels)],
            [\Doctrine\DBAL\ArrayParameterType::STRING],
        );
        $out = [];
        foreach ([] === $ids ? [] : $this->em->getRepository(Message::class)->findBy(['id' => $ids]) as $message) {
            $out[(string) $message->getChannel()?->getId()] = $message;
        }

        return $out;
    }

    /** @return array<string, mixed> un message avec ses favoris, réponses et sondage */
    private function present(Message $message): array
    {
        $me = $this->me();

        return Presenter::message($message, $me, Presenter::context($this->em, [$message], $me));
    }

    /** @return array<string, mixed> */
    private function payload(Request $request): array
    {
        if ('' === trim((string) $request->getContent())) {
            return [];
        }
        $data = json_decode((string) $request->getContent(), true);
        if (!is_array($data)) {
            throw new BadRequestHttpException($this->getTranslator()->trans('http_error.bad_request', [], 'errors'));
        }

        return $data;
    }

    private function refuse(string $field, string $key, array $params = [], int $status = Response::HTTP_UNPROCESSABLE_ENTITY): Response
    {
        $message = $this->getTranslator()->trans($key, $params, 'validators');

        return $this->json(['title' => $message, 'violations' => [$field => [$message]]], $status);
    }

    private static function text(mixed $value, int $max): ?string
    {
        if (!is_string($value) || '' === trim($value)) {
            return null;
        }

        return mb_substr(trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value)), 0, $max);
    }

    private static function asciiName(string $name): string
    {
        $ascii = (string) iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name);
        $ascii = (string) preg_replace('/[^A-Za-z0-9._-]+/', '_', $ascii);

        return '' === trim($ascii, '_') ? 'fichier' : $ascii;
    }
}
