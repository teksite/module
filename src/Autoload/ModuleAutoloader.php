<?php

namespace Teksite\Module\Autoload;

/**
 * Minimal PSR-4 class loader for module namespaces.
 *
 * It lets a freshly generated module work without running
 * "composer dump-autoload". In production the Composer classmap is faster, so
 * the default "auto" mode registers this loader as a fallback that is only
 * consulted when Composer does not know the class.
 *
 * The prefix map is built once at boot and never changes afterward, so the
 * loader is safe to keep in a long-lived worker.
 */
final class ModuleAutoloader
{
    /** @var array<string, list<string>> namespace prefix => absolute directories */
    private array $prefixes = [];

    private bool $registered = false;

    public function __construct(private readonly string $basePath) {}

    /**
     * @param  array<string, list<string>>  $psr4  prefix => directories relative to the project root
     */
    public function addMap(array $psr4): void
    {
        foreach ($psr4 as $prefix => $directories) {
            $prefix = trim((string) $prefix, '\\').'\\';

            foreach ($directories as $directory) {
                $this->prefixes[$prefix][] = $this->basePath.DIRECTORY_SEPARATOR.trim(str_replace('/', DIRECTORY_SEPARATOR, $directory), DIRECTORY_SEPARATOR);
            }
        }

        uksort($this->prefixes, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));
    }

    public function register(bool $prepend): void
    {
        if ($this->registered) {
            return;
        }

        spl_autoload_register($this->load(...), true, $prepend);

        $this->registered = true;
    }

    public function load(string $class): void
    {
        foreach ($this->prefixes as $prefix => $directories) {
            if (! str_starts_with($class, $prefix)) {
                continue;
            }

            $relative = str_replace('\\', DIRECTORY_SEPARATOR, substr($class, strlen($prefix))).'.php';

            foreach ($directories as $directory) {
                $file = $directory.DIRECTORY_SEPARATOR.$relative;

                if (is_file($file)) {
                    self::include($file);

                    return;
                }
            }
        }
    }

    /**
     * Isolated scope: a loaded file must not see this object's variables.
     */
    private static function include(string $file): void
    {
        include $file;
    }
}
