<?php

declare(strict_types=1);

/*
 * Correspondances Doctrine des modules, découvertes sur le disque.
 *
 * Chaque dossier src/Modules/{X}/Domain/Entity devient une correspondance
 * « attribute » : un module installé depuis le Marketplace (archive déposée
 * dans src/Modules) a ses entités reconnues dès la reconstruction du cache,
 * que l'installation déclenche (CacheReset), sans modifier doctrine.yaml.
 */

use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $container): void {
    $root = dirname(__DIR__, 2);
    $mappings = [];
    foreach (glob($root.'/src/Modules/*/Domain/Entity', GLOB_ONLYDIR) ?: [] as $dir) {
        $module = basename(dirname($dir, 2));
        if (!preg_match('/^[A-Z][A-Za-z0-9]*$/', $module)) {
            continue;
        }
        $mappings[$module] = [
            'type' => 'attribute',
            'is_bundle' => false,
            'dir' => '%kernel.project_dir%/src/Modules/'.$module.'/Domain/Entity',
            'prefix' => 'App\\Modules\\'.$module.'\\Domain\\Entity',
            'alias' => $module,
        ];
    }

    $container->extension('doctrine', ['orm' => ['mappings' => $mappings]]);
};
