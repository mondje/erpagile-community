<?php

declare(strict_types=1);

namespace App\Core\Module\Package;

/**
 * Archive d'un module telle que reçue du Marketplace, pas encore authentifiée.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class ModulePackage
{
    public function __construct(
        public readonly string $code,
        public readonly string $version,
        public readonly string $sha256,
        public readonly string $signature,
        public readonly string $bytes,
    ) {
    }
}
