<?php

namespace Teksite\Module\Support;

use FilesystemIterator;
use Illuminate\Support\Str;
use RecursiveCallbackFilterIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Lists the class components of a module without loading any class.
 *
 * Livewire 3 only knows the components it is told about, so each module
 * component is registered under "<module>::<name>". The result is stored in
 * the compiled manifest (module:cache); without it the directory is scanned.
 */
final class LivewireComponentFinder
{
    private function __construct() {}

    /**
     * @param  list<string>  $exclude  directory names that hold no components
     * @return array<string, string> component name (dotted kebab-case) => fully qualified class name
     */
    public static function find(string $classDirectory, string $classNamespace, array $exclude = []): array
    {
        if (! is_dir($classDirectory)) {
            return [];
        }

        $root = rtrim(str_replace('\\', '/', $classDirectory), '/');

        $iterator = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
            static fn (SplFileInfo $file): bool => ! ($file->isDir() && in_array($file->getFilename(), $exclude, true)),
        ));

        $components = [];

        foreach ($iterator as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }

            $class = $file->getBasename('.php');

            if (preg_match('/^[A-Z][A-Za-z0-9_]*$/', $class) !== 1 || ! self::declaresConcreteClass((string) file_get_contents($file->getPathname()), $class)) {
                continue;
            }

            $relative = substr(str_replace('\\', '/', $file->getPathname()), strlen($root) + 1, -4);
            $segments = explode('/', $relative);

            $name = implode('.', array_map(static fn (string $segment): string => Str::kebab($segment), $segments));

            $components[$name] = $classNamespace.'\\'.implode('\\', $segments);
        }

        ksort($components);

        return $components;
    }

    /**
     * Abstract classes, traits, interfaces and enums are not components.
     */
    private static function declaresConcreteClass(string $code, string $class): bool
    {
        return preg_match('/^\s*(?:(?:final|readonly)\s+)*class\s+'.preg_quote($class, '/').'\b/m', $code) === 1;
    }
}
