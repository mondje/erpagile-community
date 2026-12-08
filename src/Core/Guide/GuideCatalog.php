<?php

declare(strict_types=1);

namespace App\Core\Guide;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Guides de prise en main, en Markdown.
 *
 * Chaque module apporte le sien : `src/Modules/{Dossier}/Guide/guide.{langue}.md`.
 * Installé depuis le Marketplace, un module arrive donc avec son guide. Le
 * guide général (« Premiers pas ») est celui du socle, dans `Content/start.*.md`.
 *
 * Le titre d'un guide est son premier titre de niveau 1, son résumé le premier
 * paragraphe qui le suit. Une langue absente retombe sur le français.
 *
 * Les liens d'un guide sont des routes de l'application (`/crm/quotes`) ou
 * d'autres guides (`/accounting/guide`) ; GuideContractTest vérifie qu'ils
 * mènent tous à un écran qui existe.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class GuideCatalog
{
    public const START = 'start';
    public const LOCALES = ['fr', 'en'];
    private const FALLBACK = 'fr';

    /** @var array<string, string>|null dossier des guides, par code de module */
    private ?array $directories = null;

    public function __construct(
        #[Autowire('%kernel.project_dir%')] private readonly string $projectDir,
    ) {
    }

    /** @return list<string> codes des modules qui ont un guide (sans le guide général) */
    public function moduleCodes(): array
    {
        return array_keys($this->directories());
    }

    public function has(string $code): bool
    {
        return self::START === $code || isset($this->directories()[$code]);
    }

    /**
     * @return array{code: string, locale: string, title: string, summary: string, markdown: string}|null
     */
    public function find(string $code, string $locale): ?array
    {
        $directory = self::START === $code ? __DIR__.'/Content' : ($this->directories()[$code] ?? null);
        if (null === $directory) {
            return null;
        }
        $base = self::START === $code ? 'start' : 'guide';
        $language = self::language($locale);

        foreach (array_unique([$language, self::FALLBACK]) as $candidate) {
            $file = sprintf('%s/%s.%s.md', $directory, $base, $candidate);
            if (is_file($file)) {
                $markdown = (string) file_get_contents($file);

                return ['code' => $code, 'locale' => $candidate] + self::outline($markdown) + ['markdown' => $markdown];
            }
        }

        return null;
    }

    /** Chemin du fichier d'un guide dans une langue, qu'il existe ou non (tests). */
    public function path(string $code, string $locale): ?string
    {
        if (self::START === $code) {
            return __DIR__.'/Content/start.'.$locale.'.md';
        }
        $directory = $this->directories()[$code] ?? null;

        return null === $directory ? null : $directory.'/guide.'.$locale.'.md';
    }

    /** @return array{title: string, summary: string} */
    public static function outline(string $markdown): array
    {
        $title = '';
        $summary = '';
        $lines = preg_split('/\R/', $markdown) ?: [];
        foreach ($lines as $line) {
            if ('' === $title && str_starts_with($line, '# ')) {
                $title = trim(substr($line, 2));
                continue;
            }
            if ('' !== $title && '' !== trim($line)) {
                if (str_starts_with($line, '#')) {
                    break;
                }
                $summary = trim($line);
                break;
            }
        }

        return ['title' => $title, 'summary' => $summary];
    }

    private static function language(string $locale): string
    {
        $language = strtolower(substr($locale, 0, 2));

        return in_array($language, self::LOCALES, true) ? $language : self::FALLBACK;
    }

    /** @return array<string, string> */
    private function directories(): array
    {
        if (null !== $this->directories) {
            return $this->directories;
        }

        $found = [];
        foreach (glob($this->projectDir.'/src/Modules/*/module.php') ?: [] as $manifest) {
            $directory = \dirname($manifest).'/Guide';
            if (!is_file($directory.'/guide.'.self::FALLBACK.'.md')) {
                continue;
            }
            $data = include $manifest;
            $code = is_array($data) ? (string) ($data['code'] ?? '') : '';
            if ('' !== $code) {
                $found[$code] = $directory;
            }
        }
        ksort($found);

        return $this->directories = $found;
    }
}
