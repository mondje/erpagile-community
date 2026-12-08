<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\AuditEntry;
use App\Routing\RouteRequirements;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Consultation du journal d'audit (lecture seule) : réservée à
 * l'administration (niveau Administration du module Administration).
 *
 *   GET /api/audit?from=&to=&action=&entityType=&entityId=&userId=&q=
 *   GET /api/audit/{id}
 *
 * Sont visibles les entrées de la société active et celles sans société
 * (connexions, sauvegardes).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(path: '/api/audit', name: 'app_audit_')]
final class AuditController extends AbstractController
{
    public const PERMISSION = 'manage_audit';

    #[Route(name: 'list', methods: ['GET'])]
    public function list(Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted(self::PERMISSION, 'admin');
        $export = filter_var($request->query->get('export', false), FILTER_VALIDATE_BOOLEAN);
        ['page' => $page, 'limit' => $limit, 'offset' => $offset] = $this->getPaginationParams($request);
        if ($export) {
            [$limit, $offset] = [5000, 0];
        }

        $qb = $em->createQueryBuilder()->select('a')->from(AuditEntry::class, 'a');
        $company = $this->companyId($request, $em);
        $qb->andWhere('a.companyId = :company OR a.companyId IS NULL')->setParameter('company', $company);

        foreach (['action' => 'action', 'entityType' => 'entityType', 'entityId' => 'entityId', 'userId' => 'userId'] as $param => $field) {
            $value = trim((string) $request->query->get($param, ''));
            if ('' !== $value) {
                $qb->andWhere("a.{$field} = :{$param}")->setParameter($param, $value);
            }
        }
        foreach (['from' => '>=', 'to' => '<'] as $param => $op) {
            $value = (string) $request->query->get($param, '');
            if ('' !== $value) {
                try {
                    $date = new \DateTimeImmutable($value);
                } catch (\Exception) {
                    throw new BadRequestHttpException($this->getTranslator()->trans('http_error.bad_request', [], 'errors'));
                }
                // « au » inclut toute la journée.
                $qb->andWhere("a.occurredAt {$op} :{$param}")->setParameter($param, 'to' === $param ? $date->modify('+1 day') : $date);
            }
        }
        $search = trim((string) $request->query->get('q', ''));
        if ('' !== $search) {
            $qb->andWhere('LOWER(a.entityLabel) LIKE :q OR LOWER(a.userLabel) LIKE :q OR LOWER(a.entityType) LIKE :q')
                ->setParameter('q', '%'.mb_strtolower(addcslashes($search, '%_')).'%');
        }

        $total = (int) (clone $qb)->select('COUNT(a.id)')->getQuery()->getSingleScalarResult();
        $items = $qb->orderBy('a.occurredAt', 'DESC')->addOrderBy('a.id', 'DESC')
            ->setFirstResult($offset)->setMaxResults($limit)->getQuery()->getResult();

        return $this->jsonPaginated($items, $total, $page, $limit, ['groups' => ['summary']]);
    }

    #[Route(path: '/{id}', name: 'read', requirements: ['id' => RouteRequirements::UUID], methods: ['GET'])]
    public function read(string $id, Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted(self::PERMISSION, 'admin');
        $entry = $em->getRepository(AuditEntry::class)->find($id);
        $company = $this->companyId($request, $em);
        if (!$entry || (null !== $entry->getCompanyId() && $entry->getCompanyId() !== $company)) {
            throw $this->createNotFoundException($this->getTranslator()->trans('http_error.not_found', ['%id%' => $id], 'errors'));
        }

        return $this->json($entry, context: ['groups' => ['summary', 'details']]);
    }

    private function companyId(Request $request, EntityManagerInterface $em): ?string
    {
        try {
            return $this->resolveCompanyOrThrow($request, $em)->getId();
        } catch (BadRequestHttpException) {
            return $this->getUserOrThrow()->getDefaultCompany()?->getId();
        }
    }
}
