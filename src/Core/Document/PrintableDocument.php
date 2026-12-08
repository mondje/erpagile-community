<?php

declare(strict_types=1);

namespace App\Core\Document;

/**
 * Document commercial prêt à imprimer, indépendant du module qui le produit.
 *
 * Chaque module traduit son entité (facture, devis, bon de commande…) en cette
 * structure ; PdfRenderer n'a ainsi qu'un seul modèle à maintenir, et tous les
 * documents de l'ERP partagent la même présentation.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class PrintableDocument
{
    /** @var list<array{description: string, quantity: float, unitPrice: float, discount: float, taxRate: ?float, total: float}> */
    public array $lines = [];

    /** @var list<array{label: string, value: string|\DateTimeInterface}> Dates et références sous le titre (label = clé de traduction). */
    public array $meta = [];

    /** @var array{title: string, name: ?string, lines: list<string>} Destinataire (client ou fournisseur). */
    public array $partner = ['title' => '', 'name' => null, 'lines' => []];

    public float $subtotal = 0.0;
    public float $taxAmount = 0.0;
    public float $total = 0.0;
    public ?float $paid = null;
    /** Taux unique du document (devis, commandes clients) ; null si la TVA est portée par ligne. */
    public ?float $globalTaxRate = null;
    public ?string $subject = null;
    public ?string $notes = null;
    /** Mention en filigrane : brouillon, annulé, payé… (clé de traduction, sans préfixe). */
    public ?string $stamp = null;
    /** Phrase du montant en lettres : « Arrêtée la présente facture à la somme de ». */
    public string $amountSentence = 'invoice';
    /**
     * Document hors TVA (loyers, relevés) : colonnes « Montant » et « Total »,
     * sans lignes de taxe ni mention HT/TTC.
     */
    public bool $taxFree = false;

    /**
     * Lettre (convocation, procès-verbal) : ni tableau de lignes ni totaux ;
     * le texte des notes fait le corps du document.
     */
    public bool $letter = false;

    /**
     * Montants hors base de TVA ajoutés au total (taxe de séjour…), libellé
     * déjà dans la langue du document.
     *
     * @var list<array{label: string, amount: float}>
     */
    public array $extraTotals = [];

    /**
     * Certification électronique (pays qui l'exigent) : plateforme, numéro
     * attribué, date, QR code (data URI) du code de vérification.
     *
     * @var array{provider: string, reference: string, date: ?\DateTimeInterface, qr: ?string}|null
     */
    public ?array $certification = null;

    public function __construct(
        /** Clé du titre dans le domaine documents : invoice, refund, quote… */
        public readonly string $kind,
        public readonly string $number,
        public readonly string $currency,
    ) {
    }

    public function addMeta(string $label, string|\DateTimeInterface|null $value): self
    {
        if (null !== $value && '' !== $value) {
            $this->meta[] = ['label' => $label, 'value' => $value];
        }

        return $this;
    }

    /** @param list<?string> $lines */
    public function setPartner(string $title, ?string $name, array $lines): self
    {
        $this->partner = [
            'title' => $title,
            'name' => $name,
            'lines' => array_values(array_filter(array_map(static fn ($l) => null === $l ? '' : trim($l), $lines), static fn ($l) => '' !== $l)),
        ];

        return $this;
    }

    public function addLine(string $description, float $quantity, float $unitPrice, float $total, float $discount = 0.0, ?float $taxRate = null): self
    {
        $this->lines[] = compact('description', 'quantity', 'unitPrice', 'discount', 'taxRate', 'total');

        return $this;
    }

    public function addExtraTotal(string $label, float $amount): self
    {
        if (abs($amount) > 0.0001) {
            $this->extraTotals[] = ['label' => $label, 'amount' => $amount];
        }

        return $this;
    }

    public function setTotals(float $subtotal, float $taxAmount, float $total, ?float $paid = null): self
    {
        $this->subtotal = $subtotal;
        $this->taxAmount = $taxAmount;
        $this->total = $total;
        $this->paid = $paid;

        return $this;
    }

    public function hasDiscount(): bool
    {
        foreach ($this->lines as $line) {
            if ($line['discount'] > 0) {
                return true;
            }
        }

        return false;
    }

    public function hasLineTax(): bool
    {
        foreach ($this->lines as $line) {
            if (null !== $line['taxRate']) {
                return true;
            }
        }

        return false;
    }
}
