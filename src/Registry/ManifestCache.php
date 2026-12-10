<?php

namespace Teksite\Module\Registry;

use Closure;
use Teksite\Module\Support\AtomicFileWriter;

/**
 * The compiled manifest (bootstrap/cache/modules.php) produced by
 * "module:cache". When it exists the package reads a single, already
 * validated and dependency-sorted file instead of inspecting every module.
 *
 * It is invalidated precisely: every write through the registry deletes it,
 * and a manual edit of bootstrap/modules.php needs "module:clear".
 */
final class ManifestCache
{
    public const VERSION = 1;

    public function __construct(private readonly string|Closure $path) {}

    public function path(): string
    {
        return $this->path instanceof Closure ? ($this->path)() : $this->path;
    }

    public function exists(): bool
    {
        return is_file($this->path());
    }

    /**
     * @return array<string, mixed>|null null when there is no usable cache
     */
    public function load(): ?array
    {
        $path = $this->path();

        if (! is_file($path)) {
            return null;
        }

        $data = require $path;

        if (! is_array($data) || ($data['version'] ?? null) !== self::VERSION || ! is_array($data['modules'] ?? null)) {
            return null;
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $manifest
     */
    public function write(array $manifest): void
    {
        AtomicFileWriter::write($this->path(), '<?php return '.var_export($manifest, true).';'.PHP_EOL);
    }

    public function forget(): void
    {
        AtomicFileWriter::delete($this->path());
    }
}
