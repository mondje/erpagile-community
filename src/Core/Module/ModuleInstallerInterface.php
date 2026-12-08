<?php

namespace App\Core\Module;

use Doctrine\ORM\EntityManagerInterface;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
interface ModuleInstallerInterface
{
    public function install(EntityManagerInterface $em): void;

    public function uninstall(EntityManagerInterface $em): void;

    public function upgrade(EntityManagerInterface $em, string $fromVersion, string $toVersion): void;
}
