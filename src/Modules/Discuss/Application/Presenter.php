<?php

declare(strict_types=1);

namespace App\Modules\Discuss\Application;

use App\Entity\User;
use App\Modules\Discuss\Domain\Entity\Attachment;
use App\Modules\Discuss\Domain\Entity\Channel;
use App\Modules\Discuss\Domain\Entity\ChannelMember;
use App\Modules\Discuss\Domain\Entity\Message;
use App\Modules\Discuss\Domain\Entity\Poll;
use App\Modules\Discuss\Domain\Enum\MessageKind;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Forme JSON des conversations, membres et messages servie à l'écran.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class Presenter
{
    /** @return array<string, mixed> */
    public static function user(?User $user): ?array
    {
        if (null === $user) {
            return null;
        }
        $first = trim($user->getFirstName());
        $last = trim($user->getLastName());

        return [
            'id' => (string) $user->getId(),
            'name' => trim($first.' '.$last),
            'initials' => mb_strtoupper(mb_substr($first, 0, 1).mb_substr($last, 0, 1)),
            'jobTitle' => $user->getJobTitle(),
            'photo' => $user->getPhoto(),
            'active' => $user->isActive(),
        ];
    }

    /**
     * @param array{unread: int, mentions: int}|null $counts
     *
     * @return array<string, mixed>
     */
    public static function channel(Channel $channel, User $me, ?array $counts = null, ?Message $last = null, bool $withMembers = false): array
    {
        $member = $channel->memberOf($me);
        $others = [];
        foreach ($channel->getMembers() as $m) {
            if ($m->getUser()?->getId() !== $me->getId()) {
                $others[] = $m->getUser();
            }
        }
        // Un message direct prend le nom des autres personnes.
        $name = $channel->isDirect()
            ? implode(', ', array_map(static fn (?User $u) => Discussion::name($u), $others)) ?: Discussion::name($me)
            : (string) $channel->getName();

        $out = [
            'id' => (string) $channel->getId(),
            'name' => $name,
            'description' => $channel->getDescription(),
            'kind' => $channel->getKind()->value,
            'archived' => $channel->isArchived(),
            'membersCount' => $channel->getMembers()->count(),
            'isMember' => null !== $member,
            'isOwner' => null !== $member && $member->isOwner(),
            'muted' => null !== $member && $member->isMuted(),
            'unread' => $counts['unread'] ?? 0,
            'mentions' => $counts['mentions'] ?? 0,
            'lastMessageAt' => $channel->getLastMessageAt()?->format(\DATE_ATOM),
            'lastReadMessageId' => $member?->getLastReadMessageId()?->toRfc4122(),
            'lastMessage' => null === $last ? null : self::preview($last),
            'peers' => $channel->isDirect() ? array_map(static fn (?User $u) => self::user($u), $others) : [],
        ];
        if ($withMembers) {
            $members = $channel->getMembers()->toArray();
            usort($members, static fn (ChannelMember $a, ChannelMember $b) => [!$a->isOwner(), Discussion::name($a->getUser())] <=> [!$b->isOwner(), Discussion::name($b->getUser())]);
            $out['members'] = array_map(static fn (ChannelMember $m) => self::user($m->getUser()) + ['role' => $m->getRole()->value], $members);
        }

        return $out;
    }

    /** @return array<string, mixed> */
    /**
     * Données liées d'une page de messages, lues en trois requêtes : favoris
     * de la personne, nombre de réponses, sondages et leurs votes.
     *
     * @param list<Message> $messages
     *
     * @return array{starred: array<string, true>, replies: array<string, int>, polls: array<string, Poll>}
     */
    public static function context(EntityManagerInterface $em, array $messages, User $me): array
    {
        $ids = array_map(static fn (Message $m) => (string) $m->getId(), $messages);
        if ([] === $ids) {
            return ['starred' => [], 'replies' => [], 'polls' => []];
        }
        $db = $em->getConnection();
        $list = [\Doctrine\DBAL\ArrayParameterType::STRING];
        $starred = array_fill_keys($db->fetchFirstColumn('SELECT message_id FROM dsc_stars WHERE user_id = ? AND message_id IN (?)', [(string) $me->getId(), $ids], [\Doctrine\DBAL\ParameterType::STRING, \Doctrine\DBAL\ArrayParameterType::STRING]), true);
        $replies = [];
        foreach ($db->fetchAllAssociative('SELECT parent_id, COUNT(id) AS n FROM dsc_messages WHERE parent_id IN (?) AND deleted_at IS NULL GROUP BY parent_id', [$ids], $list) as $row) {
            $replies[(string) $row['parent_id']] = (int) $row['n'];
        }
        $polls = [];
        foreach ($em->createQueryBuilder()->select('p', 'v', 'vu')->from(Poll::class, 'p')->leftJoin('p.votes', 'v')->leftJoin('v.user', 'vu')
            ->where('IDENTITY(p.message) IN (:ids)')->setParameter('ids', $ids)->getQuery()->getResult() as $poll) {
            $polls[(string) $poll->getMessage()->getId()] = $poll;
        }

        return ['starred' => $starred, 'replies' => $replies, 'polls' => $polls];
    }

    /** @param array{starred?: array<string, true>, replies?: array<string, int>, polls?: array<string, Poll>} $context */
    public static function message(Message $message, User $me, array $context = []): array
    {
        $reactions = [];
        foreach ($message->getReactions() as $reaction) {
            $emoji = $reaction->getEmoji();
            $reactions[$emoji] ??= ['emoji' => $emoji, 'count' => 0, 'mine' => false, 'users' => []];
            ++$reactions[$emoji]['count'];
            $reactions[$emoji]['users'][] = Discussion::name($reaction->getUser());
            if ($reaction->getUser()?->getId() === $me->getId()) {
                $reactions[$emoji]['mine'] = true;
            }
        }
        $parent = $message->getParent();
        $system = MessageKind::SYSTEM === $message->getKind();

        return [
            'id' => (string) $message->getId(),
            'channelId' => (string) $message->getChannel()?->getId(),
            'kind' => $message->getKind()->value,
            'author' => self::user($message->getAuthor()),
            'mine' => null !== $message->getAuthor() && $message->getAuthor()->getId() === $me->getId(),
            'body' => $system ? null : $message->getBody(),
            'system' => $system ? self::system((string) $message->getBody()) : null,
            'mentions' => $message->getMentions(),
            'mentionsMe' => in_array((string) $me->getId(), $message->getMentions(), true),
            'createdAt' => $message->getCreatedAt()->format(\DATE_ATOM),
            'editedAt' => $message->getEditedAt()?->format(\DATE_ATOM),
            'deleted' => $message->isDeleted(),
            'changeMark' => $message->getChangeMark(),
            'parent' => null === $parent ? null : [
                'id' => (string) $parent->getId(),
                'author' => Discussion::name($parent->getAuthor()),
                'body' => $parent->isDeleted() ? null : mb_substr((string) $parent->getBody(), 0, 160),
                'deleted' => $parent->isDeleted(),
            ],
            'attachments' => $message->isDeleted() ? [] : array_map(static fn (Attachment $a) => self::attachment($a), array_values($message->getAttachments()->toArray())),
            'reactions' => array_values($reactions),
            'pinned' => null !== $message->getPinnedAt() && !$message->isDeleted(),
            'pinnedBy' => null === $message->getPinnedAt() ? null : Discussion::name($message->getPinnedBy()),
            'forwardedFrom' => $message->getForwardedFrom(),
            'starred' => isset($context['starred'][(string) $message->getId()]),
            'replyCount' => $context['replies'][(string) $message->getId()] ?? 0,
            'poll' => isset($context['polls'][(string) $message->getId()]) && !$message->isDeleted() ? self::poll($context['polls'][(string) $message->getId()], $me) : null,
        ];
    }

    /** @return array<string, mixed> résultats du sondage, mes choix, qui a voté quoi */
    public static function poll(Poll $poll, User $me): array
    {
        $options = [];
        foreach ($poll->getOptions() as $i => $label) {
            $options[$i] = ['label' => $label, 'count' => 0, 'mine' => false, 'voters' => []];
        }
        $voters = [];
        foreach ($poll->getVotes() as $vote) {
            $i = $vote->getOptionIndex();
            if (!isset($options[$i])) {
                continue;
            }
            ++$options[$i]['count'];
            $options[$i]['voters'][] = Discussion::name($vote->getUser());
            $voters[(string) $vote->getUser()->getId()] = true;
            if ($vote->getUser()->getId() === $me->getId()) {
                $options[$i]['mine'] = true;
            }
        }

        return [
            'id' => (string) $poll->getId(),
            'multiple' => $poll->isMultiple(),
            'closed' => $poll->isClosed(),
            'voters' => count($voters),
            'options' => array_values($options),
        ];
    }

    /** @return array<string, mixed> */
    public static function attachment(Attachment $a): array
    {
        return [
            'id' => (string) $a->getId(),
            'kind' => $a->getKind()->value,
            'name' => $a->getName(),
            'mimeType' => $a->getMimeType(),
            'size' => $a->getSize(),
            'duration' => $a->getDuration(),
            'url' => '/api/discuss/attachments/'.$a->getId(),
        ];
    }

    /** Aperçu du dernier message, pour la liste des conversations. */
    private static function preview(Message $message): array
    {
        $first = $message->getAttachments()->first();

        return [
            'author' => Discussion::name($message->getAuthor()),
            'body' => MessageKind::SYSTEM === $message->getKind() || $message->isDeleted() ? null : mb_substr((string) $message->getBody(), 0, 120),
            'attachment' => false === $first || $message->isDeleted() ? null : $first->getKind()->value,
            'deleted' => $message->isDeleted(),
            'system' => MessageKind::SYSTEM === $message->getKind() ? self::system((string) $message->getBody()) : null,
        ];
    }

    /** @return array{key: string, params: array<string, mixed>} */
    private static function system(string $body): array
    {
        [$key, $json] = array_pad(explode('|', substr($body, 7), 2), 2, '{}');

        return ['key' => $key, 'params' => json_decode($json, true) ?: []];
    }
}
