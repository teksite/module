<?php

namespace Teksite\Module\Providers;

use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Support\ServiceProvider;
use Teksite\Module\Registry\ModuleRegistry;

class ModuleManagerServiceProvider extends ServiceProvider
{
    /**
     * @throws BindingResolutionException
     */
    public function register(): void
    {
        $registry = $this->app->make(ModuleRegistry::class);

        $this->registerSteward($registry);
        $this->registerModules($registry);
    }

    public function boot(): void {}

    /**
     * @param ModuleRegistry $registry
     * @return void
     */
    public function registerSteward(ModuleRegistry $registry): void
    {
        if (!$registry->isStewardInstalled()) return;

        $this->registerProvider(
            (string)config('modules.steward.steward_provider', '\\Lareon\\Steward\\App\\Providers\\StewardServiceProvider'),
            'Steward',
        );
    }

    /**
     * Register the provider of every module in load order (dependencies first).
     */
    public function registerModules(ModuleRegistry $registry): void
    {
        $includeDisabled = (bool) config('modules.boot_disabled_modules', config('modules.boot_all_modules', 1) === 0);

        $modules = $includeDisabled ? $registry->all() : $registry->enabled();

        foreach ($modules as $definition) {
            $this->registerProvider($definition->provider, $definition->name);
        }
    }


    private function registerProvider(string $provider, string $module): void
    {
        if ($provider === '' || !class_exists($provider) || !is_subclass_of($provider, ServiceProvider::class)) {
            logger()->warning("Module [{$module}] was skipped: its provider [{$provider}] is missing or is not a service provider.");
            return;
        }

        $this->app->register($provider);
    }
}
