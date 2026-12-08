<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Catalogue des permissions, déduit du code plutôt que tenu à la main : ce
 * que les contrôleurs vérifient (denyAccessUnlessGranted), ce que le moteur
 * de ressources vérifie (view_, create_, edit_, delete_, export_ + ressource)
 * et ce que les écrans déclarent (permission des menus, vues et actions).
 *
 * Une permission s'écrit « verbe_ressource » ; le verbe la range dans un
 * niveau d'accès (User::hasPermission). L'écran des droits fins s'en sert pour
 * proposer, module par module, ce que l'on peut accorder en plus du niveau.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class PermissionCatalog
{
    /** Verbes des niveaux (User::hasPermission), du plus faible au plus fort. */
    public const VERBS = [
        'READ' => ['view', 'list', 'read', 'get', 'export'],
        'WRITE' => ['create', 'add', 'edit', 'update', 'write'],
        'ADMIN' => ['delete', 'manage', 'configure', 'admin', 'approve', 'validate', 'post', 'confirm'],
    ];

    private const RESOURCE_VERBS = ['view', 'export', 'create', 'edit', 'delete'];

    /** @var array<string, list<string>>|null */
    private ?array $catalog = null;

    public function __construct(
        #[Autowire('%kernel.project_dir%')] private readonly string $projectDir,
    ) {
    }

    /** @return array<string, list<string>> noms de permission par code de module */
    public function all(): array
    {
        if (null !== $this->catalog) {
            return $this->catalog;
        }

        $found = [];
        $add = static function (string $module, string $name) use (&$found): void {
            if (preg_match('/^[a-z]+_[a-z0-9_]+$/', $name) && null !== self::level($name)) {
                $found[$module][$name] = true;
            }
        };

        $files = array_merge(
            glob($this->projectDir.'/src/Controller/*.php') ?: [],
            $this->moduleFiles(),
        );
        foreach ($files as $file) {
            $source = (string) file_get_contents($file);
            preg_match_all("/denyAccessUnlessGranted\\('([a-z0-9_]+)',\\s*'([a-z_]+)'/", $source, $checks, PREG_SET_ORDER);
            foreach ($checks as [, $name, $module]) {
                $add($module, $name);
            }
            // Moteur de ressources : verbes standard sur la ressource déclarée.
            if (preg_match("/function permissionResource\\(\\): string\\s*\\{\\s*return '([a-z0-9_]+)';/", $source, $resource)
                && preg_match("/function moduleCode\\(\\): string\\s*\\{\\s*return '([a-z_]+)';/", $source, $module)) {
                foreach (self::RESOURCE_VERBS as $verb) {
                    $add($module[1], $verb.'_'.$resource[1]);
                }
            }
        }

        // Écrans déclarés par les modules (menus, vues, actions).
        foreach (glob($this->projectDir.'/src/Modules/*/module.php') ?: [] as $manifest) {
            $data = include $manifest;
            $code = is_array($data) ? (string) ($data['code'] ?? '') : '';
            if ('' === $code) {
                continue;
            }
            foreach (glob(\dirname($manifest).'/Seed/*.php') ?: [] as $seeder) {
                $source = (string) file_get_contents($seeder);
                preg_match_all("/'(?:permission|requiredPermission)' => '([a-z0-9_]+)'/", $source, $names);
                foreach ($names[1] as $name) {
                    $add($code, $name);
                }
                preg_match_all("/'perm' => '([a-z0-9_]+)'/", $source, $resources);
                foreach ($resources[1] as $resource) {
                    foreach (self::RESOURCE_VERBS as $verb) {
                        $add($code, $verb.'_'.$resource);
                    }
                }
            }
        }

        $catalog = [];
        foreach ($found as $module => $names) {
            $names = array_keys($names);
            sort($names);
            $catalog[$module] = $names;
        }
        ksort($catalog);

        return $this->catalog = $catalog;
    }

    /** @return list<string> */
    public function forModule(string $module): array
    {
        return $this->all()[$module] ?? [];
    }

    /** Niveau qui couvre la permission par son verbe, ou null si le verbe est inconnu. */
    public static function level(string $permission): ?string
    {
        foreach (self::VERBS as $level => $verbs) {
            foreach ($verbs as $verb) {
                if (str_starts_with($permission, $verb.'_')) {
                    return $level;
                }
            }
        }

        return null;
    }

    /** @return array{verb: string, resource: string} */
    public static function split(string $permission): array
    {
        $position = strpos($permission, '_');

        return false === $position
            ? ['verb' => $permission, 'resource' => '']
            : ['verb' => substr($permission, 0, $position), 'resource' => substr($permission, $position + 1)];
    }

    /** @return list<string> */
    private function moduleFiles(): array
    {
        $files = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->projectDir.'/src/Modules', \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file->isFile() && 'php' === $file->getExtension() && !str_contains($file->getPathname(), '/Migrations/')) {
                $files[] = $file->getPathname();
            }
        }

        return $files;
    }
}
