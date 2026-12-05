<?php

namespace Teksite\Module\Events;

/**
 * Dispatched by the module registry after the change has been persisted.
 */
final readonly class ModuleDisabled
{
    public function __construct(public string $module) {}
}
