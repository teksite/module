<?php



namespace Teksite\Module\Exception;

use RuntimeException;

final class InvalidManifestException extends RuntimeException
{
    public static function registryFile(string $path): self
    {
        return new self("The module registry file [{$path}] must return an array.");
    }

    public static function registryEntry(string $module, string $reason): self
    {
        return new self("Invalid registry entry for module [{$module}]: {$reason}");
    }

    public static function info(string $module, string $reason): self
    {
        return new self("Invalid manifest (info.json / composer.json) of module [{$module}]: {$reason}");
    }
}
