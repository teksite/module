<?php

namespace Teksite\Module\Console\Make\traits;

use Exception;
use RuntimeException;
use Teksite\Module\Contract\TestGenerator;
use Teksite\Module\Exception\FileNotFoundException;

trait ModuleGeneratorTrait
{
    protected string $base_namespace;

    /**
     * Cache of decoded composer.json content per module, to avoid re-reading
     * and re-decoding the same file multiple times during a single command.
     *
     * @var array<string, array>
     */
    private array $composerCache = [];

    /**
     * Get the application namespace.
     *
     * @throws FileNotFoundException
     */
    public function getModuleDirNamespace(string $module, string $path): string
    {
        $composer = $this->getComposer($module);

        $autoloadPsr4 = $this instanceof TestGenerator
            ? data_get($composer, 'autoload-dev.psr-4', [])
            : data_get($composer, 'autoload.psr-4', []);

        return $this->setBaseNameSpace($autoloadPsr4, $path, $module);
    }

    /**
     * Resolve the PSR-4 namespace that owns $path.
     *
     * Composer allows several directories per prefix and several prefixes that
     * overlap, so every candidate is compared on whole path segments (a base
     * directory "app" must not match "application/...") and the most specific
     * directory wins.
     *
     * The result is written into generated PHP source, so it is validated: a
     * composer.json that came from somewhere else must not be able to inject code.
     *
     * @throws RuntimeException when no prefix matches or the namespace is not a valid PHP namespace
     */
    private function setBaseNameSpace(mixed $autoloadPsr4, string $path, string $module): string
    {
        if (! is_array($autoloadPsr4)) {
            $autoloadPsr4 = [];
        }

        $normalizedInputPath = trim(str_replace('\\', '/', $path), '/');

        $bestPrefix = null;
        $bestBaseDir = null;

        foreach ($autoloadPsr4 as $namespacePrefix => $baseDirs) {
            foreach ((array) $baseDirs as $baseDir) {
                if (! is_string($baseDir)) {
                    continue;
                }

                $normalizedBaseDir = trim(str_replace('\\', '/', $baseDir), '/');

                $matches = $normalizedBaseDir === ''
                    || $normalizedInputPath === $normalizedBaseDir
                    || str_starts_with($normalizedInputPath, $normalizedBaseDir.'/');

                if ($matches && ($bestBaseDir === null || strlen($normalizedBaseDir) > strlen($bestBaseDir))) {
                    $bestPrefix = (string) $namespacePrefix;
                    $bestBaseDir = $normalizedBaseDir;
                }
            }
        }

        if ($bestPrefix === null || $bestBaseDir === null) {
            throw new RuntimeException("Unable to detect the namespace of module [{$module}]: no PSR-4 entry of its composer.json matches [{$path}].");
        }

        $remainingPath = trim(substr($normalizedInputPath, strlen($bestBaseDir)), '/');

        $finalNamespace = rtrim($bestPrefix, '\\').'\\';

        if ($remainingPath !== '') {
            $finalNamespace .= str_replace('/', '\\', $remainingPath);
        }

        $this->assertValidNamespace($finalNamespace, $module);

        $this->base_namespace = $finalNamespace;

        return $finalNamespace;
    }

    /**
     * A namespace is a list of PHP identifiers joined by "\". Anything else
     * (quotes, semicolons, new lines, an empty prefix) would produce broken or
     * malicious source in the generated file.
     *
     * @throws RuntimeException
     */
    private function assertValidNamespace(string $namespace, string $module): void
    {
        $namespace = trim($namespace, '\\');

        if ($namespace === '' || preg_match('/^[A-Za-z_][A-Za-z0-9_]*(?:\\\\[A-Za-z_][A-Za-z0-9_]*)*$/', $namespace) !== 1) {
            throw new RuntimeException("The PSR-4 namespace found in the composer.json of module [{$module}] is not a valid PHP namespace.");
        }
    }

    /**
     * @throws FileNotFoundException|Exception
     */
    private function getComposer(string $module): array
    {
        if (array_key_exists($module, $this->composerCache)) {
            return $this->composerCache[$module];
        }

        $composerPath = modulePath($module, null, true).DIRECTORY_SEPARATOR.'composer.json';

        if (! file_exists($composerPath)) {
            throw new FileNotFoundException("The composer.json of module [{$module}] was not found.");
        }

        try {
            $decoded = json_decode((string) file_get_contents($composerPath), true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new RuntimeException("The composer.json of module {$module} is not valid JSON: ".$exception->getMessage(), 0, $exception);
        }

        return $this->composerCache[$module] = is_array($decoded) ? $decoded : [];
    }
}
