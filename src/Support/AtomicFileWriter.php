<?php

namespace Teksite\Module\Support;

use RuntimeException;

/**
 * Writes a file so readers never observe a half-written PHP file: the content
 * goes to a temporary file in the same directory which is then renamed over
 * the target.
 */
final class AtomicFileWriter
{
    private function __construct() {}

    /**
     * @throws RuntimeException
     */
    public static function write(string $path, string $contents): void
    {
        $directory = dirname($path);

        if (! is_dir($directory) && ! mkdir($directory, 0755, true) && ! is_dir($directory)) {
            throw new RuntimeException("Unable to create directory: {$directory}");
        }

        $temporary = tempnam($directory, 'tmp_');

        if ($temporary === false) {
            throw new RuntimeException("Unable to create a temporary file in: {$directory}");
        }

        try {
            if (file_put_contents($temporary, $contents, LOCK_EX) === false) {
                throw new RuntimeException("Unable to write file: {$path}");
            }

            // tempnam() creates 0600 files; keep the permissions of the live file so the web server user can still read it after a CLI write.
            chmod($temporary, is_file($path) ? (fileperms($path) & 0777) : 0644);

            if (! rename($temporary, $path)) {
                throw new RuntimeException("Unable to replace file: {$path}");
            }
        } catch (\Throwable $exception) {
            if (is_file($temporary)) {
                @unlink($temporary);
            }

            throw $exception;
        }
        self::invalidateOpcache($path);
    }

    public static function delete(string $path): void
    {
        if (is_file($path)) {
            @unlink($path);
        }

        self::invalidateOpcache($path);
    }

    private static function invalidateOpcache(string $path): void
    {
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($path, true);
        }
    }
}
