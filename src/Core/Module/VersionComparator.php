<?php

namespace App\Core\Module;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
class VersionComparator
{
    public function isUpgrade(string $installed, string $available): bool
    {
        return version_compare($available, $installed, operator: '>');
    }

    public function isDowngrade(string $installed, string $available): bool
    {
        return version_compare($available, $installed, operator: '<');
    }

    public function isSame(string $installed, string $available): bool
    {
        return version_compare($available, $installed, operator: '==');
    }
}
