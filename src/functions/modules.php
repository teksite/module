<?php

use Illuminate\Support\Str;
use Teksite\Module\Registry\ModuleRegistry;

// Registry access -----------------------------------------------------------

if (!function_exists('module_registry')) {
    /**
     * The module registry bound by the package service provider.
     */
    function module_registry(): ModuleRegistry
    {
        return app(ModuleRegistry::class);
    }
}

if (!function_exists('reset_modules_cache')) {
    /**
     * Clear the in-memory modules cache. Call this after writing to the
     * bootstrap file (enable/disable/register/unregister) so subsequent
     * reads in the same request see fresh data.
     *
     * @return void
     */
    function reset_modules_cache(): void
    {
        get_modules_bootstrap(true);
    }
}

// modules helper function

if (!function_exists('module_bootstrap_path')) {
    /**
     * get path of modules registration files
     */
    function module_bootstrap_path(): string
    {
        return (string)config('modules.registration_modules_file', base_path('bootstrap/modules.php'));
    }
}

if (!function_exists('module_manifest_cache_path')) {
    /**
     * get path of the compiled modules manifest (module:cache)
     */
    function module_manifest_cache_path(): string
    {
        return (string)config('modules.cache_file', base_path('bootstrap/cache/modules.php'));
    }
}

if (!function_exists('reset_modules_cache')) {
    /**
     * Forget the modules loaded in memory. Call this after changing the
     * registry file by hand so later reads in the same process see fresh data.
     * Writes made through the registry flush it automatically.
     */
    function reset_modules_cache(): void
    {
        module_registry()->flush();
    }
}

if (!function_exists('get_modules_bootstrap')) {
    /**
     * Get the raw array of installed modules, in load order.
     *
     * @param bool $fresh force re-reading from disk
     *
     * @return array<string, array{provider: string, active: bool, type: string}>
     */
    function get_modules_bootstrap(bool $fresh = false): array
    {
        if ($fresh) module_registry()->flush();

        return module_registry()->raw();
    }
}

if (!function_exists('get_modules')) {
    /**
     * get arrays of installed modules
     *
     * @return array<string, array{provider: string, active: bool, type: string}>
     */
    function get_modules(): array
    {
        return get_modules_bootstrap();
    }
}

if (!function_exists('get_module')) {
    /**
     * get data of the module
     */
    function get_module(string $moduleName): array
    {
        return get_modules()[$moduleName] ?? [];
    }
}

if (!function_exists('get_modules_name')) {
    /**
     * get array of registered module names
     *
     * @return list<string>
     */
    function get_modules_name(): array
    {
        return array_keys(get_modules());
    }
}

if (!function_exists('get_module_type')) {
    /**
     * @return string|null self|steward, null means not registered in the modules registry file
     */
    function get_module_type(string $module): ?string
    {
        return get_module($module)['type'] ?? null;
    }
}

if (!function_exists('get_modules_status')) {
    /**
     * get arrays of modules and their activation status
     */
    function get_modules_status(): array
    {
        return array_map(static fn(array $module): ?bool => $module['active'] ?? null, get_modules());
    }
}

if (!function_exists('get_enabled_modules')) {
    /**
     * get arrays of installed and enabled modules
     */
    function get_enabled_modules(bool $onlyName = false): array
    {
        $modules = array_filter(get_modules(), static fn(array $data): bool => ($data['active'] ?? false) === true);

        return $onlyName ? array_keys($modules) : $modules;
    }
}

if (!function_exists('get_disabled_modules')) {
    /**
     * get arrays of installed and disabled modules
     */
    function get_disabled_modules(bool $onlyName = false): array
    {
        $modules = array_filter(get_modules(), static fn(array $data): bool => ($data['active'] ?? false) === false);

        return $onlyName ? array_keys($modules) : $modules;
    }
}

// Settings --------------------------------------------------------------------

if (!function_exists('modules_setting')) {
    /**
     * Read a string setting of the "module" or "steward" config block.
     *
     * The views directory used to be read from a "view" key although the
     * published config calls it "views"; both spellings are honored.
     */
    function modules_setting(string $scope, string $key, string $default): string
    {
        $legacy = $key === 'views' ? config("modules.{$scope}.view") : null;
        $value = config("modules.{$scope}.{$key}", $legacy);

        return is_string($value) && $value !== '' ? $value : $default;
    }
}

if (!function_exists('module_php_files')) {
    /**
     * List the *.php files of a directory, relative to it and with
     * forward slashes, sorted so the result is deterministic.
     *
     * @return list<string>
     */
    function module_php_files(string $directory): array
    {
        if (!is_dir($directory)) return [];

        $root = rtrim($directory, '/\\');
        $files = [];

        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));

        foreach ($iterator as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $files[] = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
            }
        }

        sort($files);

        return $files;
    }
}

if (!function_exists('module_path')) {
    /**
     * @param string|null $moduleName name of the module or module root path
     * @param string|null $path       desired path
     * @param bool        $absolute   absolute or relative from the project path
     */
    function module_path(?string $moduleName = null, ?string $path = null, bool $absolute = true): ?string
    {
        $modulesRootPath = config('modules.main_path', 'lareon').DIRECTORY_SEPARATOR.config('modules.module.directory', 'modules');

        $moduleName = $moduleName ? Str::ucfirst($moduleName) : null;

        $modulePath = $modulesRootPath.($moduleName ? DIRECTORY_SEPARATOR.$moduleName : '');

        $finalPath = $modulePath.($path ? DIRECTORY_SEPARATOR.ltrim($path, '\/') : '');
        $normalized = normalizeSlashPath($finalPath);

        return $absolute ? base_path($normalized) : $normalized;
    }

}

if (!function_exists('module_namespace')) {
    /**
     * get namespace of module(s)
     */
    function module_namespace(?string $moduleName = null): string
    {
        return config('modules.module.namespace', 'Lareon\Modules').($moduleName ? '\\'.Str::ucfirst($moduleName) : '');
    }
}

if (!function_exists('module_view_path')) {
    /**
     * return module view path
     *
     * @param string $modules
     * @param bool   $absolute
     * @return string return string
     */
    function module_view_path(string $modules, bool $absolute = false): string
    {
        return module_path($modules, modules_setting('module', 'views', 'resources/views'), $absolute);
    }
}

if (!function_exists('module_resource_path')) {
    /**
     * return module resource path
     */
    function module_resource_path(string $moduleName, ?string $path = null, bool $absolute = false): ?string
    {
        return module_path($moduleName, DIRECTORY_SEPARATOR.'resources'.DIRECTORY_SEPARATOR.$path, $absolute);
    }
}

// Livewire ------------------------------------------------------------------------

if (!function_exists('livewire_major_version')) {
    /**
     * Major version of the installed Livewire (3 or 4), null when it is not installed.
     */
    function livewire_major_version(): ?int
    {
        if (!class_exists(\Livewire\Livewire::class)) return null;

        if (class_exists(\Composer\InstalledVersions::class) && \Composer\InstalledVersions::isInstalled('livewire/livewire')) {
            $version = \Composer\InstalledVersions::getVersion('livewire/livewire');

            if (is_string($version) && preg_match('/^v?(\d+)\./', $version, $matches) === 1) {
                return (int) $matches[1];
            }
        }
        return method_exists(\Livewire\Livewire::getFacadeRoot(), 'addNamespace') ? 4 : 3;
    }
}

if (!function_exists('module_livewire_paths')) {
    /**
     * Where the Livewire parts of a module live.
     *
     * @return array{class_directory: string, view_directory: string, class_dir: string, view_dir: string, class_namespace: string, view_prefix: string}
     *         "*_directory" is relative to the module, "*_dir" is absolute, "view_prefix" is the
     *         dotted view name prefix inside the module view namespace ("livewire").
     * @throws Exception
     */
    function module_livewire_paths(string $module): array
    {
        $scope = $module === 'Steward' ? 'steward' : 'module';

        $clean = static fn (string $path): string => trim(str_replace('\\', '/', $path), '/');

        $classDirectory = $clean((string) config('modules.livewire.directory', 'app/Livewire'));
        $viewDirectory = $clean((string) config('modules.livewire.views', 'resources/views/livewire'));
        $viewsRoot = $clean(modules_setting($scope, 'views', 'resources/views'));

        $prefix = str_starts_with($viewDirectory.'/', $viewsRoot.'/')
            ? trim(substr($viewDirectory, strlen($viewsRoot)), '/')
            : 'livewire';

        $classNamespace = moduleNamespace($module).'\\'.implode('\\', array_map(
                static fn (string $segment): string => Str::studly($segment),
                explode('/', $classDirectory),
            ));

        return [
            'class_directory' => $classDirectory,
            'view_directory'  => $viewDirectory,
            'class_dir'       => (string) modulePath($module, $classDirectory, true),
            'view_dir'        => (string) modulePath($module, $viewDirectory, true),
            'class_namespace' => $classNamespace,
            'view_prefix'     => str_replace('/', '.', $prefix),
        ];
    }
}
// Steward helpers ------------------------------------------------------------------

if (!function_exists('is_steward_installed')) {

    /**
     * is steward installed and enabled or not
     */
    function is_steward_installed(): bool
    {
        return module_registry()->isStewardInstalled();
    }
}
if (!function_exists('isStewardInstalled')) {

    /**
     * is steward installed and enabled or not (use is_steward_installed)
     *
     * @deprecated
     */
    function isStewardInstalled(): bool
    {
        return is_steward_installed();
    }
}

if (!function_exists('steward_data')) {
    /**
     * get arrays of steward data and its activation status
     */
    function steward_data(): array
    {
        if (!is_steward_installed()) return ['Steward' => ['provider' => null, 'active' => false, 'type' => null]];
        return [
            'Steward' => [
                'provider' => config('modules.steward.steward_provider', 'Lareon\\Steward\\App\\Providers\\StewardServiceProvider'),
                'active'   => true,
                'type'     => 'steward',
            ],
        ];
    }
}

if (!function_exists('steward_namespace')) {
    /**
     * get namespace steward
     */
    function steward_namespace(): string
    {
        return config('modules.steward.namespace', 'Lareon\Steward');
    }
}

if (!function_exists('steward_path')) {
    /**
     * @param string|null $path     desired sub path
     * @param bool        $absolute absolute or relative to the project root
     * @return string
     */
    function steward_path(?string $path = null, bool $absolute = true): string
    {
        $stewardRootPath = config('modules.main_path', 'lareon').DIRECTORY_SEPARATOR.config('modules.steward.directory', 'steward');

        $finalPath = $stewardRootPath.($path ? DIRECTORY_SEPARATOR.ltrim($path, '\/') : '');
        $normalized = normalizeSlashPath($finalPath);

        return $absolute ? base_path($normalized) : $normalized;
    }
}

if (!function_exists('steward_view_path')) {
    /**
     * return steward resource path
     */
    function steward_view_path(bool $absolute = false): string
    {
        return steward_path(modules_setting('steward', 'views', 'resources/views'), $absolute);
    }
}

if (!function_exists('steward_resource_path')) {
    /**
     *  return steward resource path
     */
    function steward_resource_path(?string $path = null, bool $absolute = false): ?string
    {
        return steward_path('resources'.($path ? '/'.ltrim($path, '/\\') : ''), $absolute);
    }
}


// Steward and modules together -------------------------------------------------------

if (!function_exists('getAllModules')) {
    /**
     * get arrays of modules and steward and their activation status
     */
    function getAllModules(bool $onlyName = false): array
    {
        $modules = get_modules();

        if (is_steward_installed()) $modules = steward_data() + $modules;

        return $onlyName ? array_keys($modules) : $modules;
    }
}

if (!function_exists('getEnabledModules')) {
    /**
     * get array of installed and enabled modules, including Steward
     */
    function getEnabledModules(bool $onlyName = false): array
    {
        $modules = array_filter(getAllModules(), static fn(array $data): bool => ($data['active'] ?? false) === true);

        return $onlyName ? array_keys($modules) : $modules;
    }
}

if (!function_exists('getModulesStatus')) {
    /**
     * get array of modules (including Steward) and their activation status
     */
    function getModulesStatus(): array
    {
        return array_map(static fn(array $module): bool => $module['active'] ?? false, getAllModules());
    }
}

if (!function_exists('modulePath')) {
    /**
     * return path for both modules or steward
     *
     * @throws Exception
     */
    function modulePath(string $module, ?string $path = null, bool $absolute = false, bool $throwOnSteward = true): ?string
    {
        return in_array($module, ['steward', 'Steward'], true)
            ? steward_path($path, $absolute)
            : module_path($module, $path, $absolute);
    }
}

if (!function_exists('moduleNamespace')) {
    /**
     * get namespace of a module or steward
     *
     * @throws Exception
     */
    function moduleNamespace(?string $module = null, bool $throwOnSteward = true): ?string
    {
        return match (true) {
            $module === 'Steward' && is_steward_installed()  => steward_namespace(),
            $module === 'Steward' && !is_steward_installed() => $throwOnSteward ? throw new Exception('Steward is not installed') : null,
            default                                          => module_namespace($module),
        };
    }
}

