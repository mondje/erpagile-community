<?php

declare(strict_types=1);

namespace App\Core\Maintenance;

use App\Core\Module\ModuleManager;
use App\Entity\Module;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\PhpExecutableFinder;

/**
 * Opérations d'entretien proposées en boutons (Administration › Maintenance),
 * à la place des lignes de commande : chaque action est une liste fermée de
 * commandes, jamais une commande saisie par l'utilisateur.
 *
 * Deux façons d'installer l'ERP :
 * - `source` : dossier du dépôt git (développement, serveur tenu à la main) ;
 *   la mise à jour tire le code (`git pull --rebase`) et les dépendances ;
 * - `image` : images Docker publiées ; la mise à jour est faite par le
 *   conteneur de mise à jour (`Updater`), qui remplace les images.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
class MaintenanceCatalog
{
    /** Actions, dans l'ordre de l'écran. */
    public const ACTIONS = [
        'update_server', 'update_source', 'migrate', 'sync_modules', 'module_migrate', 'reseed_ui',
        'cache_clear', 'backup', 'license_sync', 'demo_load',
    ];

    /** Longueur maximale du nom saisi pour la société de démonstration. */
    public const COMPANY_NAME_MAX = 100;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ModuleManager $modules,
        private readonly Updater $updater,
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
        #[Autowire('%kernel.environment%')]
        private readonly string $environment,
    ) {
    }

    /** `image` (images Docker publiées) ou `source` (dépôt git). */
    public function mode(): string
    {
        return '1' === (string) ($_SERVER['ERPAGILE_IMAGE'] ?? $_ENV['ERPAGILE_IMAGE'] ?? '') ? 'image' : 'source';
    }

    public function hasGit(): bool
    {
        return is_dir($this->projectDir.'/.git') && null !== (new ExecutableFinder())->find('git');
    }

    public function hasComposer(): bool
    {
        return null !== (new ExecutableFinder())->find('composer');
    }

    /**
     * Le serveur peut-il réécrire le code ? Dans un conteneur de développement,
     * le dossier appartient au compte de l'ordinateur et PHP (www-data) ne peut
     * ni tirer le code ni installer les dépendances : la mise à jour se fait
     * alors sur l'ordinateur (bin/erp update), et c'est voulu.
     */
    public function codeWritable(): bool
    {
        foreach (['', '/.git', '/.git/objects', '/vendor'] as $path) {
            $file = $this->projectDir.$path;
            if (file_exists($file) && !is_writable($file)) {
                return false;
            }
        }
        $fetchHead = $this->projectDir.'/.git/FETCH_HEAD';

        return !file_exists($fetchHead) || is_writable($fetchHead);
    }

    /** Clé du motif qui empêche la mise à jour depuis le dépôt, ou null. */
    private function sourceRefusal(): ?string
    {
        return match (true) {
            'image' === $this->mode() => 'maintenance.reason.image_install',
            !$this->hasGit() => 'maintenance.reason.no_git',
            !$this->hasComposer() => 'maintenance.reason.no_composer',
            !$this->codeWritable() => 'maintenance.reason.code_readonly',
            default => null,
        };
    }

    /**
     * Actions disponibles sur cette installation, avec leurs réglages.
     *
     * @return list<array{code: string, available: bool, reason: ?string, danger: bool, params: list<array<string, mixed>>}>
     */
    public function actions(): array
    {
        $installed = $this->installedModules();
        $moduleParam = static fn (bool $all) => ['name' => 'module', 'type' => 'select', 'required' => !$all, 'all' => $all, 'options' => $installed];
        $out = [];
        foreach (self::ACTIONS as $code) {
            [$available, $reason] = match ($code) {
                'update_server' => ['image' === $this->mode() && $this->updater->enabled(), 'image' !== $this->mode() ? 'maintenance.reason.source_install' : ($this->updater->enabled() ? null : 'maintenance.reason.no_updater')],
                'update_source' => [null === ($refusal = $this->sourceRefusal()), $refusal],
                default => [true, null],
            };
            $params = match ($code) {
                'module_migrate' => [$moduleParam(true)],
                'reseed_ui' => [$moduleParam(true), ['name' => 'force', 'type' => 'boolean']],
                'demo_load' => [
                    ['name' => 'country', 'type' => 'select', 'required' => true, 'options' => $this->demoCountries(), 'default' => 'ci'],
                    ['name' => 'users', 'type' => 'boolean'],
                    ['name' => 'company_name', 'type' => 'text', 'maxLength' => self::COMPANY_NAME_MAX],
                ],
                default => [],
            };
            $out[] = ['code' => $code, 'available' => $available, 'reason' => $reason, 'danger' => in_array($code, ['update_server', 'update_source', 'demo_load'], true), 'params' => $params];
        }

        return $out;
    }

    /**
     * Étapes d'une action : [libellé (clé de traduction), commande (argv)].
     *
     * @param array<string, mixed> $params
     *
     * Une étape peut porter `hint` : clé du conseil affiché si elle échoue
     *
     * @return list<array{label: string, args: array<string, string>, argv: list<string>, hint?: string}>|string étapes, ou clé d'erreur
     */
    public function plan(string $code, array $params): array|string
    {
        $action = null;
        foreach ($this->actions() as $candidate) {
            if ($candidate['code'] === $code) {
                $action = $candidate;
            }
        }
        if (null === $action || 'update_server' === $code) {
            return 'maintenance.unknown_action';
        }
        if (!$action['available']) {
            return (string) $action['reason'];
        }

        $installed = array_column($this->installedModules(), 'value');
        $module = isset($params['module']) && '' !== (string) $params['module'] ? (string) $params['module'] : null;
        if (null !== $module && !in_array($module, $installed, true)) {
            return 'maintenance.unknown_module';
        }

        $migrate = [$this->step('maintenance.step.upgrade', ['erpagile:upgrade'])];

        return match ($code) {
            'sync_modules' => [$this->step('maintenance.step.sync_modules', ['erpagile:modules:sync'])],
            'migrate' => $migrate,
            'module_migrate' => [$this->step(null === $module ? 'maintenance.step.migrate_modules' : 'maintenance.step.migrate_module', array_values(array_filter(['erpagile:module:migrate', $module])), ['%module%' => (string) $module])],
            'reseed_ui' => array_map(fn (string $m) => $this->step('maintenance.step.reseed_module', array_values(array_filter(['erpagile:module:reseed-ui', $m, !empty($params['force']) ? '--force' : null])), ['%module%' => $m]), null === $module ? $installed : [$module]),
            'cache_clear' => [$this->step('maintenance.step.cache_clear', ['cache:clear'])],
            'backup' => [$this->step('maintenance.step.backup', ['erpagile:backup', '--keep=30'])],
            'license_sync' => [$this->step('maintenance.step.license_sync', ['erpagile:license:sync'])],
            'demo_load' => $this->demoPlan($params),
            'update_source' => [
                $this->step('maintenance.step.backup', ['erpagile:backup', '--keep=30']),
                ['label' => 'maintenance.step.git_pull', 'args' => [], 'argv' => ['git', 'pull', '--rebase', '--autostash'], 'hint' => 'maintenance.hint.git_pull'],
                ['label' => 'maintenance.step.composer', 'args' => [], 'argv' => array_values(array_filter(['composer', 'install', '--no-interaction', '--optimize-autoloader', 'prod' === $this->environment ? '--no-dev' : null])), 'hint' => 'maintenance.hint.composer'],
                ...$migrate,
                $this->step('maintenance.step.cache_clear', ['cache:clear']),
            ],
            default => 'maintenance.unknown_action',
        };
    }

    /** @return list<array{value: string, label: string}> */
    public function installedModules(): array
    {
        $out = [];
        foreach ($this->em->getRepository(Module::class)->findBy(['installed' => true], ['code' => 'ASC']) as $module) {
            if ($this->modules->isPresent($module->getCode())) {
                $out[] = ['value' => $module->getCode(), 'label' => $module->getName()];
            }
        }

        return $out;
    }

    /** @return list<array{value: string, label: string}> */
    private function demoCountries(): array
    {
        $out = [];
        foreach (glob($this->projectDir.'/localization/*/demo.php') ?: [] as $file) {
            $code = basename(dirname($file));
            $out[] = ['value' => $code, 'label' => strtoupper($code)];
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $params
     *
     * @return list<array{label: string, args: array<string, string>, argv: list<string>}>|string
     */
    private function demoPlan(array $params): array|string
    {
        $country = (string) ($params['country'] ?? 'ci');
        if (!in_array($country, array_column($this->demoCountries(), 'value'), true)) {
            return 'maintenance.unknown_country';
        }

        // Nom facultatif : vide = nom du scénario, ou le premier nom libre s'il est pris.
        $name = trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string) ($params['company_name'] ?? '')));
        if (mb_strlen($name) > self::COMPANY_NAME_MAX) {
            return 'maintenance.company_name_too_long';
        }

        return [$this->step('maintenance.step.demo_load', array_values(array_filter([
            'erpagile:demo:load', '--country='.$country, !empty($params['users']) ? '--users' : null, '' !== $name ? '--name='.$name : null,
        ])))];
    }

    /**
     * @param list<string>          $command
     * @param array<string, string> $args
     *
     * @return array{label: string, args: array<string, string>, argv: list<string>}
     */
    private function step(string $label, array $command, array $args = []): array
    {
        $php = (new PhpExecutableFinder())->find(false) ?: 'php';

        return ['label' => $label, 'args' => $args, 'argv' => [$php, $this->projectDir.'/bin/console', ...$command, '--no-interaction']];
    }
}
