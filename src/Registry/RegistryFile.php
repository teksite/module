<?php

namespace Teksite\Module\Registry;

use Teksite\Module\Exception\InvalidManifestException;
use Teksite\Module\Support\AtomicFileWriter;

/**
 * The module registry (bootstrap/modules.php): the single source of truth for
 * which modules are installed and whether they are enabled.
 */
final readonly class RegistryFile
{
    public function __construct(private string $path) {}

    public function path(): string
    {
        return $this->path;
    }

    /**
     * @return array<string, array<string, mixed>>
     *
     * @throws InvalidManifestException
     */
    public function read(): array
    {
        if (!is_file($this->path)) return [];

        $data = require $this->path;

        if (!is_array($data)) throw InvalidManifestException::registryFile($this->path);

        return array_filter($data, 'is_array');
    }

    /**
     * @param array<string, array<string, mixed>> $modules
     */
    public function write(array $modules): void
    {
        AtomicFileWriter::write($this->path, '<?php return '.humanReadableVarExport($modules, true).';'.PHP_EOL);
    }
}
