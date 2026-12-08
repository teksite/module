<?php

namespace Teksite\Module\Providers\Support;

use Exception;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;
use Teksite\Module\Providers\Support\Concerns\RegistersModuleResources;

class BaseModuleServiceProvider extends ServiceProvider
{
    use RegistersModuleResources;

    /**
     * The name of the module.
     *
     * @var string
     */
    protected string $moduleName;

    /**
     * The lowercase version of the module name.
     *
     * @var string
     */
    protected string $lowerModuleName;


    /**
     *  module type (self|steward)
     *
     * @var string
     */
    protected string $type = 'self';

    /**
     * Command classes to register.
     *
     * @var string[]
     */
    protected array $commands = [];

    /**
     * Provider classes to register.
     *
     * @var string[]
     */
    protected array $providers = [];

    /**
     * Register the service providers and merge the config of a standalone module.
     * Merging happens here (not in boot) so other providers can already read it.
     *
     * @throws Exception
     */
    public function register(): void
    {
        foreach ($this->providers as $provider) {
            $this->app->register($provider);
        }
        if ($this->type === 'self') {
            $this->registerModuleConfigFor($this->moduleName, $this->lowerModuleName, 'module');
        }
    }

    /**
     * @throws Exception
     */
    public function boot(): void
    {
        if ($this->type === 'self') {
            $this->bootCommands();
            $this->bootCommandSchedules();
            $this->bootTranslations();
            $this->bootConfig();
            $this->bootViews();
            $this->bootLivewireComponents();
            $this->bootMigrations();
        } elseif ($this->type === 'steward') {
            $this->bootCommands();
            $this->bootCommandSchedules();
        }
    }

    /**
     * Register commands in the format of Command::class
     */
    protected function bootCommands(): void
    {
        $this->commands($this->commands);
    }

    /**
     * Register command Schedules.
     */
    protected function bootCommandSchedules(): void
    {
        $this->registerCommandSchedules();
    }

    /**
     * Define module schedules.
     */
    protected function configureSchedules(Schedule $schedule): void {}

    /**
     * boot translations.
     */
    protected function bootTranslations(): void
    {
        $this->loadModuleTranslations($this->moduleName, $this->lowerModuleName, 'module');
    }

    /**
     * Make the module config publishable (it has been merged in register()).
     */
    protected function bootConfig(): void
    {
        $this->publishModuleConfigFor($this->moduleName, $this->lowerModuleName, 'module');
    }

    /**
     * Register views.
     *
     * @throws Exception
     */
    protected function bootViews(): void
    {
        $this->loadModuleViews($this->moduleName, $this->lowerModuleName, 'module');
    }

    /**
     * Register the Livewire components (3 and 4) of the module.
     *
     * @throws Exception
     */
    protected function bootLivewireComponents(): void
    {
        $this->loadModuleLivewire($this->moduleName, $this->lowerModuleName);
    }

    /**
     * boot migration file
     */
    protected function bootMigrations(): void
    {
        $this->loadModuleMigrations($this->moduleName, 'module');
    }
}
