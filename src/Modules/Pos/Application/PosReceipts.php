<?php

declare(strict_types=1);

namespace App\Modules\Pos\Application;

use App\Core\Document\PdfRenderer;
use App\Core\Document\Receipt;
use App\Core\Localization\Localization;
use App\Modules\Pos\Domain\Entity\CashSession;
use App\Modules\Pos\Domain\Entity\PosPayment;
use App\Modules\Pos\Domain\Enum\PaymentMethod;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Tickets de la caisse : ticket d'encaissement ou de remboursement, rapport X
 * (lecture en cours de session) et rapport Z (session fermée).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class PosReceipts
{
    public function __construct(
        private readonly TranslatorInterface $translator,
        private readonly PdfRenderer $renderer,
    ) {
    }

    public function payment(PosPayment $payment): Receipt
    {
        $locale = $this->renderer->documentLocale();
        $session = $payment->getSession();
        $register = $session?->getRegister();
        $receipt = new Receipt(
            $this->t($payment->isRefund() ? 'ticket.refund' : 'ticket.receipt', $locale),
            $payment->getNumber(),
            $payment->getPaidAt() ?? new \DateTime(),
            (string) ($session?->getCurrency() ?? Localization::currency($payment->getCompany())),
            $register?->getPaperWidth() ?? 80,
            $register?->getReceiptHeader(),
            $register?->getReceiptFooter(),
        );
        $receipt->addMeta($this->t('ticket.register', $locale), $register?->getName())
            ->addMeta($this->t('ticket.cashier', $locale), $payment->getCashierName())
            ->addMeta($this->t('ticket.origin', $locale), $payment->getSourceNumber())
            ->addMeta($this->t('ticket.reference', $locale), $payment->getReference())
            ->addMeta($this->t('ticket.refund_of', $locale), $payment->getRefundOf()?->getNumber());

        $receipt->addLine($payment->getLabel(), $payment->getSignedAmount());
        if ($payment->getTaxAmount() > 0) {
            $receipt->addTotal($this->t('ticket.net', $locale), $payment->getSignedAmount() - ($payment->isRefund() ? -1 : 1) * $payment->getTaxAmount());
            $receipt->addTotal($this->t('ticket.tax', $locale), ($payment->isRefund() ? -1 : 1) * $payment->getTaxAmount());
        }
        $receipt->addTotal($this->t($payment->isRefund() ? 'ticket.refunded' : 'ticket.total', $locale), $payment->getSignedAmount(), true);
        $receipt->addPayment($this->method($payment->getMethod(), $locale), $payment->getTendered() ?? $payment->getAmount());
        $receipt->change = $payment->getChangeGiven();

        return $receipt;
    }

    /** Rapport X (session ouverte) ou Z (session fermée). */
    public function sessionReport(CashSession $session): Receipt
    {
        $locale = $this->renderer->documentLocale();
        $register = $session->getRegister();
        $currency = $session->getCurrency();
        $money = fn (float $v): string => $this->money($v, $currency, $locale);
        $closed = !$session->isOpen();

        $receipt = new Receipt(
            $this->t($closed ? 'ticket.z_report' : 'ticket.x_report', $locale),
            $session->getNumber(),
            $session->getClosedAt() ?? new \DateTime(),
            $currency,
            $register?->getPaperWidth() ?? 80,
            $register?->getReceiptHeader(),
        );
        $receipt->addMeta($this->t('ticket.register', $locale), $register?->getName())
            ->addMeta($this->t('ticket.cashier', $locale), $session->getCashierName())
            ->addMeta($this->t('ticket.opened_at', $locale), $this->dateTime($session->getOpenedAt(), $locale))
            ->addMeta($this->t('ticket.closed_at', $locale), $this->dateTime($session->getClosedAt(), $locale))
            ->addMeta($this->t('ticket.closed_by', $locale), $session->getClosedBy())
            ->addMeta($this->t('ticket.journal', $locale), $session->getJournalReference());

        $tax = 0.0;
        foreach ($session->getPayments() as $payment) {
            $tax += ($payment->isRefund() ? -1 : 1) * $payment->getTaxAmount();
        }
        $receipt->addSection($this->t('ticket.sales', $locale), [
            ['label' => $this->t('ticket.payments_count', $locale), 'value' => (string) $session->getPaymentsCount()],
            ['label' => $this->t('ticket.gross_sales', $locale), 'value' => $money($session->getTotalSales())],
            ['label' => $this->t('ticket.refunds', $locale), 'value' => $money(-$session->getTotalRefunds())],
            ['label' => $this->t('ticket.net_sales', $locale), 'value' => $money($session->getNetSales())],
            ['label' => $this->t('ticket.of_which_tax', $locale), 'value' => $money($tax)],
            ['label' => $this->t('ticket.average_ticket', $locale), 'value' => $money($session->getAverageTicket())],
        ]);

        $byMethod = [];
        foreach (PaymentMethod::cases() as $method) {
            foreach ($session->getByMethod() as $row) {
                if ($row['method'] === $method->value) {
                    $byMethod[] = ['label' => $this->method($method, $locale).' ('.$row['count'].')', 'value' => $money($row['amount'])];
                }
            }
        }
        if ([] !== $byMethod) {
            $receipt->addSection($this->t('ticket.by_method', $locale), $byMethod);
        }

        $cash = [
            ['label' => $this->t('ticket.opening_float', $locale), 'value' => $money($session->getOpeningFloat())],
            ['label' => $this->t('ticket.cash_sales', $locale), 'value' => $money($session->getCashSales())],
            ['label' => $this->t('ticket.cash_in', $locale), 'value' => $money($session->getCashIn())],
            ['label' => $this->t('ticket.cash_out', $locale), 'value' => $money(-$session->getCashOut())],
            ['label' => $this->t('ticket.expected_cash', $locale), 'value' => $money($session->getExpectedCash() ?? $session->getExpectedCashNow())],
        ];
        if ($closed) {
            $cash[] = ['label' => $this->t('ticket.counted_cash', $locale), 'value' => $money((float) $session->getCountedCash())];
            $cash[] = ['label' => $this->t('ticket.difference', $locale), 'value' => $money((float) $session->getDifference())];
        }
        $receipt->addSection($this->t('ticket.cash_drawer', $locale), $cash);

        if ($session->getMovements()->count() > 0) {
            $rows = [];
            foreach ($session->getMovements() as $movement) {
                $sign = $movement->getType()->isInflow() ? 1 : -1;
                $rows[] = ['label' => $this->translator->trans('pos_movement_type.'.$movement->getType()->value, [], 'enums', $locale).' · '.$movement->getReason(), 'value' => $money($sign * $movement->getAmount())];
            }
            $receipt->addSection($this->t('ticket.movements', $locale), $rows);
        }
        if ($session->getClosingNotes()) {
            $receipt->addSection($this->t('ticket.notes', $locale), [['label' => (string) $session->getClosingNotes(), 'value' => '']]);
        }
        $receipt->addTotal($this->t('ticket.net_sales', $locale), $session->getNetSales(), true);

        return $receipt;
    }

    public function method(PaymentMethod $method, string $locale): string
    {
        return $this->translator->trans('pos_payment_method.'.$method->value, [], 'enums', $locale);
    }

    private function t(string $key, string $locale): string
    {
        return $this->translator->trans($key, [], 'documents', $locale);
    }

    private function money(float $value, string $currency, string $locale): string
    {
        $fr = 'fr' === $locale;

        return number_format($value, Localization::decimals($currency), $fr ? ',' : '.', $fr ? "\u{00A0}" : ',').' '.$currency;
    }

    private function dateTime(?\DateTimeInterface $date, string $locale): ?string
    {
        if (null === $date) {
            return null;
        }

        return $date->format('fr' === $locale ? 'd/m/Y H:i' : 'Y-m-d H:i');
    }
}
