<?php

declare(strict_types=1);

namespace App\Modules\Accounting\UI\Controller;

use App\Core\Crud\ResourceController;
use App\Core\Localization\Localization;
use App\Modules\Accounting\Application\ExchangeRates;
use App\Modules\Accounting\Domain\Entity\ExchangeRate;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Cours de change de la société, et cours applicable à une date :
 *   GET /api/accounting/exchange-rates/applicable?currency=USD&date=2026-10-04
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(path: '/api/accounting/exchange-rates', name: 'accounting_exchange_rates_')]
class ExchangeRateController extends ResourceController
{
    protected static function entityClass(): string
    {
        return ExchangeRate::class;
    }

    protected static function moduleCode(): string
    {
        return 'accounting';
    }

    protected static function permissionResource(): string
    {
        return 'exchange_rates';
    }

    protected static function dates(): array
    {
        return ['rateDate'];
    }

    protected static function searchFields(): array
    {
        return ['currency', 'source'];
    }

    protected static function sortFields(): array
    {
        return ['rateDate', 'currency', 'rate', 'createdAt'];
    }

    protected static function filters(): array
    {
        return ['currency' => ['currency'], 'from' => ['rateDate', 'gte'], 'to' => ['rateDate', 'lte']];
    }

    protected static function defaultSort(): array
    {
        return ['rateDate', 'DESC'];
    }

    /**
     * La devise de la société n'a pas de cours : elle vaut 1. ResourceController
     * lui donne cette devise par défaut ; le formulaire doit en choisir une autre.
     */
    protected function check(object $entity, EntityManagerInterface $em, bool $creating): array
    {
        /* @var ExchangeRate $entity */
        return $entity->getCurrency() === Localization::currency($entity->getCompany()) ? ['currency' => ['accounting.fx.same_currency']] : [];
    }

    #[Route(path: '/applicable', name: 'applicable', methods: ['GET'], priority: 10)]
    public function applicable(Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('view_exchange_rates', 'accounting');
        $company = $this->listCompany($request, $em) ?? $this->getUserOrThrow()->getDefaultCompany();
        $currency = strtoupper((string) $request->query->get('currency', ''));
        try {
            $date = new \DateTimeImmutable((string) $request->query->get('date', 'today'));
        } catch (\Exception) {
            throw new BadRequestHttpException($this->getTranslator()->trans('http_error.bad_request', [], 'errors'));
        }

        return $this->json([
            'currency' => $currency,
            'companyCurrency' => Localization::currency($company),
            'date' => $date->format('Y-m-d'),
            'rate' => ExchangeRates::rate($em, $company, $currency, $date),
        ]);
    }
}
