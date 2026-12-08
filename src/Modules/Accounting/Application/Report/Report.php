<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Application\Report;

/**
 * État financier sérialisable : sections de lignes typées, contrôles et chiffres
 * clés. Le frontend (vue « report ») et le modèle PDF lisent la même structure.
 *
 * Types de ligne : heading (intertitre), line, subtotal, total.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class Report
{
    /** @var list<array{title: string, columns: list<array{key: string, label: string, type: string}>, rows: list<array{kind: string, level: int, cells: array<string, mixed>}>}> */
    private array $sections = [];

    /** @var list<array{label: string, ok: bool, detail?: string}> */
    private array $checks = [];

    /** @var list<array{label: string, value: float, tone?: string}> */
    private array $summary = [];

    public function __construct(
        public readonly string $key,
        public readonly string $title,
        public readonly string $subtitle,
        public readonly string $currency,
        /** Disposition des sections à l'écran : stack (empilées) ou columns (côte à côte). */
        public readonly string $layout = 'stack',
    ) {
    }

    /** @param list<array{key: string, label: string, type: string}> $columns */
    public function section(string $title, array $columns): int
    {
        $this->sections[] = ['title' => $title, 'columns' => $columns, 'rows' => []];

        return \count($this->sections) - 1;
    }

    /** @param array<string, mixed> $cells */
    public function row(int $section, string $kind, array $cells, int $level = 0): self
    {
        $this->sections[$section]['rows'][] = ['kind' => $kind, 'level' => $level, 'cells' => $cells];

        return $this;
    }

    public function check(string $label, bool $ok, ?string $detail = null): self
    {
        $this->checks[] = array_filter(['label' => $label, 'ok' => $ok, 'detail' => $detail], static fn ($v) => null !== $v);

        return $this;
    }

    public function figure(string $label, float $value, ?string $tone = null): self
    {
        $this->summary[] = array_filter(['label' => $label, 'value' => round($value, 2), 'tone' => $tone], static fn ($v) => null !== $v);

        return $this;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'title' => $this->title,
            'subtitle' => $this->subtitle,
            'currency' => $this->currency,
            'layout' => $this->layout,
            'summary' => $this->summary,
            'sections' => $this->sections,
            'checks' => $this->checks,
        ];
    }
}
