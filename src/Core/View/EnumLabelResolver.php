<?php

declare(strict_types=1);

namespace App\Core\View;

use App\Core\Localization\Localization;
use App\Entity\Company;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Traduit les valeurs d'énumération citées par un descripteur de vue.
 *
 * Le moteur frontend n'affiche que ce que le serveur décrit. Faute de libellé,
 * il rendait la valeur brute lisible tant bien que mal — « Prospecting » au lieu
 * de « Prospection », « Sales_order » au lieu de « Bon de commande » —, un
 * traitement qui ne peut ni traduire ni respecter le vocabulaire métier.
 *
 * Un descripteur nomme désormais l'énumération concernée par la clé `enum` ;
 * ce service la développe en une carte valeur → libellé, dans la langue de la
 * requête. Les valeurs viennent de l'énumération PHP, jamais du descripteur :
 * ajouter un cas suffit à le voir apparaître, et un descripteur ne peut pas
 * citer une valeur qui n'existe plus.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
class EnumLabelResolver
{
    private const DOMAIN = 'enums';

    /**
     * Énumérations citables par les descripteurs, par nom court.
     *
     * Une liste explicite plutôt qu'une résolution par nom de classe : un
     * descripteur est de la donnée, et développer un nom de classe venu de la
     * base reviendrait à instancier ce que la base indique.
     *
     * @var array<string, class-string<\BackedEnum>>
     */
    private const ENUMS = [
        'campaign_status' => \App\Shared\Enum\CampaignStatus::class,
        'customer_type' => \App\Shared\Enum\CustomerType::class,
        'gender_type' => \App\Shared\Enum\GenderType::class,
        'interaction_type' => \App\Shared\Enum\InteractionType::class,
        'lead_status' => \App\Shared\Enum\LeadStatus::class,
        'opportunity_stage' => \App\Shared\Enum\OpportunityStage::class,
        'opportunity_status' => \App\Shared\Enum\OpportunityStatus::class,
        'quote_status' => \App\Shared\Enum\QuoteStatus::class,
        'sales_order_status' => \App\Shared\Enum\SalesOrderStatus::class,
        'user_type' => \App\Shared\Enum\UserType::class,
    ];

    /** @var array<string, class-string<\BackedEnum>>|null */
    private ?array $registry = null;

    public function __construct(
        private readonly TranslatorInterface $translator,
        #[\Symfony\Component\DependencyInjection\Attribute\Autowire('%app.modules_path%')]
        private readonly string $modulesPath = '',
    ) {
    }

    public function knows(string $name): bool
    {
        return isset($this->registry()[$name]);
    }

    /**
     * Énumérations du noyau, complétées par celles que déclarent les manifestes
     * des modules (clé `enums`). Un module ajouté depuis le Marketplace publie
     * ainsi ses propres listes de valeurs sans modifier le noyau. La liste reste
     * fermée : seules des classes d'énumération existantes sont retenues.
     *
     * @return array<string, class-string<\BackedEnum>>
     */
    private function registry(): array
    {
        if (null !== $this->registry) {
            return $this->registry;
        }

        $registry = self::ENUMS;

        foreach (glob(rtrim($this->modulesPath, '/').'/*/module.php') ?: [] as $manifestPath) {
            $manifest = include $manifestPath;

            foreach ((is_array($manifest) ? ($manifest['enums'] ?? []) : []) as $name => $class) {
                if (is_string($name) && is_string($class) && enum_exists($class) && is_subclass_of($class, \BackedEnum::class)) {
                    $registry[$name] = $class;
                }
            }
        }

        return $this->registry = $registry;
    }

    /**
     * Carte valeur → libellé traduit, dans l'ordre des cas de l'énumération.
     *
     * Cet ordre porte du sens : celui d'un pipeline se lit de la prospection à
     * la conclusion, et c'est lui qui ordonne les colonnes d'un kanban comme les
     * étapes d'une fiche.
     *
     * @return array<string, string>
     */
    public function labels(string $name, ?string $locale = null): array
    {
        $class = $this->registry()[$name] ?? null;

        if (null === $class) {
            return [];
        }

        $labels = [];

        foreach ($class::cases() as $case) {
            $value = (string) $case->value;
            $key = sprintf('%s.%s', $name, $value);

            $translated = $this->translator->trans($key, [], self::DOMAIN, $locale);

            // Une clé sans traduction revient telle quelle : on rend alors la
            // valeur brute lisible, plutôt que d'afficher « lead_status.new ».
            $labels[$value] = $key === $translated ? self::humanize($value) : $translated;
        }

        return $labels;
    }

    /**
     * Parcourt un descripteur et développe chaque clé `enum` rencontrée.
     *
     * Le développement a lieu à la lecture, pas au peuplement : les libellés
     * suivent la langue de la requête, et corriger une traduction ne demande pas
     * de rejouer les seeders.
     *
     * @param array<mixed> $node
     *
     * @return array<mixed>
     */
    public function expand(array $node, ?string $locale = null, ?Company $company = null): array
    {
        $node = $this->localize($node, $locale ?? $this->translator->getLocale(), $company);

        foreach ($node as $key => $value) {
            if (is_array($value)) {
                $node[$key] = $this->expand($value, $locale, $company);
                continue;
            }

            if ('enum' !== $key || !is_string($value) || !$this->knows($value)) {
                continue;
            }

            $labels = $this->labels($value, $locale);

            // `enumOnly` restreint les choix à un sous-ensemble (ex. les types
            // de facture côté client) sans dupliquer les libellés.
            if (isset($node['enumOnly']) && is_array($node['enumOnly'])) {
                $labels = array_intersect_key($labels, array_flip($node['enumOnly']));
            }

            // `options` est la forme que le moteur connaît déjà pour les listes
            // de choix ; une colonne à pastille la lit pour son libellé, un champ
            // de formulaire pour ses options.
            $node['options'] = $labels;
        }

        return $node;
    }

    /**
     * Listes et libellés qui dépendent du pays de la société (packs pays) :
     *
     * - `enum: currency` : devises proposées, celle de la société en tête et
     *   par défaut ;
     * - `enum: country` : pays disposant d'un pack, nommés dans la langue de
     *   la requête ;
     * - `legal: taxId|tradeRegister|taxRegime` : le libellé et l'exemple de
     *   l'identifiant légal du pays (« NCC » en Côte d'Ivoire, « NINEA » au
     *   Sénégal…) remplacent ceux, génériques, du descripteur.
     *
     * @param array<mixed> $node
     *
     * @return array<mixed>
     */
    private function localize(array $node, string $locale, ?Company $company): array
    {
        $enum = $node['enum'] ?? null;

        if ('currency' === $enum) {
            $node['options'] = Localization::currencies($locale, $company);
            // `foreign: true` : devises étrangères seulement (taux de change).
            if ($company && !empty($node['foreign'])) {
                unset($node['options'][Localization::currency($company)]);
            } elseif ($company && !array_key_exists('default', $node)) {
                $node['default'] = Localization::currency($company);
            }
        } elseif ('country' === $enum) {
            $node['options'] = [];
            foreach (Localization::catalog($locale) as $country) {
                $node['options'][$country['code']] = $country['name'];
            }
        }

        if (is_string($field = $node['legal'] ?? null)) {
            if ($company) {
                if (null !== ($label = Localization::legal($company, $field, $locale))) {
                    $node['label'] = $label;
                }
                if (null !== ($placeholder = Localization::legal($company, $field, $locale, 'placeholder'))) {
                    $node['placeholder'] = $placeholder;
                }
            }

            // `legalBy` : le pays vient de l'enregistrement saisi (fiche
            // société) ; le moteur choisit le libellé quand le pays change.
            if (is_string($by = $node['legalBy'] ?? null)) {
                $variants = ['field' => $by, 'label' => [], 'placeholder' => []];
                foreach (Localization::countries() as $country) {
                    $pack = Localization::country($country)['legal'][$field] ?? null;
                    if (is_array($pack)) {
                        $variants['label'][$country] = Localization::text($pack['label'] ?? null, $locale);
                        $variants['placeholder'][$country] = Localization::text($pack['placeholder'] ?? null, $locale);
                    }
                }
                $node['variants'] = $variants;
            }
        }

        return $node;
    }

    private static function humanize(string $value): string
    {
        return ucfirst(str_replace(['_', '-'], ' ', $value));
    }
}
