<?php

namespace Teksite\Module\Registry;

use Exception;
use JsonException;
use Teksite\Module\Exception\InvalidManifestException;

/**
 * Reads and validates the per-module manifest (info.json).
 */
final class ModuleInfoReader
{
    /**
     * @return array<string, mixed> empty when the module has no info.json
     *
     * @throws InvalidManifestException|Exception
     */
    public function info(string $module): array
    {
        $path = modulePath($module, 'info.json', true);

        if (! is_file($path)) {
            return [];
        }

        try {
            $data = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw InvalidManifestException::info($module, 'info.json is not valid JSON ('.$exception->getMessage().')');
        }

        return is_array($data) ? $data : [];
    }

    /**
     * Names of the modules that must be enabled before this one.
     *
     * @return list<string>
     *
     * @throws InvalidManifestException|Exception
     */
    public function requires(string $module): array
    {
        $requires = $this->info($module)['requires'] ?? [];

        if (! is_array($requires)) {
            throw InvalidManifestException::info($module, '"requires" must be an array of module names');
        }

        foreach ($requires as $dependency) {
            if (! is_string($dependency) || preg_match('/^[A-Za-z]+$/', $dependency) !== 1) {
                throw InvalidManifestException::info($module, '"requires" may only contain module names made of letters');
            }
        }

        return array_values(array_unique($requires));
    }
}
