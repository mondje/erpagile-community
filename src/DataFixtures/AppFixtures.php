<?php

namespace App\DataFixtures;

use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\Persistence\ObjectManager;

/**
 * Main application fixtures that loads other fixture classes.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
class AppFixtures extends Fixture implements DependentFixtureInterface
{
    public function load(ObjectManager $manager): void
    {
        // This class depends on other fixture classes but doesn't load anything itself
        // The actual loading happens in getDependencies()
    }

    public function getDependencies(): array
    {
        return [
            AccessControlFixtures::class,
            // Add other fixture classes here as they are created
        ];
    }
}
