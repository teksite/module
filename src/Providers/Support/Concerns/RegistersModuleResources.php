<?php

namespace Teksite\Module\Providers\Support\Concerns;

use Exception;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\View\Compilers\BladeCompiler;
use Teksite\Module\Support\LivewireComponentFinder;

/**
 * The resource loading shared by module, steward and headquarter providers.
 *
 * Everything here only registers lazily (Laravel resolves the translator,
 * view finder, migrator and Blade compiler on first use) and touches the
 * filesystem as little as possible: the config file list comes from the
 * compiled manifest when there is one.
 *
 * $scope selects the config block: "module" or "steward".
 */
trait RegistersModuleResources
{
    use PublishesModuleConfig;

    protected function registerCommandSchedules(): void
    {
        if (! method_exists($this, 'configureSchedules')) {
            return;
        }

        $this->app->booted(function (): void {
            $this->configureSchedules($this->app->make(Schedule::class));
        });
    }

    /**
     * @throws Exception
     */
    protected function loadModuleTranslations(string $module, string $lower, string $scope): void
    {
        $path = modulePath($module, modules_setting($scope, 'lang_path', 'lang'), true);

        $this->loadTranslationsFrom($path, $lower);
        $this->loadJsonTranslationsFrom($path);
    }

    /**
     * @throws Exception
     */
    protected function registerModuleConfigFor(string $module, string $lower, string $scope): void
    {
        $configPath = $this->moduleConfigPath($module, $scope);

        $this->registerModuleConfig($configPath, $lower, $this->moduleConfigFiles($module, $configPath));
    }

    /**
     * @throws Exception
     */
    protected function publishModuleConfigFor(string $module, string $lower, string $scope): void
    {
        $configPath = $this->moduleConfigPath($module, $scope);

        $this->publishModuleConfigFiles($configPath, $lower, $this->moduleConfigFiles($module, $configPath));
    }

    /**
     * @throws Exception
     */
    protected function loadModuleViews(string $module, string $lower, string $scope): void
    {
        $source = modulePath($module, modules_setting($scope, 'views', 'resources/views'), true);

        $this->loadViewsFrom($source, $lower);

        if ($this->app->runningInConsole()) {
            $this->publishes([$source => resource_path('views/vendor/'.$lower)], ['views', $lower.'-module-views']);
        }

        $componentNamespace = moduleNamespace($module).'\\App\\View\\Components';

        $this->callAfterResolving('blade.compiler', static function (BladeCompiler $blade) use ($componentNamespace, $lower, $source): void {

            $blade->componentNamespace($componentNamespace, $lower);

            $blade->anonymousComponentPath($source.DIRECTORY_SEPARATOR.'components', $lower);
        });
    }

    /**
     * Register the Livewire components of a module under its name:
     * <livewire:blog::post.create />.
     *
     * Livewire 4 gets a real namespace (addNamespace), which also serves
     * single-file and multi-file components. Livewire 3 has no namespaces, so
     * every class component is registered as "<module>::<name>". The work is
     * deferred until Livewire is resolved, so nothing happens (and nothing is
     * scanned) when Livewire is not installed.
     *
     * @throws Exception
     */
    protected function loadModuleLivewire(string $module, string $lower): void
    {
        if (! config('modules.livewire.enable', true)) {
            return;
        }

        $compiled = module_registry()->find($module)?->livewire;

        $this->callAfterResolving('livewire', static function (object $manager) use ($module, $lower, $compiled): void {
            $paths = module_livewire_paths($module);

            $hasClasses = $compiled['class_dir'] ?? is_dir($paths['class_dir']);
            $hasViews = $compiled['view_dir'] ?? is_dir($paths['view_dir']);

            if (! $hasClasses && ! $hasViews) {
                return;
            }

            if (method_exists($manager, 'addNamespace')) {
                $manager->addNamespace(
                    namespace     : $lower,
                    viewPath      : $hasViews ? $paths['view_dir'] : null,
                    classNamespace: $hasClasses ? $paths['class_namespace'] : null,
                    classPath     : $hasClasses ? $paths['class_dir'] : null,
                    classViewPath : $paths['view_dir'],
                );

                return;
            }

            $components = $compiled['components'] ?? LivewireComponentFinder::find($paths['class_dir'], $paths['class_namespace'], (array) config('modules.livewire.exclude', []));

            foreach ($components as $name => $class) {
                $manager->component($lower.'::'.$name, $class);
            }
        });
    }

    /**
     * @throws Exception
     */
    protected function loadModuleMigrations(string $module, string $scope): void
    {
        $this->loadMigrationsFrom(modulePath($module, modules_setting($scope, 'migration_path', 'database/migrations'), true));
    }

    /**
     * @throws Exception
     */
    private function moduleConfigPath(string $module, string $scope): string
    {
        return (string) modulePath($module, modules_setting($scope, 'config_path', 'config'), true);
    }

    /**
     * @return list<string>
     */
    private function moduleConfigFiles(string $module, string $configPath): array
    {
        return module_registry()->find($module)?->configFiles ?? module_php_files($configPath);
    }
}
