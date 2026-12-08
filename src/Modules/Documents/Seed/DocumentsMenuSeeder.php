<?php

declare(strict_types=1);

namespace App\Modules\Documents\Seed;

use App\Core\View\DescriptorSeeder;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Menu des documents : l'écran de la GED.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
class DocumentsMenuSeeder
{
    public const TREE = [
        ['code' => 'library', 'label' => 'Documents', 'icon' => 'folder', 'route' => '/documents', 'requiredPermission' => 'view_documents'],
    ];

    public function run(EntityManagerInterface $em): void
    {
        DescriptorSeeder::menus($em, 'documents', self::TREE);
    }
}
