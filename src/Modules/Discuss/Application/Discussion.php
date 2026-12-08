<?php

declare(strict_types=1);

namespace App\Modules\Discuss\Application;

use App\Entity\User;
use App\Modules\Discuss\Domain\Entity\Channel;
use App\Modules\Discuss\Domain\Entity\ChannelMember;
use App\Modules\Discuss\Domain\Entity\Message;
use App\Modules\Discuss\Domain\Entity\Reaction;
use App\Modules\Discuss\Domain\Enum\ChannelKind;
use App\Modules\Discuss\Domain\Enum\MemberRole;
use App\Modules\Discuss\Domain\Enum\MessageKind;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Règles de la discussion : conversations (canal, messages directs uniques
 * par groupe de personnes), arrivées et départs (notés dans la conversation),
 * messages (texte, mentions limitées aux membres, réponse dans la même
 * conversation), réactions, lecture et non-lus.
 *
 * Les notes du système portent une clé de texte et ses paramètres
 * (`system:clé|{json}`) : l'écran les affiche dans la langue de chacun.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class Discussion
{
    public const DIRECT_MAX = 8;
    public const EMOJI_MAX = 32;

    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    /** @param list<User> $members */
    public function createChannel(User $owner, string $name, ?string $description, ChannelKind $kind, array $members): Channel
    {
        $channel = (new Channel())->setName($name)->setDescription($description)->setKind($kind);
        $channel->addMember($owner, MemberRole::OWNER);
        foreach ($members as $user) {
            $channel->addMember($user);
        }
        $this->em->persist($channel);
        $this->system($channel, $owner, 'created', ['name' => $name]);

        return $channel;
    }

    /**
     * Messages directs avec ces personnes : la conversation existante, sinon
     * une nouvelle (deux personnes ou un petit groupe).
     *
     * @param list<User> $others
     */
    public function openDirect(User $me, array $others): Channel
    {
        $people = array_values(array_filter($others, static fn (User $u) => $u->getId() !== $me->getId()));
        $people[] = $me;
        $key = Channel::directKeyOf($people);
        $existing = $this->em->getRepository(Channel::class)->findOneBy(['directKey' => $key]);
        if ($existing instanceof Channel) {
            return $existing;
        }
        $channel = (new Channel())->setKind(ChannelKind::DIRECT)->setDirectKey($key);
        foreach ($people as $user) {
            $channel->addMember($user);
        }
        $this->em->persist($channel);

        return $channel;
    }

    public function join(Channel $channel, User $user): ChannelMember
    {
        $member = $channel->memberOf($user);
        if (null === $member) {
            $member = $channel->addMember($user);
            $this->system($channel, $user, 'joined', ['user' => self::name($user)]);
        }

        return $member;
    }

    /** @param list<User> $users */
    public function invite(Channel $channel, User $by, array $users): int
    {
        $added = 0;
        foreach ($users as $user) {
            if (null === $channel->memberOf($user) && $user->isActive()) {
                $channel->addMember($user);
                $this->system($channel, $by, 'added', ['user' => self::name($user), 'by' => self::name($by)]);
                ++$added;
            }
        }

        return $added;
    }

    /**
     * Départ (ou retrait par le propriétaire). Le dernier propriétaire qui part
     * transmet le canal au plus ancien membre ; un canal vide est archivé.
     */
    public function leave(Channel $channel, ChannelMember $member, ?User $by = null): void
    {
        $user = $member->getUser();
        $wasOwner = $member->isOwner();
        $channel->removeMember($member);
        if (null !== $user) {
            null === $by || $by->getId() === $user->getId()
                ? $this->system($channel, $user, 'left', ['user' => self::name($user)])
                : $this->system($channel, $by, 'removed', ['user' => self::name($user), 'by' => self::name($by)]);
        }
        if ($channel->getMembers()->isEmpty()) {
            $channel->setArchived(true);

            return;
        }
        if ($wasOwner && !$channel->isDirect()) {
            $owners = array_filter($channel->getMembers()->toArray(), static fn (ChannelMember $m) => $m->isOwner());
            if ([] === $owners) {
                $members = $channel->getMembers()->toArray();
                usort($members, static fn (ChannelMember $a, ChannelMember $b) => $a->getCreatedAt() <=> $b->getCreatedAt());
                $members[0]->setRole(MemberRole::OWNER);
            }
        }
    }

    /**
     * Nouveau message. Les mentions ne retiennent que des membres de la
     * conversation ; une réponse vise un message de la même conversation.
     *
     * @param list<string> $mentions
     */
    public function post(Channel $channel, User $author, ?string $body, array $mentions = [], ?Message $parent = null): Message
    {
        $members = [];
        foreach ($channel->getMembers() as $member) {
            $members[(string) $member->getUser()?->getId()] = true;
        }
        $message = (new Message())
            ->setChannel($channel)
            ->setAuthor($author)
            ->setBody(null === $body || '' === trim($body) ? null : $body)
            ->setMentions(array_values(array_filter($mentions, static fn (string $id) => isset($members[$id]))))
            ->setParent(null !== $parent && $parent->getChannel() === $channel ? $parent : null);
        $this->em->persist($message);
        $channel->setLastMessageAt($message->getCreatedAt());
        // Écrire, c'est avoir lu la conversation jusque-là.
        $channel->memberOf($author)?->setLastReadMessageId(Uuid::fromString((string) $message->getId()))->setLastReadAt($message->getCreatedAt());

        return $message;
    }

    /** Ajoute ou retire la réaction de cette personne (bascule). Vrai si elle est ajoutée. */
    public function react(Message $message, User $user, string $emoji): bool
    {
        foreach ($message->getReactions() as $reaction) {
            if ($reaction->getEmoji() === $emoji && $reaction->getUser()?->getId() === $user->getId()) {
                $message->getReactions()->removeElement($reaction);
                $message->touch();

                return false;
            }
        }
        $message->getReactions()->add((new Reaction())->setMessage($message)->setUser($user)->setEmoji($emoji));
        $message->touch();

        return true;
    }

    /** Marque la conversation lue jusqu'au dernier message. */
    public function markRead(Channel $channel, User $user): void
    {
        $member = $channel->memberOf($user);
        if (null === $member) {
            return;
        }
        $last = $this->em->createQuery(sprintf('SELECT m.id FROM %s m WHERE m.channel = :c ORDER BY m.id DESC', Message::class))
            ->setParameter('c', $channel)->setMaxResults(1)->getOneOrNullResult();
        $member->setLastReadAt(new \DateTimeImmutable())->setLastReadMessageId(null === $last ? null : Uuid::fromString((string) $last['id']));
    }

    /**
     * Non-lus et mentions non lues, par conversation de cette personne (les
     * notes du système et ses propres messages ne comptent pas).
     *
     * @return array<string, array{unread: int, mentions: int}>
     */
    public function unreadCounts(User $user): array
    {
        $rows = $this->em->getConnection()->fetchAllAssociative(
            "SELECT m.channel_id AS channel, COUNT(*) AS unread,
                    SUM(CASE WHEN jsonb_exists(m.mentions::jsonb, :uid) THEN 1 ELSE 0 END) AS mentions
             FROM dsc_messages m
             JOIN dsc_members mb ON mb.channel_id = m.channel_id AND mb.user_id = :uid
             JOIN dsc_channels c ON c.id = m.channel_id AND c.archived = false
             WHERE m.deleted_at IS NULL AND m.kind = 'comment' AND (m.author_id IS NULL OR m.author_id <> :uid)
               AND (mb.last_read_message_id IS NULL OR m.id > mb.last_read_message_id)
             GROUP BY m.channel_id",
            ['uid' => (string) $user->getId()],
        );
        $out = [];
        foreach ($rows as $row) {
            $out[(string) $row['channel']] = ['unread' => (int) $row['unread'], 'mentions' => (int) $row['mentions']];
        }

        return $out;
    }

    /** Note du système dans la conversation (arrivée, départ, renommage…). */
    public function system(Channel $channel, ?User $author, string $key, array $params = []): Message
    {
        $message = (new Message())
            ->setChannel($channel)
            ->setAuthor($author)
            ->setKind(MessageKind::SYSTEM)
            ->setBody('system:'.$key.'|'.json_encode($params, JSON_UNESCAPED_UNICODE));
        $this->em->persist($message);
        $channel->setLastMessageAt($message->getCreatedAt());

        return $message;
    }

    public static function name(?User $user): string
    {
        return null === $user ? '' : trim($user->getFirstName().' '.$user->getLastName());
    }
}
