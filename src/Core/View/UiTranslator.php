<?php

declare(strict_types=1);

namespace App\Core\View;

use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Traduction des textes d'écran déclarés par les modules (descripteurs de
 * vues, menus, applications du lanceur).
 *
 * Les seeders écrivent ces textes en français, langue de référence ; la clé de
 * traduction est le texte français lui-même, dans le domaine `ui`
 * (translations/ui.{langue}.json). Un texte sans traduction reste en français
 * plutôt que de disparaître.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class UiTranslator
{
    public const DOMAIN = 'ui';

    /** Clés dont la valeur est un texte affiché. */
    private const TEXT_KEYS = ['label', 'title', 'hint', 'placeholder', 'confirm', 'successMessage', 'subtitle', 'description', 'emptyMessage', 'search'];

    public function __construct(private readonly TranslatorInterface $translator)
    {
    }

    public function text(?string $text, string $locale): ?string
    {
        if (null === $text || '' === $text || str_starts_with($locale, 'fr')) {
            return $text;
        }

        return $this->translator->trans($text, [], self::DOMAIN, $locale);
    }

    /**
     * Traduit, à toute profondeur, les textes d'un descripteur. Les options
     * d'énumération sont déjà traduites par EnumLabelResolver et ne sont pas touchées.
     *
     * @param array<mixed> $node
     *
     * @return array<mixed>
     */
    public function tree(array $node, string $locale): array
    {
        if (str_starts_with($locale, 'fr')) {
            return $node;
        }
        foreach ($node as $key => $value) {
            if ('options' === $key) {
                continue;
            }
            if (is_array($value)) {
                $node[$key] = $this->tree($value, $locale);
            } elseif (is_string($value) && in_array($key, self::TEXT_KEYS, true)) {
                $node[$key] = $this->text($value, $locale);
            }
        }

        return $node;
    }
}
