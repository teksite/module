<?php



namespace Teksite\Module\Providers\Support\Concerns;

use Exception;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\View\Compilers\BladeCompiler;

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
        if (!method_exists($this, 'configureSchedules'))  return;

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

        $this->callAfterResolving('blade.compiler', static function (BladeCompiler $blade) use ($componentNamespace, $lower): void {
            $blade->componentNamespace($componentNamespace, $lower);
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
