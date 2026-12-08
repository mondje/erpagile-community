<?php

declare(strict_types=1);

/*
 * Textes des modules, livrés avec eux.
 *
 * Chaque dossier src/Modules/{X}/translations s'ajoute aux chemins du
 * traducteur : un module installé ou mis à jour depuis le Marketplace apporte
 * ses messages (validators, enums, documents, ui…) sans attendre une nouvelle
 * version du socle. Les catalogues d'un même domaine se fusionnent.
 */

use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $container): void {
    $root = dirname(__DIR__, 2);
    $paths = [];
    foreach (glob($root.'/src/Modules/*/translations', GLOB_ONLYDIR) ?: [] as $dir) {
        $module = basename(dirname($dir));
        if (preg_match('/^[A-Z][A-Za-z0-9]*$/', $module)) {
            $paths[] = '%kernel.project_dir%/src/Modules/'.$module.'/translations';
        }
    }
    if ([] !== $paths) {
        $container->extension('framework', ['translator' => ['paths' => $paths]]);
    }
};
