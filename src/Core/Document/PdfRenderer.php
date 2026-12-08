<?php

declare(strict_types=1);

namespace App\Core\Document;

use App\Core\Localization\Localization;
use App\Core\Upload\ImageUpload;
use App\Entity\Company;
use Dompdf\Dompdf;
use Dompdf\Options;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Intl\Currencies;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

/**
 * Rendu PDF des documents commerciaux (Twig → HTML → dompdf).
 *
 * La langue suit `?lang=` (envoyé par le frontend) puis l'en-tête Accept-Language.
 * Les montants sont formatés selon la devise : pas de décimales pour le franc CFA.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class PdfRenderer
{
    private const LOCALES = ['fr', 'en'];

    public function __construct(
        private readonly Environment $twig,
        private readonly TranslatorInterface $translator,
        private readonly RequestStack $requestStack,
        private readonly ImageUpload $images,
        private readonly ?LoggerInterface $logger = null,
    ) {
    }

    public function response(PrintableDocument $document, ?Company $company): Response
    {
        $locale = $this->locale();
        $pdf = $this->render($document, $company, $locale);
        $title = $this->translator->trans('title.'.$document->kind, [], 'documents', $locale);
        $filename = sprintf('%s-%s.pdf', $title, $document->number);

        $request = $this->requestStack->getCurrentRequest();
        $disposition = $request?->query->getBoolean('download') ? HeaderUtils::DISPOSITION_ATTACHMENT : HeaderUtils::DISPOSITION_INLINE;

        return new Response($pdf, Response::HTTP_OK, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => HeaderUtils::makeDisposition($disposition, $filename, $this->ascii($filename)),
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function render(PrintableDocument $document, ?Company $company, string $locale = 'fr'): string
    {
        $fr = 'fr' === $locale;
        $html = $this->twig->render('pdf/document.html.twig', [
            'doc' => $document,
            'meta' => array_map(fn (array $m) => ['label' => $m['label'], 'value' => $this->formatValue($m['value'], $locale)], $document->meta),
            'decimalPoint' => $fr ? ',' : '.',
            'thousandsSep' => $fr ? "\u{00A0}" : ',',
            'company' => $company,
            'locale' => $locale,
            'decimals' => Localization::decimals($document->currency),
            'amountInWords' => $this->amountInWords($document->total, $document->currency, $locale),
        ] + $this->companyVars($company, $locale, true));

        return $this->htmlToPdf($html, $locale);
    }

    /**
     * État financier (bilan, compte de résultat, grand livre, TVA) en PDF.
     * Le grand livre, très large, s'imprime à l'italienne.
     *
     * @param array<string, mixed> $report structure de App\Modules\Accounting\Application\Report\Report::toArray()
     */
    public function reportResponse(array $report, ?Company $company): Response
    {
        $locale = $this->locale();
        $fr = 'fr' === $locale;
        $html = $this->twig->render('pdf/report.html.twig', [
            'report' => $report,
            'company' => $company,
            'locale' => $locale,
            'decimals' => Localization::decimals((string) ($report['currency'] ?? Localization::currency($company))),
            'decimalPoint' => $fr ? ',' : '.',
            'thousandsSep' => $fr ? "\u{00A0}" : ',',
            'printedAt' => $this->formatValue(new \DateTimeImmutable(), $locale),
        ] + $this->companyVars($company, $locale, false));

        $landscape = 'general_ledger' === ($report['key'] ?? null);
        $filename = sprintf('%s.pdf', $report['title'] ?? 'report');

        return new Response($this->htmlToPdf($html, $locale, $landscape), Response::HTTP_OK, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_INLINE, $filename, $this->ascii($filename)),
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * Rendu d'un modèle Twig dédié (bulletin de paie…), avec les mêmes conventions
     * de langue et de nombres que les autres documents.
     *
     * @param array<string, mixed> $vars
     */
    public function templateResponse(string $template, array $vars, string $filename, ?Company $company, bool $landscape = false): Response
    {
        $locale = $this->locale();
        $fr = 'fr' === $locale;
        $html = $this->twig->render($template, $vars + [
            'company' => $company,
            'locale' => $locale,
            'decimals' => Localization::decimals(Localization::currency($company)),
            'decimalPoint' => $fr ? ',' : '.',
            'thousandsSep' => $fr ? "\u{00A0}" : ',',
            'printedAt' => $this->formatValue(new \DateTimeImmutable(), $locale),
        ] + $this->companyVars($company, $locale, false));

        $request = $this->requestStack->getCurrentRequest();
        $disposition = $request?->query->getBoolean('download') ? HeaderUtils::DISPOSITION_ATTACHMENT : HeaderUtils::DISPOSITION_INLINE;

        return new Response($this->htmlToPdf($html, $locale, $landscape), Response::HTTP_OK, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => HeaderUtils::makeDisposition($disposition, $filename, $this->ascii($filename)),
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * Ticket de caisse sur rouleau de 58 ou 80 mm (imprimante thermique ou PDF),
     * à la hauteur de son contenu.
     */
    public function receiptResponse(Receipt $receipt, ?Company $company): Response
    {
        $locale = $this->locale();
        $fr = 'fr' === $locale;
        $html = $this->twig->render('pdf/ticket.html.twig', [
            'receipt' => $receipt,
            'company' => $company,
            'locale' => $locale,
            'decimals' => Localization::decimals($receipt->currency),
            'decimalPoint' => $fr ? ',' : '.',
            'thousandsSep' => $fr ? "\u{00A0}" : ',',
            'printedDate' => $this->formatDateTime($receipt->date, $locale),
        ] + $this->companyVars($company, $locale, false));

        // Rouleau continu : une première mise en page sur une très longue
        // feuille mesure le contenu, la seconde coupe le ticket à sa hauteur.
        $points = static fn (float $mm): float => $mm * 72 / 25.4;
        $width = $points($receipt->width);
        $height = $points(max(80, $receipt->heightMm() * 2));
        $measured = 0.0;
        $this->ticketPdf($html, $width, $height, static function ($frame) use (&$measured): void {
            if ('body' === strtolower((string) $frame->get_node()->nodeName)) {
                $box = $frame->get_padding_box();
                $measured = max($measured, (float) $box['y'] + (float) $box['h']);
            }
        });
        $pdf = $this->ticketPdf($html, $width, $measured > 0 ? $measured + $points(6) : $points($receipt->heightMm()));

        $filename = sprintf('%s-%s.pdf', $receipt->title, $receipt->number);

        return new Response($pdf, Response::HTTP_OK, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_INLINE, $filename, $this->ascii($filename)),
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * Plusieurs tickets à la suite (billets d'une vente) : une page par ticket,
     * à la hauteur du plus long, sur la largeur du rouleau.
     *
     * @param list<Receipt> $receipts
     */
    public function receiptsResponse(array $receipts, ?Company $company, string $filename): Response
    {
        if ([] === $receipts) {
            throw new \InvalidArgumentException('Aucun ticket à imprimer.');
        }
        if (1 === count($receipts)) {
            return $this->receiptResponse($receipts[0], $company);
        }
        $locale = $this->locale();
        $fr = 'fr' === $locale;
        $points = static fn (float $mm): float => $mm * 72 / 25.4;
        $width = $points($receipts[0]->width);
        $common = [
            'company' => $company,
            'locale' => $locale,
            'decimals' => Localization::decimals($receipts[0]->currency),
            'decimalPoint' => $fr ? ',' : '.',
            'thousandsSep' => $fr ? "\u{00A0}" : ',',
        ] + $this->companyVars($company, $locale, false);

        // Hauteur : celle du premier ticket mesurée (les billets se ressemblent), bornée par l'estimation du plus long.
        $first = $this->twig->render('pdf/ticket.html.twig', ['receipt' => $receipts[0], 'printedDate' => $this->formatDateTime($receipts[0]->date, $locale)] + $common);
        $measured = 0.0;
        $this->ticketPdf($first, $width, $points(max(80, $receipts[0]->heightMm() * 2)), static function ($frame) use (&$measured): void {
            if ('body' === strtolower((string) $frame->get_node()->nodeName)) {
                $box = $frame->get_padding_box();
                $measured = max($measured, (float) $box['y'] + (float) $box['h']);
            }
        });
        $tallest = max(array_map(static fn (Receipt $r): int => $r->heightMm(), $receipts));
        $height = max($measured + $points(8), $points($tallest) * 0.85);

        $html = $this->twig->render('pdf/tickets.html.twig', [
            'receipts' => array_map(fn (Receipt $r): array => ['receipt' => $r, 'printedDate' => $this->formatDateTime($r->date, $locale)], $receipts),
        ] + $common);
        $pdf = $this->ticketPdf($html, $width, $height);

        return new Response($pdf, Response::HTTP_OK, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_INLINE, $filename, $this->ascii($filename)),
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** Rendu d'un ticket sur une feuille de $width × $height points. */
    private function ticketPdf(string $html, float $width, float $height, ?callable $onFrame = null): string
    {
        $options = new Options();
        $options->setDefaultFont('DejaVu Sans');
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setChroot(\dirname(__DIR__, 3).'/templates');
        $dompdf = new Dompdf($options);
        if (null !== $onFrame) {
            $dompdf->setCallbacks([['event' => 'end_frame', 'f' => $onFrame]]);
        }
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper([0, 0, $width, $height]);
        $dompdf->render();

        return (string) $dompdf->output();
    }

    /** Date et heure dans la langue du document (« 24 oct. 2026 à 14:05 »). */
    private function formatDateTime(\DateTimeInterface $date, string $locale): string
    {
        if (class_exists(\IntlDateFormatter::class)) {
            $formatted = (new \IntlDateFormatter($locale, \IntlDateFormatter::MEDIUM, \IntlDateFormatter::SHORT))->format($date);
            if (false !== $formatted) {
                return $formatted;
            }
        }

        return $date->format('fr' === $locale ? 'd/m/Y H:i' : 'Y-m-d H:i');
    }

    /**
     * Identifiants légaux de la société avec le sigle de son pays (« RCCM … ·
     * NCC … » en Côte d'Ivoire, « NINEA … » au Sénégal), et nom de son pays.
     *
     * @return array{legal: list<string>, companyCountry: string|null}
     */
    private function companyVars(?Company $company, string $locale, bool $withRegime): array
    {
        if (!$company) {
            return ['legal' => [], 'companyCountry' => null, 'logo' => null];
        }

        $fields = ['tradeRegister' => 'trade_register', 'taxId' => 'tax_id'] + ($withRegime ? ['taxRegime' => 'tax_regime'] : []);
        $legal = [];
        foreach ($fields as $field => $key) {
            $value = $company->{'get'.ucfirst($field)}();
            if (null === $value || '' === $value) {
                continue;
            }
            $label = Localization::legal($company, $field, $locale, 'short')
                ?? $this->translator->trans('legal.'.$key, [], 'documents', $locale);
            $legal[] = $label.' '.$value;
        }

        $country = $company->getCountry()
            ?? (null !== $company->getCountryCode() ? Localization::countryName($company->getCountryCode(), $locale) : null);

        // Logo intégré au document (data URI) : dompdf ne lit aucun fichier hors de templates/.
        // dompdf a besoin de l'extension GD pour dessiner une image : sans elle,
        // le document sort sans logo plutôt que pas du tout.
        $logo = null;
        if (null !== $company->getLogo() && !extension_loaded('gd')) {
            $this->logger?->warning('Extension PHP GD absente : logo de la société omis dans les documents PDF.');
        } elseif ($file = $this->images->path($company->getLogo())) {
            $mime = (string) (@getimagesize($file)['mime'] ?? '');
            if (in_array($mime, ['image/png', 'image/jpeg'], true)) {
                $logo = 'data:'.$mime.';base64,'.base64_encode((string) file_get_contents($file));
            }
        }

        return ['legal' => $legal, 'companyCountry' => $country, 'logo' => $logo];
    }

    /** Date dans la langue du document (« 31 octobre 2026 »). */
    public function formatDate(?\DateTimeInterface $date): string
    {
        return $date ? $this->formatValue($date, $this->locale()) : '';
    }

    private function htmlToPdf(string $html, string $locale, bool $landscape = false): string
    {
        $options = new Options();
        $options->setDefaultFont('DejaVu Sans');
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setChroot(\dirname(__DIR__, 3).'/templates');

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', $landscape ? 'landscape' : 'portrait');
        $dompdf->render();

        // Numéro de page en pied, sur toutes les pages.
        $canvas = $dompdf->getCanvas();
        $label = $this->translator->trans('page', [], 'documents', $locale);
        $canvas->page_text(
            $canvas->get_width() - 110,
            $canvas->get_height() - 28,
            $label.' {PAGE_NUM} / {PAGE_COUNT}',
            $dompdf->getFontMetrics()->getFont('DejaVu Sans'),
            7,
            [0.42, 0.45, 0.5],
        );

        return (string) $dompdf->output();
    }

    /** « un million soixante-deux mille francs CFA » */
    public function amountInWords(float $amount, string $currency, string $locale): ?string
    {
        if (!class_exists(\NumberFormatter::class)) {
            return null;
        }

        $formatter = new \NumberFormatter($locale, \NumberFormatter::SPELLOUT);
        $units = (int) floor(abs($amount) + 0.0000001);
        $cents = (int) round((abs($amount) - $units) * 100);

        $words = $formatter->format($units);
        if (false === $words) {
            return null;
        }

        $key = 'currency.'.$currency;
        $unit = $this->translator->trans($key, ['%count%' => $units], 'documents', $locale);
        if ($unit === $key) {
            // Devise sans forme rédigée dans les traductions : nom ISO localisé.
            try {
                $unit = Currencies::getName($currency, $locale);
            } catch (\Throwable) {
                $unit = $currency;
            }
        }
        $words .= ' '.$unit;

        if ($cents > 0 && Localization::decimals($currency) > 0) {
            $words .= ' '.$this->translator->trans('and', [], 'documents', $locale).' '.$formatter->format($cents)
                .' '.$this->translator->trans('cents', ['%count%' => $cents], 'documents', $locale);
        }

        return mb_strtoupper(mb_substr($words, 0, 1)).mb_substr($words, 1);
    }

    /** Les dates des métadonnées sont formatées dans la langue du document. */
    private function formatValue(mixed $value, string $locale): string
    {
        if ($value instanceof \DateTimeInterface) {
            if (class_exists(\IntlDateFormatter::class)) {
                $formatter = new \IntlDateFormatter($locale, \IntlDateFormatter::LONG, \IntlDateFormatter::NONE);
                $formatted = $formatter->format($value);
                if (false !== $formatted) {
                    return $formatted;
                }
            }

            return $value->format('fr' === $locale ? 'd/m/Y' : 'Y-m-d');
        }

        return (string) $value;
    }

    /** Langue des documents de la requête en cours (`?lang=`, puis Accept-Language). */
    public function documentLocale(): string
    {
        return $this->locale();
    }

    private function locale(): string
    {
        $request = $this->requestStack->getCurrentRequest();

        if (!$request instanceof Request) {
            return 'fr';
        }

        $asked = substr((string) $request->query->get('lang', ''), 0, 2);

        return in_array($asked, self::LOCALES, true) ? $asked : ($request->getPreferredLanguage(self::LOCALES) ?? 'fr');
    }

    private function ascii(string $value): string
    {
        $ascii = function_exists('iconv') ? (string) @iconv('UTF-8', 'ASCII//TRANSLIT', $value) : $value;

        return preg_replace('/[^A-Za-z0-9._-]+/', '-', $ascii) ?: 'document.pdf';
    }
}
