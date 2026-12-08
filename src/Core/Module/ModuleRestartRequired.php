<?php

declare(strict_types=1);

namespace App\Core\Module;

/**
 * Modules arrivés du Marketplace pendant cette requête : leurs entités, routes
 * et services ne sont connus qu'après la reconstruction du cache. Leurs
 * archives sont en place ; l'installation se termine à l'appel suivant
 * (l'interface le refait d'elle-même, la commande se relance).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class ModuleRestartRequired extends \RuntimeException
{
    /** @param list<string> $codes modules à installer au prochain appel */
    public function __construct(public readonly array $codes)
    {
        parent::__construct('marketplace.install.restart');
    }
}
