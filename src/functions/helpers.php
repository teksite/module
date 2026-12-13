<?php

use Illuminate\Broadcasting\BroadcastManager;
use Illuminate\Support\Facades\Broadcast;
use Livewire\Livewire;

if (!function_exists('normalizeSlashPath')) {
    function normalizeSlashPath(string $path, string $separator = DIRECTORY_SEPARATOR): string
    {
        $normalizedPath = preg_replace('#[\\\\/]+#', DIRECTORY_SEPARATOR, $path);

        return rtrim($normalizedPath, $separator);
    }
}

if (!function_exists('normalizeSlashNamespace')) {
    /**
     *  Normalize any mix of "/" and "\" into a valid PHP namespace separator ("\").
     */
    function normalizeSlashNamespace(string $namespace): string
    {
        $normalizedNamespace = preg_replace('#[\\\\/]+#', '\\', $namespace);

        return rtrim($normalizedNamespace, '\\');
    }
}

if (!function_exists('humanReadableVarExport')) {

    /**
     * Convert array() to [ ].
     *
     * Returns the exported code when $return is true, otherwise prints it.
     */
    function humanReadableVarExport(mixed $expression, bool $return = false): ?string
    {
        $export = var_export($expression, true);
        $patterns = [
            "/array \(/"                       => '[',
            "/^([ ]*)\)(,?)$/m"                => '$1]$2',
            "/=>[ ]?\n[ ]+\[/"                 => '=> [',
            "/([ ]*)(\'[^\']+\') => ([\[\'])/" => '$1$2 => $3',
        ];
        $export = preg_replace(array_keys($patterns), array_values($patterns), $export);

        if ($return) {
            return $export;
        }

        echo $export;

        return null;
    }
}

if (!function_exists('isBroadcastingInstalled')) {
    /**
     * Whether Laravel's broadcasting is actually available to use.
     *
     * Starting with Laravel 11, broadcasting is no longer bundled by
     * default - it's a separate, optional install
     * (`php artisan install:broadcasting`, package `illuminate/broadcasting`).
     * Calling `Broadcast::channel(...)` when it isn't installed would throw
     * a fatal "class not found" error, so anything that loads a module's
     * routes/channels.php must check this first.
     */
    function isBroadcastingInstalled(): bool
    {
        return class_exists(Broadcast::class)
            && class_exists(BroadcastManager::class);
    }
}

if (!function_exists('isLivewireInstalled')) {
    /**
     * Whether Livewire (v4) is installed, so module Livewire components can
     * be safely registered/loaded.
     */
    function isLivewireInstalled(): bool
    {
        return class_exists(Livewire::class);
    }
}
