<?php

declare(strict_types=1);

namespace App\Core\Module;

use App\Entity\ModuleMigration;
use Doctrine\DBAL\Schema\Comparator;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Finder\Finder;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
readonly class MigrationRunnerFixed
{
    public function __construct(
        private EntityManagerInterface $em,
    ) {
    }

    /**
     * @throws \RuntimeException
     * @throws \Throwable
     */
    public function run(string $moduleCode, string $modulePath): void
    {
        $moduleCode = strtoupper($moduleCode);
        $migrationPath = $modulePath.'/Migrations';

        if (!is_dir($migrationPath)) {
            return;
        }

        $finder = new Finder();
        $finder->files()
            ->in($migrationPath)
            ->name('Version*.php')
            ->sortByName();

        foreach ($finder as $file) {
            $version = $file->getFilename();

            if ($this->isExecuted($moduleCode, $version)) {
                continue;
            }

            require_once $file->getRealPath();

            $class = pathinfo($version, PATHINFO_FILENAME);
            $fqcn = sprintf('App\\Modules\\%s\\Migrations\\%s', $moduleCode, $class);

            if (!class_exists($fqcn)) {
                continue;
            }

            $connection = $this->em->getConnection();
            // Set search_path to public to ensure we are looking in the right schema
            $connection->executeStatement('SET search_path TO public');
            $schemaManager = $connection->getSchemaManager();
            $schema = $schemaManager->createSchema();
            $migration = new $fqcn($connection, new NullLogger());

            if (method_exists($migration, 'up')) {
                $migration->up($schema);
                // Execute the planned SQL
                $sqls = $migration->getSql();
                if (!empty($sqls)) {
                    // Traditional SQL-based migration
                    foreach ($sqls as $query) {
                        $this->em->getConnection()->executeStatement((string) $query);
                    }
                } else {
                    // Schema-based migration - compare schema before and after
                    $fromSchema = $schemaManager->createSchema();
                    $toSchema = clone $schema;
                    $comparator = new Comparator();
                    $schemaDiff = $comparator->compare($fromSchema, $toSchema);
                    $platform = $connection->getDatabasePlatform();
                    $queries = $schemaDiff->toSql($platform);
                    foreach ($queries as $query) {
                        $this->em->getConnection()->executeStatement($query);
                    }
                }
            }

            $this->markExecuted($moduleCode, $version);
        }

        $this->em->flush();
    }

    /**
     * @throws \RuntimeException
     */
    public function rollback(string $moduleCode, string $modulePath, string $targetVersion): void
    {
        $moduleCode = strtoupper($moduleCode);
        $migrationPath = $modulePath.'/Migrations';

        if (!is_dir($migrationPath)) {
            return;
        }

        $finder = new Finder();
        $finder->files()
            ->in(dirs: $migrationPath)
            ->name(patterns: 'Version*.php')
            ->sortByName()
            ->reverseSorting();

        foreach ($finder as $file) {
            $version = $file->getFilename();

            if ($version <= $targetVersion) {
                break;
            }

            require_once $file->getRealPath();

            $class = pathinfo(path: $version, flags: PATHINFO_FILENAME);
            $fqcn = sprintf('App\\Modules\\%s\\Migrations\\%s', $moduleCode, $class);

            if (!class_exists($fqcn)) {
                continue;
            }

            $connection = $this->em->getConnection();
            // Set search_path to public to ensure we are looking in the right schema
            $connection->executeStatement('SET search_path TO public');
            $schemaManager = $connection->getSchemaManager();
            $schema = $schemaManager->createSchema();
            $migration = new $fqcn($connection, new NullLogger());

            if (method_exists($migration, 'down')) {
                $migration->down($schema);
                // Execute the planned SQL
                $sqls = $migration->getSql();
                if (!empty($sqls)) {
                    // Traditional SQL-based migration
                    foreach ($sqls as $query) {
                        $this->em->getConnection()->executeStatement($query->getSql());
                    }
                } else {
                    // Schema-based migration - for rollback, we'd need to compare schemas
                    // For simplicity, we'll skip Schema-based rollbacks for now
                    // In practice, you'd want to implement proper schema diff for down()
                }
            }

            $this->removeExecuted($moduleCode, $version);
        }

        $this->em->flush();
    }

    private function isExecuted(string $moduleCode, string $version): bool
    {
        return (bool) $this->em
            ->getRepository(ModuleMigration::class)
            ->findOneBy(['moduleCode' => $moduleCode, 'version' => $version]);
    }

    private function markExecuted(string $moduleCode, string $version): void
    {
        $this->em->persist(new ModuleMigration($moduleCode, $version));
    }

    private function removeExecuted(string $moduleCode, string $version): void
    {
        $entity = $this->em
            ->getRepository(ModuleMigration::class)
            ->findOneBy(['moduleCode' => $moduleCode, 'version' => $version]);

        if ($entity) {
            $this->em->remove($entity);
        }
    }
}
