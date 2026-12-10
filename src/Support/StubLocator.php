<?php

namespace Teksite\Module\Support;

/**
 * Finds a stub, letting the application override any single stub by placing a
 * file with the same relative path in its own stub directory
 * (php artisan vendor:publish --tag=modules-stubs).
 */
final class StubLocator
{
    private function __construct() {}

    /**
     * @param  string  $stub  path relative to the package directory, e.g. "stubs/controller/controller.stub"
     * @param  string  $packageDirectory  directory the stub path is relative to
     * @param  string  $overrideDirectory  application directory searched first (mirrors the package "stubs" directory)
     * @return string|null absolute path, null when no such stub exists
     */
    public static function locate(string $stub, string $packageDirectory, string $overrideDirectory): ?string
    {
        $relative = ltrim(str_replace('\\', '/', $stub), '/');

        if ($relative === '' || str_contains($relative, '..') || str_contains($relative, "\0")) {
            return null;
        }

        $candidates = [
            rtrim($overrideDirectory, '/\\').'/'.preg_replace('#^stubs/#', '', $relative),
            rtrim($packageDirectory, '/\\').'/'.$relative,
        ];

        foreach ($candidates as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        return null;
    }
}
