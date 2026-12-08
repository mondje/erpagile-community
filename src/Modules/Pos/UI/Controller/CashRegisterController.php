<?php

declare(strict_types=1);

namespace App\Modules\Pos\UI\Controller;

use App\Core\Crud\ResourceController;
use App\Modules\Pos\Domain\Entity\CashRegister;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Caisses (postes d'encaissement) : nom, emplacement, fond de caisse proposé,
 * largeur du rouleau et textes des tickets.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(path: '/api/pos/registers', name: 'pos_registers_')]
class CashRegisterController extends ResourceController
{
    protected static function entityClass(): string
    {
        return CashRegister::class;
    }

    protected static function moduleCode(): string
    {
        return 'pos';
    }

    protected static function permissionResource(): string
    {
        return 'cash_registers';
    }

    protected static function readOnlyFields(): array
    {
        return ['isOpen', 'currentSession', 'sessions', 'openSession'];
    }

    protected static function searchFields(): array
    {
        return ['name', 'code', 'location'];
    }

    protected static function sortFields(): array
    {
        return ['name', 'code', 'location', 'createdAt'];
    }

    protected static function filters(): array
    {
        return ['active' => ['active']];
    }

    protected static function defaultSort(): array
    {
        return ['name', 'ASC'];
    }
}
