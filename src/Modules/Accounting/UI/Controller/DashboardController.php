<?php

declare(strict_types=1);

namespace App\Modules\Accounting\UI\Controller;

use App\Core\Dashboard\AbstractDashboardController;
use App\Core\View\EnumLabelResolver;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Indicateurs du tableau de bord Comptabilité, en une seule réponse.
 *
 * Tous les montants sont dans la devise de la société : une facture en devise
 * compte pour son montant converti au cours de la facture, un règlement pour
 * ce qu'il a réellement apporté en trésorerie.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(path: '/api/accounting/dashboard', name: 'accounting_dashboard', methods: ['GET'])]
class DashboardController extends AbstractDashboardController
{
    /** Hors taxes, converti au cours de la facture. */
    private const NET_IN_COMPANY_CURRENCY = 'subtotal * COALESCE(exchange_rate, 1)';

    /** Reste dû : figé à la comptabilisation ; ancien enregistrement sans cours : même devise. */
    private const DUE_IN_COMPANY_CURRENCY = 'COALESCE(company_total - company_paid, total - amount_paid)';

    public function __invoke(Request $request, EntityManagerInterface $em, EnumLabelResolver $labels): Response
    {
        $this->denyAccessUnlessGranted('view_invoices', 'accounting');
        $this->boot($request, $em);
        $s = $this->scope();
        $month = (new \DateTimeImmutable('first day of this month'))->format('Y-m-d');
        $net = self::NET_IN_COMPANY_CURRENCY;
        $due = self::DUE_IN_COMPANY_CURRENCY;

        return $this->json([
            'revenueMonth' => $this->scalar("SELECT COALESCE(SUM(CASE WHEN type = 'customer_refund' THEN -{$net} ELSE {$net} END), 0) FROM acc_invoices WHERE {$s} AND type IN ('customer_invoice', 'customer_refund') AND status IN ('posted', 'paid') AND invoice_date >= :m", ['m' => $month]),
            'collectedMonth' => $this->scalar("SELECT COALESCE(SUM(COALESCE(p.company_amount, p.amount * COALESCE(i.exchange_rate, 1))), 0) FROM acc_payments p JOIN acc_invoices i ON i.id = p.invoice_id WHERE {$this->scope('p')} AND i.type = 'customer_invoice' AND p.payment_date >= :m", ['m' => $month]),
            'receivable' => $this->scalar("SELECT COALESCE(SUM({$due}), 0) FROM acc_invoices WHERE {$s} AND type = 'customer_invoice' AND status = 'posted'"),
            'payable' => $this->scalar("SELECT COALESCE(SUM({$due}), 0) FROM acc_invoices WHERE {$s} AND type = 'supplier_bill' AND status = 'posted'"),
            'overdue' => $this->scalar("SELECT COUNT(id) FROM acc_invoices WHERE {$s} AND type = 'customer_invoice' AND status = 'posted' AND due_date < :today", ['today' => $this->today()]),
            'drafts' => $this->scalar("SELECT COUNT(id) FROM acc_invoices WHERE {$s} AND status = 'draft'"),
            'revenueByMonth' => $this->monthly("SELECT to_char(invoice_date, 'YYYY-MM') AS m, SUM({$net}) AS value FROM acc_invoices WHERE {$s} AND type = 'customer_invoice' AND status IN ('posted', 'paid') AND invoice_date >= :since GROUP BY m", $request),
            'invoicesByStatus' => $this->enumSeries($labels, 'accounting_invoice_status', "SELECT status AS k, COUNT(id) AS value FROM acc_invoices WHERE {$s} AND type = 'customer_invoice' GROUP BY status", $request),
            'topCustomers' => $this->series("SELECT c.name AS label, SUM(i.subtotal * COALESCE(i.exchange_rate, 1)) AS value FROM acc_invoices i JOIN crm_customers c ON c.id = i.customer_id WHERE {$this->scope('i')} AND i.type = 'customer_invoice' AND i.status IN ('posted', 'paid') GROUP BY c.name ORDER BY value DESC LIMIT 6"),
            'currency' => $this->currencyInfo(),
        ]);
    }
}
