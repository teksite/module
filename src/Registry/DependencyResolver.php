<?php

namespace Teksite\Module\Registry;

use Teksite\Module\Exception\ModuleDependencyException;

/**
 * Deterministic load order: every module comes after the modules it requires,
 * and otherwise keeps its position in the registry.
 */
final class DependencyResolver
{
    /**
     * @param  array<string, list<string>>  $requires  module => required modules; the key order is the tie-break order.
     *                                                 Dependencies that are not keys are ignored here, the caller validates them.
     * @return list<string> module names, dependencies first
     *
     * @throws ModuleDependencyException on a circular dependency
     */
    public function sort(array $requires): array
    {
        $sorted = [];
        /** @var array<string, int> $state 1 = being visited, 2 = done */
        $state = [];

        $visit = static function (string $module, array $path) use (&$visit, &$sorted, &$state, $requires): void {
            if (($state[$module] ?? 0) === 2) {
                return;
            }

            if (($state[$module] ?? 0) === 1) {
                $start = array_search($module, $path, true);
                $cycle = array_slice($path, is_int($start) ? $start : 0);
                $cycle[] = $module;

                throw ModuleDependencyException::circular($cycle);
            }

            $state[$module] = 1;

            foreach ($requires[$module] ?? [] as $dependency) {
                if (array_key_exists($dependency, $requires)) {
                    $visit($dependency, [...$path, $module]);
                }
            }

            $state[$module] = 2;
            $sorted[] = $module;
        };

        foreach (array_keys($requires) as $module) {
            $visit((string) $module, []);
        }

        return $sorted;
    }
}
