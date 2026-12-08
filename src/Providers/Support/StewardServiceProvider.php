<?php

namespace Teksite\Module\Providers\Support;

use Exception;
use Illuminate\Support\Facades\Blade;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;
use Teksite\Module\Providers\Support\Concerns\RegistersModuleResources;

class StewardServiceProvider extends ServiceProvider
{
    use RegistersModuleResources;

    /**
     * The name of the module.
     *
     * @var string
     */
    protected string $moduleName = 'Steward';

    /**
     * The lowercase version of the module name.
     *
     * @var string
     */
    protected string $lowerModuleName = 'steward';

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
     * Register the service providers and merge the steward config.
     */
    public function register(): void
    {
        foreach ($this->providers as $provider) {
            $this->app->register($provider);
        }
        $this->registerModuleConfigFor($this->moduleName, $this->lowerModuleName, 'steward');
    }


    /**
     * @throws Exception
     */
    public function boot(): void
    {
        $this->bootCommands();
        $this->bootCommandSchedules();
        $this->bootTranslations();
        $this->bootConfig();
        $this->bootViews();
        $this->bootLivewireComponents();
        $this->bootMigrations();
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
        if (!method_exists($this, 'configureSchedules')) return;

        $this->app->booted(function () {
            $schedule = $this->app->make(Schedule::class);
            $this->configureSchedules($schedule);
        });
    }

    /**
     * Define module schedules.
     */
    protected function configureSchedules(Schedule $schedule): void {}

    /**
     * boot translations.
     *
     * @throws Exception
     */
    protected function bootTranslations(): void
    {
        $this->loadModuleTranslations($this->moduleName, $this->lowerModuleName, 'steward');
    }

    /**
     * Make the steward config publishable (it has been merged in register()).
     */
    protected function bootConfig(): void
    {
        $this->publishModuleConfigFor($this->moduleName, $this->lowerModuleName, 'steward');
    }

    /**
     * Register views.
     *
     * @throws Exception
     */
    protected function bootViews(): void
    {
        $this->loadModuleViews($this->moduleName, $this->lowerModuleName, 'steward');
    }

    /**
     * @throws Exception
     */
    protected function bootLivewireComponents(): void
    {
        $this->loadModuleLivewire($this->moduleName, $this->lowerModuleName);
    }

    /**
     * @throws Exception
     */
    protected function bootMigrations(): void
    {
        $this->loadModuleMigrations($this->moduleName, 'steward');
    }
}
