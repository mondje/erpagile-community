<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Application;

use App\Core\Document\EmailLogo;
use App\Core\Document\PdfRenderer;
use App\Core\Localization\Localization;
use App\Modules\Accounting\Domain\Entity\Invoice;
use App\Modules\Accounting\Domain\Enum\InvoiceStatus;
use App\Modules\Accounting\Infrastructure\Document\InvoiceDocument;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Envoi d'une facture comptabilisée par e-mail, PDF joint et logo en tête :
 * envoi simple ou relance d'une facture client échue (reste dû, échéance).
 * Servi par l'écran (envoyer, relancer), la relance automatique et la
 * facturation récurrente. Refus = clé `accounting.invoice.*` (validators) en
 * \DomainException ; rien n'est écrit en base, l'appelant enregistre.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class InvoiceMailer
{
    public function __construct(
        private readonly PdfRenderer $renderer,
        private readonly MailerInterface $mailer,
        private readonly ValidatorInterface $validator,
        private readonly TranslatorInterface $translator,
        private readonly EmailLogo $logo,
        private readonly LoggerInterface $logger,
        #[Autowire('%env(MAILER_FROM)%')] private readonly string $sender,
    ) {
    }

    /** Adresse de destination par défaut : celle du client (ou du fournisseur). */
    public function defaultRecipient(Invoice $invoice): string
    {
        return (string) ($invoice->isSupplierSide() ? $invoice->getSupplier()?->getEmail() : $invoice->getCustomer()?->getEmail());
    }

    /**
     * Envoie la facture (ou sa relance) et marque l'envoi sur la facture.
     *
     * @throws \DomainException clé du refus
     */
    public function send(Invoice $invoice, ?string $to = null, string $message = '', bool $reminder = false, ?string $locale = null): string
    {
        if (!in_array($invoice->getStatus(), [InvoiceStatus::POSTED, InvoiceStatus::PAID], true)) {
            throw new \DomainException('accounting.invoice.send_draft');
        }
        if ($reminder && (InvoiceStatus::POSTED !== $invoice->getStatus() || $invoice->isSupplierSide() || $invoice->getAmountDue() <= 0)) {
            throw new \DomainException('accounting.invoice.remind_not_due');
        }
        $to = trim((string) $to) ?: $this->defaultRecipient($invoice);
        if ('' === $to || count($this->validator->validate($to, new Assert\Email())) > 0) {
            throw new \DomainException('accounting.invoice.send_no_email');
        }

        $company = $invoice->getCompany();
        $locale ??= null !== $company ? Localization::language($company) : 'fr';
        $t = $this->translator;
        $document = InvoiceDocument::from($invoice);
        $title = $t->trans('title.'.$document->kind, [], 'documents', $locale);
        $pdf = $this->renderer->render($document, $company, $locale);
        $money = fn (float $amount) => number_format($amount, Localization::decimals($invoice->getCurrency()), 'fr' === $locale ? ',' : '.', 'fr' === $locale ? "\u{00A0}" : ',').' '.$invoice->getCurrency();
        $subject = $t->trans('invoice.subject', ['%title%' => $title, '%number%' => (string) $invoice->getNumber(), '%company%' => (string) $company?->getName()], 'emails', $locale);

        $email = (new TemplatedEmail())
            ->from(new Address(Address::create($this->sender)->getAddress(), (string) $company?->getName()))
            ->to($to)
            ->subject($reminder ? $t->trans('invoice.reminder.subject', ['%subject%' => $subject], 'emails', $locale) : $subject)
            ->htmlTemplate('email/invoice.html.twig')
            ->context([
                'locale' => $locale,
                'title' => $title,
                'invoice' => $invoice,
                'company' => $company,
                'reminder' => $reminder,
                'message' => trim($message),
                'total' => $money($invoice->getTotal()),
                'balance' => $money($invoice->getAmountDue()),
                'due' => $invoice->getDueDate()?->format('fr' === $locale ? 'd/m/Y' : 'Y-m-d'),
            ])
            ->attach($pdf, sprintf('%s-%s.pdf', $title, $invoice->getNumber()), 'application/pdf');
        $email->context($email->getContext() + ['logo' => $this->logo->embed($email, $company)]);
        if ($company?->getEmail()) {
            $email->replyTo($company->getEmail());
        }

        try {
            $this->mailer->send($email);
        } catch (TransportExceptionInterface $e) {
            $this->logger->error('Envoi de facture impossible', ['invoice' => (string) $invoice->getId(), 'exception' => $e]);
            throw new \DomainException('accounting.invoice.send_failed');
        }
        $reminder ? $invoice->markReminded($to) : $invoice->markSent($to);

        return $to;
    }
}
