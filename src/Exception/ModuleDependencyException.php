<?php

namespace Teksite\Module\Exception;

use RuntimeException;

final class ModuleDependencyException extends RuntimeException
{
    public static function notInstalled(string $module, string $dependency): self
    {
        return new self("Module [{$module}] requires [{$dependency}], which is not installed.");
    }

    public static function disabled(string $module, string $dependency): self
    {
        return new self("Module [{$module}] requires [{$dependency}], which is disabled.");
    }

    /**
     * @param  list<string>  $cycle
     */
    public static function circular(array $cycle): self
    {
        return new self('Circular module dependency detected: '.implode(' -> ', $cycle).'.');
    }

    /**
     * @param  list<string>  $dependants
     */
    public static function requiredBy(string $module, array $dependants): self
    {
        return new self("Module [{$module}] cannot be disabled or removed: it is required by [".implode(', ', $dependants).'].');
    }
}
