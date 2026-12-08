<?php

namespace App\Core\Module;

use App\Entity\Module;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
class ModuleDependencyResolver
{
    /**
     * @param Module[] $modules
     *
     * @return Module[]
     */
    public function resolve(array $modules): array
    {
        $sorted = [];
        $visited = [];
        $temp = [];

        foreach ($modules as $module) {
            $this->visit($module, $modules, $sorted, $visited, $temp);
        }

        return $sorted;
    }

    private function visit(
        Module $module,
        array $modules,
        array &$sorted,
        array &$visited,
        array &$temp,
    ): void {
        $code = $module->getCode();

        if (isset($visited[$code])) {
            return;
        }

        if (isset($temp[$code])) {
            throw new \RuntimeException("Circular dependency detected at module \"$code\"");
        }

        $temp[$code] = true;

        foreach ($module->getDependencies() as $depCode) {
            $dep = $this->findModule(code: $depCode, modules: $modules);

            if (!$dep) {
                throw new \RuntimeException("Dependency \"$depCode\" not found for \"$code\"");
            }

            $this->visit($dep, $modules, $sorted, $visited, $temp);
        }

        $visited[$code] = true;
        $sorted[] = $module;

        unset($temp[$code]);
    }

    private function findModule(string $code, array $modules): ?Module
    {
        foreach ($modules as $module) {
            if ($module->getCode() === $code) {
                return $module;
            }
        }

        return null;
    }
}
