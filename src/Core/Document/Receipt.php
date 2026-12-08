<?php

declare(strict_types=1);

namespace App\Core\Document;

/**
 * Ticket de caisse à imprimer sur rouleau (58 ou 80 mm) : en-tête de la
 * caisse, lignes, totaux, règlements, monnaie rendue, pied. Les libellés sont
 * déjà traduits par l'appelant ; le gabarit `pdf/ticket.html.twig` le met en page.
 *
 * Utilisé par la caisse (ticket d'encaissement, rapport Z) et par les modules
 * qui vendent au comptoir (addition du restaurant, billets).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class Receipt
{
    /** @var list<array{label: string, value: string}> */
    public array $meta = [];

    /** @var list<array{label: string, quantity: float|null, unitPrice: float|null, total: float, note: string|null}> */
    public array $lines = [];

    /** @var list<array{label: string, amount: float, strong: bool}> */
    public array $totals = [];

    /** @var list<array{label: string, amount: float}> */
    public array $payments = [];

    /** @var list<array{title: string, rows: list<array{label: string, value: string}>}> */
    public array $sections = [];

    public ?float $change = null;

    /** Mention en gros caractères sous le titre (« DUPLICATA », « ADDITION »…). */
    public ?string $stamp = null;

    /** Ligne principale d'un billet, en gros caractères (« Piscine — Adulte »). */
    public ?string $headline = null;

    /** QR code à lire au contrôle d'accès (data URI d'image) et texte imprimé dessous. */
    public ?string $qr = null;

    public ?string $qrCaption = null;

    /** Libellé du numéro (« Vente n° » sur un billet), « Ticket n° » sinon. */
    public ?string $numberLabel = null;

    public function __construct(
        public readonly string $title,
        public readonly string $number,
        public readonly \DateTimeInterface $date,
        public readonly string $currency,
        public readonly int $width = 80,
        public readonly ?string $header = null,
        public readonly ?string $footer = null,
    ) {
    }

    public function addMeta(string $label, ?string $value): self
    {
        if (null !== $value && '' !== $value) {
            $this->meta[] = ['label' => $label, 'value' => $value];
        }

        return $this;
    }

    public function addLine(string $label, float $total, ?float $quantity = null, ?float $unitPrice = null, ?string $note = null): self
    {
        $this->lines[] = ['label' => $label, 'quantity' => $quantity, 'unitPrice' => $unitPrice, 'total' => round($total, 2), 'note' => $note];

        return $this;
    }

    public function addTotal(string $label, float $amount, bool $strong = false): self
    {
        $this->totals[] = ['label' => $label, 'amount' => round($amount, 2), 'strong' => $strong];

        return $this;
    }

    public function addPayment(string $label, float $amount): self
    {
        $this->payments[] = ['label' => $label, 'amount' => round($amount, 2)];

        return $this;
    }

    /** @param list<array{label: string, value: string}> $rows */
    public function addSection(string $title, array $rows): self
    {
        $this->sections[] = ['title' => $title, 'rows' => $rows];

        return $this;
    }

    /** Hauteur du rouleau à prévoir, en millimètres. */
    public function heightMm(): int
    {
        $height = 62 + 4 * count($this->meta) + 4.6 * count($this->totals) + 4.6 * count($this->payments) + ($this->change ? 6 : 0);
        foreach ($this->lines as $line) {
            $height += 4.4 + ($line['note'] ? 3.6 : 0) + (mb_strlen($line['label']) > ($this->width >= 80 ? 26 : 16) ? 3.8 : 0);
        }
        foreach ($this->sections as $section) {
            $height += 8 + 4.2 * count($section['rows']);
        }
        foreach ([$this->header, $this->footer] as $text) {
            $height += null === $text ? 0 : 4 * (substr_count($text, "\n") + 1);
        }

        return (int) ceil($height + ($this->stamp ? 8 : 0) + ($this->headline ? 8 : 0) + ($this->qr ? 46 : 0));
    }
}
