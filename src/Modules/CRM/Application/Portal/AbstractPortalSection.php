<?php

declare(strict_types=1);

namespace App\Modules\CRM\Application\Portal;

use App\Core\Localization\Localization;
use App\Modules\CRM\Domain\Entity\Customer;
use App\Modules\CRM\Domain\Entity\PortalAccess;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Valeurs par défaut d'une rubrique : pas de PDF, pas d'action, pas de
 * création ; aides pour paginer et traduire.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
abstract class AbstractPortalSection implements PortalSection
{
    public function __construct(protected readonly EntityManagerInterface $em, protected readonly TranslatorInterface $translator)
    {
    }

    public function pending(Customer $customer): int
    {
        return 0;
    }

    public function pdf(Customer $customer, string $id, string $locale): ?Response
    {
        return null;
    }

    public function act(Customer $customer, PortalAccess $access, string $id, string $action, array $data): ?string
    {
        return 'portal.action_unknown';
    }

    public function createFields(string $locale): array
    {
        return [];
    }

    public function create(Customer $customer, PortalAccess $access, array $data, string $locale): array|string
    {
        return 'portal.action_unknown';
    }

    /** @return array{items: list<object>, total: int} */
    protected function paginate(QueryBuilder $qb, int $page, int $limit): array
    {
        $total = (int) (clone $qb)->select('COUNT(e.id)')->resetDQLPart('orderBy')->getQuery()->getSingleScalarResult();
        $items = $qb->setFirstResult(max(0, $page - 1) * $limit)->setMaxResults($limit)->getQuery()->getResult();

        return ['items' => $items, 'total' => $total];
    }

    protected function enum(string $enum, string $value, string $locale): string
    {
        return $this->translator->trans($enum.'.'.$value, [], 'enums', $locale);
    }

    protected function label(string $key, string $locale, array $params = []): string
    {
        return $this->translator->trans($key, $params, 'portal', $locale);
    }

    protected static function date(?\DateTimeInterface $date): ?string
    {
        return $date?->format('Y-m-d');
    }

    protected static function money(float $amount, string $currency): float
    {
        return round($amount, Localization::decimals($currency));
    }

    /** Pièce du client, ou null. */
    protected function own(string $class, string $id, Customer $customer): ?object
    {
        if (1 !== preg_match('/^[0-9a-f-]{36}$/i', $id)) {
            return null;
        }
        $entity = $this->em->find($class, $id);

        return null !== $entity && method_exists($entity, 'getCustomer') && $entity->getCustomer()?->getId() === $customer->getId() ? $entity : null;
    }
}
