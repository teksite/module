<?php

namespace Teksite\Module\Providers\Support;

use Exception;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;
use Teksite\Module\Enums\ModuleType;
use Teksite\Module\Providers\Support\Concerns\PublishesModuleConfig;
use Teksite\Module\Providers\Support\Concerns\RegistersModuleResources;

class ModulesHeadquarterServiceProvider extends ServiceProvider
{
    use RegistersModuleResources;

    protected ?array $cachedAvailableModule = null;

    /**
     * @throws Exception
     */
    public function register(): void
    {

        if (!is_steward_installed()) return;

        foreach ($this->getAvailableModules() as $module => $name) {
            $this->registerModuleConfigFor($module, $name, 'module');
        }
    }

    /**
     * @throws Exception
     */
    public function boot(): void
    {
        if (!is_steward_installed()) return;

        $this->bootTranslations();
        $this->bootConfig();
        $this->bootViews();
        $this->bootLivewireComponents();
        $this->bootMigrations();

    }

    private function getAvailableModules(): array
    {
        if ($this->cachedAvailableModule !== null) return $this->cachedAvailableModule;

        $result = [];

        foreach (module_registry()->enabled() as $definition) {
            if ($definition->type === ModuleType::StewardManaged) {
                $result[$definition->name] = strtolower($definition->name);
            }
        }

        return $this->cachedAvailableModule = $result;
    }

    /**
     * boot translations.
     *
     * @throws Exception
     */
    protected function bootTranslations(): void
    {
        foreach ($this->getAvailableModules() as $module => $name) {
            $this->loadModuleTranslations($module, $name, 'module');
        }
    }

    /**
     * Register config.
     */
    protected function bootConfig(): void
    {
        foreach ($this->getAvailableModules() as $module => $name) {
            $this->publishModuleConfigFor($module, $name, 'module');
        }
    }

    /**
     * @throws Exception
     */
    protected function bootViews(): void
    {
        foreach ($this->getAvailableModules() as $module => $name) {
            $this->loadModuleViews($module, $name, 'module');
        }
    }


    /**
     * @throws Exception
     */
    protected function bootLivewireComponents(): void
    {
        foreach ($this->getAvailableModules() as $module => $name) {
            $this->loadModuleLivewire($module, $name);
        }
    }

    /**
     * Get the paths where the module views are published.
     */
    protected function publishableViewPaths(string $name): array
    {
        $paths = [];

        foreach (config('view.paths') as $path) {
            if (is_dir($path.'/modules/'.$name)) {
                $paths[] = $path.'/modules/'.$name;
            }
        }
        return $paths;
    }

    /**
     * @throws Exception
     */
    protected function bootMigrations(): void
    {
        foreach ($this->getAvailableModules() as $module) {
            $this->loadModuleMigrations($module, 'module');
        }
    }
}
