<?php

namespace Teksite\Module\Providers\Support;

use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Route;
use Teksite\Module\Enums\ModuleType;

class RoutesHeadquarterServiceProvider extends ServiceProvider
{
    /**
     * Route files that exist, per routes directory. Listing a directory once
     * replaces one file_exists() call for every configured route file.
     *
     * @var array<string, array<string, true>>
     */
    private array $availableRouteFiles = [];

    /**
     * Define the routes for steward and for the steward-managed modules.
     */
    public function map(): void
    {
        if (! is_steward_installed()) {
            return;
        }

        $hq = (array) config('module-hq', []);

        $steward = (array) ($hq['steward'] ?? []);
        $managed = (array) ($steward['modules'] ?? $hq['modules'] ?? []);

        $this->mappingRoutes((array) ($steward['routes'] ?? []), 'steward');
        $this->mappingBroadcastChannels((array) ($steward['broadcast'] ?? []), 'steward');

        foreach (module_registry()->enabled() as $definition) {
            if ($definition->type !== ModuleType::StewardManaged) {
                continue;
            }

            $this->mappingRoutes((array) ($managed['routes'] ?? []), $definition->name);
            $this->mappingBroadcastChannels((array) ($managed['broadcast'] ?? []), $definition->name);
        }
    }

    protected function mappingRoutes(array $routsArray, $module): void
    {
        foreach ($routsArray as $route) {
            if (empty($route['path']) || ! $this->routeFileExists($module, $route['path'])) {
                continue;
            }

            Route::middleware($route['middleware'] ?? [])
                ->prefix($route['prefix'] ?? '')
                ->name($route['name'] ?? '')
                ->namespace($route['namespace'] ?? null)
                ->domain($route['domain'] ?? null)
                ->group($this->routeFilePath($module, $route['path']));
        }
    }

    protected function mappingBroadcastChannels(array $channelFiles, string $module): void
    {
        if (! isBroadcastingInstalled()) {
            return;
        }

        foreach ($channelFiles as $channelFile) {
            if ($this->routeFileExists($module, $channelFile)) {
                require $this->routeFilePath($module, $channelFile);
            }
        }
    }

    private function routeFilePath(string $module, string $file): string
    {
        $path = 'routes'.DIRECTORY_SEPARATOR.$file;

        return $module === 'steward' ? steward_path($path) : module_path($module, $path);
    }

    private function routeFileExists(string $module, string $file): bool
    {
        $directory = $module === 'steward' ? steward_path('routes') : module_path($module, 'routes');

        $this->availableRouteFiles[$directory] ??= array_fill_keys(module_php_files($directory), true);

        return isset($this->availableRouteFiles[$directory][str_replace('\\', '/', $file)]);
    }
}
