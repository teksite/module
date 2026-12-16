<?php

namespace Teksite\Module\Registry;

use Exception;
use JsonException;
use Teksite\Module\Enums\ModuleType;
use Teksite\Module\Exception\InvalidManifestException;
use Teksite\Module\Exception\ModuleDependencyException;
use Teksite\Module\Support\LivewireComponentFinder;

/**
 * Turns the registry into the compiled manifest: validates every entry,
 * checks the dependencies, sorts the modules into load order and records the
 * facts that would otherwise be discovered by touching the filesystem on
 * every request (autoload map, config file list).
 */
final class ModuleManifestCompiler
{
    private const CLASS_PATTERN = '/^\\\\?[A-Za-z_][A-Za-z0-9_]*(?:\\\\[A-Za-z_][A-Za-z0-9_]*)*$/';

    public function __construct(
        private readonly ModuleInfoReader $info,
        private readonly DependencyResolver $resolver,
    ) {}

    /**
     * @param  array<string, array<string, mixed>>  $registry  contents of bootstrap/modules.php
     * @return array<string, mixed>
     *
     * @throws InvalidManifestException
     * @throws ModuleDependencyException|Exception
     */
    public function compile(array $registry): array
    {
        $definitions = [];

        foreach ($registry as $name => $entry) {

            $this->assertValidEntry($name, $entry);

            $definitions[$name] = new ModuleDefinition(
                name       : $name,
                provider   : ltrim($entry['provider'], '\\'),
                active     : $entry['active'],
                type       : ModuleType::fromRegistryValue($entry['type'] ?? null),
                requires   : $this->info->requires($name),
                psr4       : $this->psr4($name),
                configFiles: $this->configFiles($name),
                livewire   : $this->livewire($name),
            );
        }

        $this->assertDependencies($definitions);

        $order = $this->resolver->sort(array_map(static fn (ModuleDefinition $definition): array => $definition->requires, $definitions));

        $modules = [];

        foreach ($order as $name) {
            $modules[$name] = $definitions[$name]->toCompiled();
        }

        return [
            'version' => ManifestCache::VERSION,
            'generated_at' => gmdate('c'),
            'steward' => isStewardInstalled(),
            'modules' => $modules,
        ];
    }

    /**
     * Load order for a registry without validating anything else. Used when
     * the registry is written, so the file on disk is always correctly ordered.
     *
     * @param  array<string, array<string, mixed>>  $registry
     * @return list<string>
     *
     * @throws Exception
     */
    public function order(array $registry): array
    {
        $requires = [];

        foreach (array_keys($registry) as $name) {
            $requires[(string) $name] = $this->info->requires((string) $name);
        }

        return $this->resolver->sort($requires);
    }

    private function assertValidEntry(string $name, mixed $entry): void
    {
        if (preg_match('/^[A-Za-z]+$/', $name) !== 1) {
            throw InvalidManifestException::registryEntry($name, 'the module name may only contain letters');
        }

        if (! is_array($entry)) {
            throw InvalidManifestException::registryEntry($name, 'the entry must be an array');
        }

        if (! is_string($entry['provider'] ?? null) || preg_match(self::CLASS_PATTERN, $entry['provider']) !== 1) {
            throw InvalidManifestException::registryEntry($name, '"provider" must be a fully qualified class name');
        }

        if (! is_bool($entry['active'] ?? null)) {
            throw InvalidManifestException::registryEntry($name, '"active" must be a boolean');
        }

        if (isset($entry['type']) && ModuleType::tryFrom((string) $entry['type']) === null) {
            throw InvalidManifestException::registryEntry($name, '"type" must be "self" or "steward"');
        }
    }

    /**
     * @param  array<string, ModuleDefinition>  $definitions
     */
    private function assertDependencies(array $definitions): void
    {
        foreach ($definitions as $definition) {
            if (! $definition->active) {
                continue;
            }

            foreach ($definition->requires as $dependency) {
                if (! isset($definitions[$dependency])) {
                    throw ModuleDependencyException::notInstalled($definition->name, $dependency);
                }

                if (! $definitions[$dependency]->active) {
                    throw ModuleDependencyException::disabled($definition->name, $dependency);
                }
            }
        }
    }

    /**
     * PSR-4 map of the module: taken from its composer.json when present,
     * otherwise the layout produced by the module generator.
     *
     * @return array<string, list<string>>
     *
     * @throws Exception
     */
    private function psr4(string $name): array
    {
        $composerPath = modulePath($name, 'composer.json', true);

        if (! is_file($composerPath)) {
            return self::conventionalPsr4($name);
        }

        try {
            $composer = json_decode((string) file_get_contents($composerPath), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw InvalidManifestException::info($name, 'composer.json is not valid JSON ('.$exception->getMessage().')');
        }

        $map = [];

        foreach (['autoload', 'autoload-dev'] as $section) {
            foreach ((array) data_get($composer, $section.'.psr-4', []) as $prefix => $directories) {
                foreach ((array) $directories as $directory) {
                    if (is_string($directory)) {
                        $map[(string) $prefix][] = self::relativeModuleDirectory($name, $directory);
                    }
                }
            }
        }

        return $map === [] ? self::conventionalPsr4($name) : $map;
    }

    /**
     * The layout created by module:make / module:steward. Also used at runtime
     * when no compiled manifest exists.
     *
     * @return array<string, list<string>>
     *
     * @throws Exception
     */
    public static function conventionalPsr4(string $name): array
    {
        $namespace = moduleNamespace($name).'\\';

        return [
            $namespace.'App\\' => [self::relativeModuleDirectory($name, 'app')],
            $namespace.'Database\\Factories\\' => [self::relativeModuleDirectory($name, 'database/factories')],
            $namespace.'Database\\Seeders\\' => [self::relativeModuleDirectory($name, 'database/seeders')],
            $namespace.'Tests\\' => [self::relativeModuleDirectory($name, 'tests')],
        ];
    }

    /**
     * Directory relative to the project root, with forward slashes so the
     * compiled manifest is portable between operating systems.
     *
     * @throws Exception
     */
    private static function relativeModuleDirectory(string $name, string $directory): string
    {
        return rtrim(str_replace('\\', '/', (string) modulePath($name, trim($directory, '/\\'), false)), '/');
    }

    /**
     * The Livewire parts of a module: which directories exist and, for
     * Livewire 3, the class components to register.
     *
     * @return array{class_dir: bool, view_dir: bool, components: array<string, string>}|null
     */
    private function livewire(string $name): ?array
    {
        if (! config('modules.livewire.enable', true)) {
            return null;
        }

        $paths = module_livewire_paths($name);
        $hasClasses = is_dir($paths['class_dir']);

        return [
            'class_dir' => $hasClasses,
            'view_dir' => is_dir($paths['view_dir']),
            'components' => $hasClasses
                ? LivewireComponentFinder::find($paths['class_dir'], $paths['class_namespace'], (array) config('modules.livewire.exclude', []))
                : [],
        ];
    }

    /**
     * @return list<string>
     *
     * @throws Exception
     */
    private function configFiles(string $name): array
    {
        $scope = $name === 'Steward' ? 'steward' : 'module';
        $directory = modulePath($name, modules_setting($scope, 'config_path', 'config'), true);

        return module_php_files((string) $directory);
    }
}
