<?php

namespace Teksite\Module\Registry;

use Closure;
use Teksite\Module\Exception\InvalidManifestException;
use Teksite\Module\Support\AtomicFileWriter;

/**
 * The module registry (bootstrap/modules.php): the single source of truth for
 * which modules are installed and whether they are enabled.
 */
final readonly class RegistryFile
{
    public function __construct(private string|Closure $path) {}

    public function path(): string
    {
        return $this->path instanceof Closure ? ($this->path)() : $this->path;
    }

    /**
     * @return array<string, array<string, mixed>>
     *
     * @throws InvalidManifestException
     */
    public function read(): array
    {
        $path = $this->path();

        if (! is_file($path)) {
            return [];
        }

        $data = require $path;

        if (! is_array($data)) {
            throw InvalidManifestException::registryFile($path);
        }

        return array_filter($data, 'is_array');
    }

    /**
     * @param  array<string, array<string, mixed>>  $modules
     */
    public function write(array $modules): void
    {
        AtomicFileWriter::write($this->path(), '<?php return '.humanReadableVarExport($modules, true).';'.PHP_EOL);
    }
}
