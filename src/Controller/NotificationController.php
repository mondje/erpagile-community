<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Notification;
use App\Routing\RouteRequirements;
use App\Shared\PersonRef;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Centre de notifications de l'utilisateur connecté : ses notifications
 * seulement, textes traduits dans la langue de l'écran.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(path: '/api/notifications', name: 'notifications_')]
final class NotificationController extends AbstractController
{
    #[Route(path: '', name: 'list', methods: ['GET'])]
    public function list(Request $request, EntityManagerInterface $em): Response
    {
        $me = $this->getUserOrThrow();
        $limit = min(100, max(1, (int) $request->query->get('limit', 30)));
        $qb = $em->createQueryBuilder()->select('n')->from(Notification::class, 'n')
            ->where('n.user = :me')->setParameter('me', $me)
            ->orderBy('n.createdAt', 'DESC')->addOrderBy('n.id', 'DESC')->setMaxResults($limit);
        if ('1' === $request->query->get('unread') || 'true' === $request->query->get('unread')) {
            $qb->andWhere('n.readAt IS NULL');
        }
        $locale = $request->getLocale();

        return $this->json([
            'data' => array_map(fn (Notification $n) => $this->present($n, $locale), $qb->getQuery()->getResult()),
            'unread' => $this->unread($em),
        ]);
    }

    #[Route(path: '/count', name: 'count', methods: ['GET'])]
    public function count(EntityManagerInterface $em): Response
    {
        return $this->json(['unread' => $this->unread($em)]);
    }

    #[Route(path: '/{id}/read', name: 'read', requirements: ['id' => RouteRequirements::UUID], methods: ['POST'])]
    public function read(string $id, EntityManagerInterface $em): Response
    {
        $notification = $em->find(Notification::class, $id);
        if (!$notification instanceof Notification || $notification->getUser()->getId() !== $this->getUserOrThrow()->getId()) {
            throw $this->createNotFoundException();
        }
        $notification->markRead();
        $em->flush();

        return $this->json(['unread' => $this->unread($em)]);
    }

    #[Route(path: '/read-all', name: 'read_all', methods: ['POST'])]
    public function readAll(EntityManagerInterface $em): Response
    {
        $em->createQuery('UPDATE '.Notification::class.' n SET n.readAt = :now WHERE n.user = :me AND n.readAt IS NULL')
            ->setParameter('now', new \DateTimeImmutable())->setParameter('me', $this->getUserOrThrow())->execute();

        return $this->json(['unread' => 0]);
    }

    private function unread(EntityManagerInterface $em): int
    {
        return (int) $em->createQuery('SELECT COUNT(n.id) FROM '.Notification::class.' n WHERE n.user = :me AND n.readAt IS NULL')
            ->setParameter('me', $this->getUserOrThrow())->getSingleScalarResult();
    }

    /** @return array<string, mixed> */
    private function present(Notification $n, string $locale): array
    {
        $t = $this->getTranslator();
        $params = [];
        foreach ($n->getParams() as $name => $value) {
            $params[$name] = is_array($value) && isset($value['key'])
                ? $t->trans((string) $value['key'], (array) ($value['params'] ?? []), (string) ($value['domain'] ?? 'notifications'), $locale)
                : (string) $value;
        }
        if (null !== $n->getActor()) {
            $params['%actor%'] ??= PersonRef::name($n->getActor());
        }

        return [
            'id' => (string) $n->getId(),
            'kind' => $n->getKind(),
            'text' => $t->trans($n->getMessageKey(), $params, 'notifications', $locale),
            'route' => $n->getRoute(),
            'actor' => PersonRef::of($n->getActor()),
            'company' => $n->getCompany()?->getName(),
            'createdAt' => $n->getCreatedAt()->format(\DATE_ATOM),
            'read' => null !== $n->getReadAt(),
        ];
    }
}
