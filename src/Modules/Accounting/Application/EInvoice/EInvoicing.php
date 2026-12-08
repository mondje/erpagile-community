<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Application\EInvoice;

use App\Core\Localization\Localization;
use App\Entity\Company;
use App\Modules\Accounting\Domain\Entity\EInvoiceSettings;
use App\Modules\Accounting\Domain\Entity\Invoice;
use App\Modules\Accounting\Domain\Entity\InvoiceLine;
use App\Modules\Accounting\Domain\Entity\Payment;
use App\Modules\Accounting\Domain\Enum\InvoiceStatus;
use App\Modules\Accounting\Domain\Enum\InvoiceType;
use App\Security\TwoFactor\SecretBox;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Certification électronique des factures clients, quand le pack du pays de
 * la société la déclare (`localization/{pays}/einvoice.php`).
 *
 * Facture : modèle B2B si le client a un identifiant fiscal (sinon le modèle
 * par défaut), B2F en devise étrangère ; une ligne par ligne de facture, code
 * de taxe lu dans le pack selon le taux ; mode de paiement du dernier
 * règlement si la facture est soldée, sinon « différé ». Avoir : certifié
 * contre la facture d'origine (sa référence = le numéro de la facture),
 * lignes rapprochées par leur désignation. La référence, le code de
 * vérification (QR code du PDF) et le solde de stickers sont gardés.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
class EInvoicing
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly FneClient $client,
        private readonly SecretBox $box,
        private readonly TranslatorInterface $translator,
        private readonly LoggerInterface $logger,
    ) {
    }

    /** Réglages de la société (créés au besoin) ; null si son pays n'a pas de certification. */
    public function settings(?Company $company): ?EInvoiceSettings
    {
        $pack = Localization::einvoice($company);
        if (null === $pack || null === $company) {
            return null;
        }
        $settings = $this->em->getRepository(EInvoiceSettings::class)->findOneBy(['company' => $company]);
        if (!$settings instanceof EInvoiceSettings) {
            $settings = (new EInvoiceSettings())->setProvider((string) $pack['provider'])->setApiUrl($pack['testUrl'] ?? null);
            $settings->setCompany($company);
            $this->em->persist($settings);
        }

        return $settings;
    }

    /** Certification active pour cette société, et automatique à la comptabilisation ? */
    public function autoCertifies(?Company $company): bool
    {
        $settings = $this->settings($company);

        return null !== $settings && $settings->isEnabled() && $settings->isAutoCertify();
    }

    /**
     * Certifie, ou note l'échec sur la facture (sans exception).
     *
     * @return string|null message du refus, traduit
     */
    public function tryCertify(Invoice $invoice, ?string $locale = null): ?string
    {
        try {
            $this->certify($invoice);

            return null;
        } catch (EInvoiceException $e) {
            $message = $this->translator->trans($e->key, $e->params, 'validators', $locale);
            if (!in_array($e->key, ['accounting.einvoice.not_available', 'accounting.einvoice.already', 'accounting.einvoice.not_posted'], true)) {
                $invoice->markCertificationFailed($message);
                $this->em->flush();
            }
            $this->logger->warning('Facture non certifiée', ['invoice' => (string) $invoice->getId(), 'reason' => $e->key, 'params' => $e->params]);

            return $message;
        }
    }

    /** @throws EInvoiceException */
    public function certify(Invoice $invoice): void
    {
        $company = $invoice->getCompany();
        $pack = Localization::einvoice($company);
        $settings = $this->settings($company);
        if (null === $pack || null === $settings || $invoice->isSupplierSide()) {
            throw new EInvoiceException('accounting.einvoice.not_available');
        }
        if ($invoice->isCertified()) {
            throw new EInvoiceException('accounting.einvoice.already');
        }
        if (!in_array($invoice->getStatus(), [InvoiceStatus::POSTED, InvoiceStatus::PAID], true)) {
            throw new EInvoiceException('accounting.einvoice.not_posted');
        }
        $key = null === $settings->getApiKeySealed() ? null : $this->box->open($settings->getApiKeySealed());
        if (!$settings->isEnabled() || null === $settings->getApiUrl() || null === $key || null === $settings->getPointOfSale() || null === $settings->getEstablishment()) {
            throw new EInvoiceException('accounting.einvoice.not_configured');
        }

        if (InvoiceType::CUSTOMER_REFUND === $invoice->getType()) {
            $this->certifyRefund($invoice, $settings, $key);
        } else {
            $payload = $this->payload($invoice, $settings, $pack);
            $response = $this->client->sign($settings->getApiUrl(), $key, $payload);
            $items = [];
            $lines = $this->lines($invoice);
            foreach (array_values((array) ($response['invoice']['items'] ?? [])) as $i => $item) {
                if (isset($lines[$i], $item['id'])) {
                    $items[(string) $lines[$i]->getId()] = (string) $item['id'];
                }
            }
            $invoice->markCertified((string) ($response['reference'] ?? $response['invoice']['reference'] ?? ''), $this->text($response['token'] ?? $response['invoice']['token'] ?? null), $this->text($response['invoice']['id'] ?? null), $items);
            $settings->recordBalance(isset($response['balance_sticker']) ? (int) $response['balance_sticker'] : null, $this->text($response['warning'] ?? null));
        }
        if ('' === (string) $invoice->getCertificationReference()) {
            throw new EInvoiceException('accounting.einvoice.refused', ['%detail%' => 'reference', '%status%' => 200]);
        }
        $this->em->flush();
    }

    /**
     * @param array<string, mixed> $pack
     *
     * @return array<string, mixed>
     */
    public function payload(Invoice $invoice, EInvoiceSettings $settings, array $pack): array
    {
        $customer = $invoice->getCustomer();
        $company = $invoice->getCompany();
        $foreign = null !== $company && strtoupper($invoice->getCurrency()) !== strtoupper(Localization::currency($company));
        $template = $foreign ? 'B2F' : (null !== $customer?->getTaxId() ? 'B2B' : $settings->getDefaultTemplate());
        $phone = trim((string) $customer?->getPhone());
        $email = trim((string) $customer?->getEmail());
        if ('' === $phone) {
            throw new EInvoiceException('accounting.einvoice.client_phone');
        }
        if ('' === $email) {
            throw new EInvoiceException('accounting.einvoice.client_email');
        }
        if ($foreign && !in_array(strtoupper($invoice->getCurrency()), (array) ($pack['currencies'] ?? []), true)) {
            throw new EInvoiceException('accounting.einvoice.currency', ['%currency%' => $invoice->getCurrency()]);
        }

        $items = [];
        foreach ($this->lines($invoice) as $line) {
            $items[] = array_filter([
                'taxes' => [$this->taxCode($line, $settings, $pack)],
                'reference' => $line->getProduct()?->getSku(),
                'description' => $line->getDescription(),
                'quantity' => $line->getQuantity(),
                'amount' => $line->getUnitPrice(),
                'discount' => $line->getDiscount() > 0 ? $line->getDiscount() : null,
            ], static fn ($v) => null !== $v && '' !== $v);
        }

        return array_filter([
            'invoiceType' => 'sale',
            'paymentMethod' => $this->paymentMethod($invoice, $pack),
            'template' => $template,
            'isRne' => false,
            'clientNcc' => 'B2B' === $template ? $customer?->getTaxId() : null,
            'clientCompanyName' => (string) $customer?->getName(),
            'clientPhone' => $phone,
            'clientEmail' => $email,
            'pointOfSale' => $settings->getPointOfSale(),
            'establishment' => $settings->getEstablishment(),
            'commercialMessage' => $settings->getCommercialMessage(),
            'footer' => $settings->getFooter(),
            'foreignCurrency' => $foreign ? strtoupper($invoice->getCurrency()) : null,
            'foreignCurrencyRate' => $foreign ? ($invoice->getExchangeRate() ?? 0) : null,
            'items' => $items,
        ], static fn ($v) => null !== $v);
    }

    private function certifyRefund(Invoice $refund, EInvoiceSettings $settings, string $key): void
    {
        $original = null === $refund->getReference() ? null : $this->em->getRepository(Invoice::class)->findOneBy([
            'company' => $refund->getCompany(), 'type' => InvoiceType::CUSTOMER_INVOICE, 'number' => $refund->getReference(),
        ]);
        if (!$original instanceof Invoice || !$original->isCertified() || null === $original->getCertificationExternalId()) {
            throw new EInvoiceException('accounting.einvoice.refund_origin');
        }
        $byDescription = [];
        foreach ($original->getLines() as $line) {
            $external = $original->getCertificationItems()[(string) $line->getId()] ?? null;
            if (null !== $external) {
                $byDescription[mb_strtolower(trim($line->getDescription()))] = $external;
            }
        }
        $items = [];
        foreach ($this->lines($refund) as $line) {
            $external = $byDescription[mb_strtolower(trim($line->getDescription()))] ?? null;
            if (null === $external) {
                throw new EInvoiceException('accounting.einvoice.refund_line', ['%line%' => $line->getDescription()]);
            }
            $items[] = ['id' => $external, 'quantity' => abs($line->getQuantity())];
        }
        $response = $this->client->refund((string) $settings->getApiUrl(), $key, $original->getCertificationExternalId(), $items);
        $refund->markCertified((string) ($response['reference'] ?? ''), $this->text($response['token'] ?? null), null, []);
        $settings->recordBalance(isset($response['balance_sticker']) ? (int) $response['balance_sticker'] : null, $this->text($response['warning'] ?? null));
    }

    /** @param array<string, mixed> $pack */
    private function taxCode(InvoiceLine $line, EInvoiceSettings $settings, array $pack): string
    {
        $rate = $line->getTaxRate();
        if (abs($rate) < 0.001) {
            return $settings->getExemptCode() ?? (string) ($pack['taxCodes']['0'] ?? 'TVAC');
        }
        foreach ((array) ($pack['taxCodes'] ?? []) as $known => $code) {
            if (abs((float) $known - $rate) < 0.001) {
                return (string) $code;
            }
        }
        throw new EInvoiceException('accounting.einvoice.tax_rate', ['%rate%' => rtrim(rtrim(number_format($rate, 2, '.', ''), '0'), '.')]);
    }

    /** @param array<string, mixed> $pack */
    private function paymentMethod(Invoice $invoice, array $pack): string
    {
        if ($invoice->getAmountDue() > 0.005) {
            return 'deferred';
        }
        $last = $this->em->getRepository(Payment::class)->findOneBy(['invoice' => $invoice], ['paymentDate' => 'DESC']);

        return (string) ($pack['paymentMethods'][$last?->getMethod()->value ?? ''] ?? 'transfer');
    }

    /** @return list<InvoiceLine> lignes dans l'ordre de la facture */
    private function lines(Invoice $invoice): array
    {
        $lines = $invoice->getLines()->toArray();
        usort($lines, static fn (InvoiceLine $a, InvoiceLine $b) => $a->getPosition() <=> $b->getPosition());

        return array_values($lines);
    }

    private function text(mixed $value): ?string
    {
        return is_scalar($value) && '' !== (string) $value ? (string) $value : null;
    }
}
