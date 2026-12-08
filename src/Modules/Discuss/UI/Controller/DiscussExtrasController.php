<?php

declare(strict_types=1);

namespace App\Modules\Discuss\UI\Controller;

use App\Controller\AbstractController;
use App\Core\Chatter\ChatterFiles;
use App\Core\Chatter\RecordResolver;
use App\Entity\RecordMessage;
use App\Entity\User;
use App\Modules\Discuss\Application\AttachmentStorage;
use App\Modules\Discuss\Application\Discussion;
use App\Modules\Discuss\Application\PresenceTracker;
use App\Modules\Discuss\Application\Presenter;
use App\Modules\Discuss\Domain\Entity\Channel;
use App\Modules\Discuss\Domain\Entity\Message;
use App\Modules\Discuss\Domain\Entity\Poll;
use App\Modules\Discuss\Domain\Entity\PollVote;
use App\Modules\Discuss\Domain\Entity\Star;
use App\Modules\Discuss\Domain\Enum\MessageKind;
use App\Modules\Discuss\Security\ChannelVoter;
use App\Routing\RouteRequirements;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;

/**
 * Discussion, compléments : « en train d'écrire », présence et « Ne pas
 * déranger », fils de réponses, messages épinglés et favoris, transfert vers
 * une conversation ou une fiche, sondages.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(path: '/api/discuss', name: 'discuss_extras_')]
class DiscussExtrasController extends AbstractController
{
    private const THREAD_MAX = 200;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Discussion $discussion,
        private readonly PresenceTracker $presence,
        private readonly AttachmentStorage $storage,
        private readonly RecordResolver $records,
        private readonly ChatterFiles $chatterFiles,
    ) {
    }

    // ── Frappe et présence ──────────────────────────────────────────────────

    /** Je suis en train d'écrire (à renvoyer toutes les 3 secondes pendant la frappe). */
    #[Route(path: '/channels/{id}/typing', name: 'typing', requirements: ['id' => RouteRequirements::UUID], methods: ['POST'])]
    public function typing(string $id): Response
    {
        $channel = $this->channelOr404($id);
        $this->denyAccessUnlessGranted(ChannelVoter::POST, $channel);
        $this->presence->typing((string) $channel->getId(), $this->me());

        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
    }

    /** État des personnes demandées (`users=a,b`, 100 au plus) : online|away|meeting|offline, dnd. */
    #[Route(path: '/presence', name: 'presence', methods: ['GET'])]
    public function presence(Request $request): Response
    {
        $this->denyAccessUnlessGranted(ChannelVoter::USE, $this->me());
        $ids = array_slice(array_values(array_filter(explode(',', (string) $request->query->get('users', '')), static fn ($u) => Uuid::isValid($u))), 0, 100);

        return $this->json($this->presence->states($ids));
    }

    /** Ne pas déranger : `minutes` (1 à 10 080) ou `until` (date) ; rien = reprendre les notifications. */
    #[Route(path: '/presence/dnd', name: 'dnd', methods: ['PUT', 'POST'])]
    public function dnd(Request $request): Response
    {
        $me = $this->me();
        $this->denyAccessUnlessGranted(ChannelVoter::USE, $me);
        $data = $this->payload($request);
        $until = null;
        if (is_numeric($data['minutes'] ?? null)) {
            $minutes = (int) $data['minutes'];
            if ($minutes < 1 || $minutes > 10080) {
                return $this->refuse('minutes', 'discuss.dnd.invalid');
            }
            $until = new \DateTimeImmutable("+{$minutes} minutes");
        } elseif (is_string($data['until'] ?? null) && '' !== $data['until']) {
            try {
                $until = new \DateTimeImmutable($data['until']);
            } catch (\Exception) {
                return $this->refuse('until', 'discuss.dnd.invalid');
            }
            if ($until <= new \DateTimeImmutable() || $until > new \DateTimeImmutable('+7 days')) {
                return $this->refuse('until', 'discuss.dnd.invalid');
            }
        }
        $this->presence->presence($me)->setDndUntil($until);
        $this->em->flush();

        return $this->json(['dndUntil' => $until?->format(\DATE_ATOM)]);
    }

    // ── Fils de réponses ────────────────────────────────────────────────────

    /** Message et ses réponses, du plus ancien au plus récent. */
    #[Route(path: '/messages/{id}/thread', name: 'thread', requirements: ['id' => RouteRequirements::UUID], methods: ['GET'])]
    public function thread(string $id): Response
    {
        $root = $this->messageOr404($id);
        $this->denyAccessUnlessGranted(ChannelVoter::VIEW, $root->getChannel());
        $me = $this->me();
        $replies = $this->em->createQueryBuilder()->select('m', 'a', 'u', 'r', 'ru')->from(Message::class, 'm')
            ->leftJoin('m.author', 'u')->leftJoin('m.attachments', 'a')->leftJoin('m.reactions', 'r')->leftJoin('r.user', 'ru')
            ->where('m.parent = :root')->setParameter('root', $root)
            ->orderBy('m.id', 'ASC')->setMaxResults(self::THREAD_MAX)->getQuery()->getResult();
        $all = array_merge([$root], $replies);
        $context = Presenter::context($this->em, $all, $me);

        return $this->json([
            'root' => Presenter::message($root, $me, $context),
            'replies' => array_map(static fn (Message $m) => Presenter::message($m, $me, $context), $replies),
        ]);
    }

    // ── Épinglés et favoris ─────────────────────────────────────────────────

    /** Épingler (`pinned` vrai) ou détacher un message, pour tous les membres. */
    #[Route(path: '/messages/{id}/pin', name: 'pin', requirements: ['id' => RouteRequirements::UUID], methods: ['POST'])]
    public function pin(string $id, Request $request): Response
    {
        $message = $this->messageOr404($id);
        $this->denyAccessUnlessGranted(ChannelVoter::POST, $message->getChannel());
        if ($message->isDeleted() || MessageKind::SYSTEM === $message->getKind()) {
            return $this->refuse('pinned', 'discuss.pin.not_allowed');
        }
        $me = $this->me();
        $pinned = (bool) ($this->payload($request)['pinned'] ?? true);
        if ($pinned !== (null !== $message->getPinnedAt())) {
            $message->pin($pinned ? $me : null);
            $this->discussion->system($message->getChannel(), $me, $pinned ? 'pinned' : 'unpinned', ['excerpt' => mb_substr((string) $message->getBody(), 0, 80)]);
            $this->em->flush();
        }

        return $this->json($this->present($message));
    }

    /** Messages épinglés d'une conversation, le plus récent d'abord. */
    #[Route(path: '/channels/{id}/pins', name: 'pins', requirements: ['id' => RouteRequirements::UUID], methods: ['GET'])]
    public function pins(string $id): Response
    {
        $channel = $this->channelOr404($id);
        $this->denyAccessUnlessGranted(ChannelVoter::VIEW, $channel);
        $messages = $this->em->createQueryBuilder()->select('m')->from(Message::class, 'm')
            ->where('m.channel = :c AND m.pinnedAt IS NOT NULL AND m.deletedAt IS NULL')->setParameter('c', $channel)
            ->orderBy('m.pinnedAt', 'DESC')->setMaxResults(100)->getQuery()->getResult();

        return $this->json($this->presentAll($messages));
    }

    /** Mettre (`starred` vrai) ou retirer un message de mes favoris. */
    #[Route(path: '/messages/{id}/star', name: 'star', requirements: ['id' => RouteRequirements::UUID], methods: ['POST'])]
    public function star(string $id, Request $request): Response
    {
        $message = $this->messageOr404($id);
        $this->denyAccessUnlessGranted(ChannelVoter::VIEW, $message->getChannel());
        if ($message->isDeleted() || MessageKind::SYSTEM === $message->getKind()) {
            return $this->refuse('starred', 'discuss.star.not_allowed');
        }
        $me = $this->me();
        $starred = (bool) ($this->payload($request)['starred'] ?? true);
        $existing = $this->em->getRepository(Star::class)->findOneBy(['user' => $me, 'message' => $message]);
        if ($starred && null === $existing) {
            $this->em->persist(new Star($me, $message));
        } elseif (!$starred && null !== $existing) {
            $this->em->remove($existing);
        }
        $this->em->flush();

        return $this->json($this->present($message));
    }

    /** Mes favoris, dans les conversations que je vois encore. */
    #[Route(path: '/starred', name: 'starred', methods: ['GET'])]
    public function starred(): Response
    {
        $me = $this->me();
        /** @var list<Star> $stars */
        $stars = $this->em->createQueryBuilder()->select('s', 'm')->from(Star::class, 's')->join('s.message', 'm')
            ->where('s.user = :me AND m.deletedAt IS NULL')->setParameter('me', $me)
            ->orderBy('s.createdAt', 'DESC')->setMaxResults(200)->getQuery()->getResult();
        $messages = array_values(array_filter(array_map(static fn (Star $s) => $s->getMessage(), $stars), fn (Message $m) => $this->isGranted(ChannelVoter::VIEW, $m->getChannel())));

        return $this->json($this->presentAll($messages, true));
    }

    // ── Transfert ───────────────────────────────────────────────────────────

    /**
     * Transférer un message : vers une conversation (`channelId`, pièces
     * jointes copiées) ou vers le fil d'activité d'une fiche
     * (`record` = module:ressource:identifiant). `comment` facultatif.
     */
    #[Route(path: '/messages/{id}/forward', name: 'forward', requirements: ['id' => RouteRequirements::UUID], methods: ['POST'])]
    public function forwardMessage(string $id, Request $request): Response
    {
        $source = $this->messageOr404($id);
        $this->denyAccessUnlessGranted(ChannelVoter::VIEW, $source->getChannel());
        if ($source->isDeleted() || MessageKind::SYSTEM === $source->getKind()) {
            return $this->refuse('id', 'discuss.forward.not_allowed');
        }
        $me = $this->me();
        $data = $this->payload($request);
        $comment = is_string($data['comment'] ?? null) ? mb_substr(trim($data['comment']), 0, 2000) : '';
        $origin = Discussion::name($source->getAuthor()).' · '.Presenter::channel($source->getChannel(), $me)['name'];

        if (is_string($data['record'] ?? null) && '' !== $data['record']) {
            return $this->forwardToRecord($source, $data['record'], $comment, $origin, $request);
        }

        $target = Uuid::isValid((string) ($data['channelId'] ?? '')) ? $this->em->getRepository(Channel::class)->find((string) $data['channelId']) : null;
        if (!$target instanceof Channel) {
            return $this->refuse('channelId', 'discuss.forward.target_required');
        }
        $this->denyAccessUnlessGranted(ChannelVoter::POST, $target);
        if ('' !== $comment) {
            $this->discussion->post($target, $me, $comment);
        }
        $copy = $this->discussion->post($target, $me, $source->getBody())->setForwardedFrom($origin);
        foreach ($source->getAttachments() as $attachment) {
            try {
                $copy->addAttachment($this->storage->duplicate($attachment));
            } catch (\RuntimeException) {
                // Fichier d'origine introuvable : le texte part quand même.
            }
        }
        $this->em->flush();

        return $this->json(['message' => $this->present($copy), 'channelId' => (string) $target->getId()], Response::HTTP_CREATED);
    }

    private function forwardToRecord(Message $source, string $key, string $comment, string $origin, Request $request): Response
    {
        $parts = explode(':', $key);
        if (3 !== count($parts)) {
            return $this->refuse('record', 'discuss.forward.record_not_found');
        }
        [$module, $resource, $id] = $parts;
        $record = $this->records->resolve($module, $resource, $id, $request->getLocale(), $this->currentCompany($request, $this->em));
        if (null === $record) {
            return $this->refuse('record', 'discuss.forward.record_not_found');
        }
        $header = $this->getTranslator()->trans('discuss.forward.record_header', ['%origin%' => $origin], 'validators');
        $body = trim(('' !== $comment ? $comment."\n\n" : '').$header."\n".(string) $source->getBody());
        $note = (new RecordMessage())->setRecord($record['key'], $id)->setAuthor($this->me())->setBody(mb_substr($body, 0, RecordMessage::BODY_MAX));
        foreach ($source->getAttachments() as $attachment) {
            try {
                $tmp = tempnam(sys_get_temp_dir(), 'dscfwd');
                if (false !== $tmp && copy($this->storage->absolutePath($attachment), $tmp)) {
                    $note->addAttachment($this->chatterFiles->store(new UploadedFile($tmp, $attachment->getName(), $attachment->getMimeType(), null, true)));
                }
            } catch (\RuntimeException) {
                // Fichier d'origine introuvable : la note part sans lui.
            }
        }
        $this->em->persist($note);
        $this->em->flush();

        return $this->json(['record' => ['key' => $record['key'], 'id' => $id, 'label' => $record['label'] ?? null, 'route' => $record['route'] ?? null]], Response::HTTP_CREATED);
    }

    // ── Sondages ────────────────────────────────────────────────────────────

    /** Nouveau sondage : `question`, `options` (2 à 10), `multiple`. */
    #[Route(path: '/channels/{id}/polls', name: 'poll_create', requirements: ['id' => RouteRequirements::UUID], methods: ['POST'])]
    public function createPoll(string $id, Request $request): Response
    {
        $channel = $this->channelOr404($id);
        $this->denyAccessUnlessGranted(ChannelVoter::POST, $channel);
        $data = $this->payload($request);
        $question = is_string($data['question'] ?? null) ? trim($data['question']) : '';
        if ('' === $question || mb_strlen($question) > 300) {
            return $this->refuse('question', '' === $question ? 'discuss.poll.question_required' : 'discuss.poll.question_too_long');
        }
        $options = [];
        foreach (is_array($data['options'] ?? null) ? $data['options'] : [] as $option) {
            $label = is_string($option) ? mb_substr(trim($option), 0, Poll::OPTION_MAX) : '';
            if ('' !== $label && !in_array(mb_strtolower($label), array_map('mb_strtolower', $options), true)) {
                $options[] = $label;
            }
        }
        if (count($options) < Poll::MIN_OPTIONS || count($options) > Poll::MAX_OPTIONS) {
            return $this->refuse('options', 'discuss.poll.options_count', ['%min%' => Poll::MIN_OPTIONS, '%max%' => Poll::MAX_OPTIONS]);
        }
        $message = $this->discussion->post($channel, $this->me(), $question);
        $this->em->persist(new Poll($message, $options, (bool) ($data['multiple'] ?? false)));
        $this->em->flush();

        return $this->json($this->present($message), Response::HTTP_CREATED);
    }

    /** Voter : `options` = indices choisis (un seul si le sondage n'est pas multiple) ; liste vide = retirer mon vote. */
    #[Route(path: '/polls/{id}/vote', name: 'poll_vote', requirements: ['id' => RouteRequirements::UUID], methods: ['POST'])]
    public function vote(string $id, Request $request): Response
    {
        $poll = $this->pollOr404($id);
        $message = $poll->getMessage();
        $this->denyAccessUnlessGranted(ChannelVoter::POST, $message->getChannel());
        if ($poll->isClosed() || $message->isDeleted()) {
            return $this->refuse('options', 'discuss.poll.closed');
        }
        $chosen = array_values(array_unique(array_filter(is_array($this->payload($request)['options'] ?? null) ? $this->payload($request)['options'] : [], 'is_int')));
        foreach ($chosen as $index) {
            if ($index < 0 || $index >= count($poll->getOptions())) {
                return $this->refuse('options', 'discuss.poll.option_invalid');
            }
        }
        if (!$poll->isMultiple() && count($chosen) > 1) {
            return $this->refuse('options', 'discuss.poll.single_choice');
        }
        $me = $this->me();
        foreach ($poll->getVotes()->toArray() as $vote) {
            if ($vote->getUser()->getId() === $me->getId()) {
                $poll->getVotes()->removeElement($vote);
            }
        }
        // Les anciens votes partent avant les nouveaux (contrainte d'unicité).
        $this->em->flush();
        foreach ($chosen as $index) {
            $poll->getVotes()->add(new PollVote($poll, $me, $index));
        }
        $message->touch();
        $this->em->flush();

        return $this->json($this->present($message));
    }

    /** Clore un sondage : son auteur ou le propriétaire de la conversation. */
    #[Route(path: '/polls/{id}/close', name: 'poll_close', requirements: ['id' => RouteRequirements::UUID], methods: ['POST'])]
    public function closePoll(string $id): Response
    {
        $poll = $this->pollOr404($id);
        $message = $poll->getMessage();
        $this->denyAccessUnlessGranted(ChannelVoter::VIEW, $message->getChannel());
        $me = $this->me();
        if ($message->getAuthor()?->getId() !== $me->getId() && !$this->isGranted(ChannelVoter::MANAGE, $message->getChannel())) {
            return $this->refuse('id', 'discuss.poll.not_yours', [], Response::HTTP_FORBIDDEN);
        }
        $poll->close();
        $message->touch();
        $this->em->flush();

        return $this->json($this->present($message));
    }

    // ── Mécanique ───────────────────────────────────────────────────────────

    /** @return array<string, mixed> */
    private function present(Message $message): array
    {
        $me = $this->me();

        return Presenter::message($message, $me, Presenter::context($this->em, [$message], $me));
    }

    /**
     * @param list<Message> $messages
     *
     * @return list<array<string, mixed>>
     */
    private function presentAll(array $messages, bool $withChannel = false): array
    {
        $me = $this->me();
        $context = Presenter::context($this->em, $messages, $me);

        return array_map(static fn (Message $m) => Presenter::message($m, $me, $context) + ($withChannel ? ['channel' => Presenter::channel($m->getChannel(), $me)] : []), $messages);
    }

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

    private function pollOr404(string $id): Poll
    {
        $poll = $this->em->getRepository(Poll::class)->find($id);
        if (!$poll instanceof Poll) {
            throw $this->createNotFoundException();
        }

        return $poll;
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

    /** @param array<string, mixed> $params */
    private function refuse(string $field, string $key, array $params = [], int $status = Response::HTTP_UNPROCESSABLE_ENTITY): Response
    {
        $message = $this->getTranslator()->trans($key, $params, 'validators');

        return $this->json(['title' => $message, 'violations' => [$field => [$message]]], $status);
    }
}
