<?php

namespace Teksite\Module\Enums;

/**
 * How a module is controlled.
 *
 * "Standalone" modules register and control all of their own resources.
 * "StewardManaged" modules rely on the Steward module to load part of their
 * resources (for example routes).
 */
enum ModuleType: string
{
    case Standalone = 'self';
    case StewardManaged = 'steward';

    /**
     * Lenient conversion used for registry entries written by older versions:
     * a missing or unknown value is treated as a standalone module.
     */
    public static function fromRegistryValue(mixed $value): self
    {
        return self::tryFrom(is_string($value) ? $value : '') ?? self::Standalone;
    }
}
