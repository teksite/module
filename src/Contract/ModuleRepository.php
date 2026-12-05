<?php



namespace Teksite\Module\Contract;

use Teksite\Module\Registry\ModuleDefinition;

/**
 * Read access to the installed modules. Replace the implementation in the
 * container to change where modules come from.
 */
interface ModuleRepository
{
    /**
     * Every registered module in load order (dependencies first).
     *
     * @return array<string, ModuleDefinition>
     */
    public function all(): array;

    /**
     * @return array<string, ModuleDefinition>
     */
    public function enabled(): array;

    public function find(string $name): ?ModuleDefinition;

    public function has(string $name): bool;

    /**
     * @return bool|null null when the module is not registered
     */
    public function isEnabled(string $name): ?bool;

    public function isStewardInstalled(): bool;
}
