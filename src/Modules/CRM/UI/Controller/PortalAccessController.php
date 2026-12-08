<?php

declare(strict_types=1);

namespace App\Modules\CRM\UI\Controller;

use App\Core\Crud\ResourceController;
use App\Modules\CRM\Application\Portal\PortalAuth;
use App\Modules\CRM\Domain\Entity\Customer;
use App\Modules\CRM\Domain\Entity\PortalAccess;
use App\Routing\RouteRequirements;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Accès au portail client : qui, chez quel client, peut se connecter.
 * « Inviter » envoie le lien de connexion ; fermer l'accès (ou le supprimer)
 * coupe aussitôt ses sessions.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(path: '/api/crm/portal-accesses', name: 'crm_portal_accesses_')]
class PortalAccessController extends ResourceController
{
    public function __construct(private readonly PortalAuth $auth)
    {
    }

    protected static function entityClass(): string
    {
        return PortalAccess::class;
    }

    protected static function moduleCode(): string
    {
        return 'crm';
    }

    protected static function permissionResource(): string
    {
        return 'portal_accesses';
    }

    protected static function relations(): array
    {
        return ['customer' => Customer::class];
    }

    protected static function readOnlyFields(): array
    {
        return ['invitedAt', 'lastLoginAt'];
    }

    protected static function searchFields(): array
    {
        return ['email', 'name', 'customer.name'];
    }

    protected static function sortFields(): array
    {
        return ['email', 'name', 'lastLoginAt', 'invitedAt', 'createdAt'];
    }

    protected static function filters(): array
    {
        return ['customerId' => ['customer', 'ref'], 'enabled' => ['enabled']];
    }

    protected static function defaultSort(): array
    {
        return ['createdAt', 'DESC'];
    }

    protected function prepare(object $entity, array $data, EntityManagerInterface $em, bool $creating): void
    {
        /** @var PortalAccess $entity */
        $customer = $entity->getCustomer();
        if ('' === $entity->getEmail() && null !== $customer?->getEmail()) {
            $entity->setEmail((string) $customer->getEmail());
        }
        if (null === $entity->getName() && $creating) {
            $entity->setName($customer?->getName());
        }
    }

    protected function afterSave(object $entity, EntityManagerInterface $em, bool $created): void
    {
        /** @var PortalAccess $entity */
        if (!$entity->isEnabled()) {
            $this->auth->revoke($entity);
        }
    }

    #[Route(path: '/{id}/invite', name: 'invite', requirements: ['id' => RouteRequirements::UUID], methods: ['POST'])]
    public function invite(string $id, Request $request, EntityManagerInterface $em): Response
    {
        return $this->transition($id, $request, $em, function (PortalAccess $access): ?string {
            try {
                $this->auth->invite($access);
            } catch (\DomainException $e) {
                return $e->getMessage();
            }

            return null;
        }, permission: 'manage_portal_accesses');
    }
}
