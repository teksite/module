<?php

namespace Teksite\Module;

use Exception;
use Illuminate\Support\ServiceProvider;
use Teksite\Module\Autoload\ModuleAutoloader;
use Teksite\Module\Console\Make\AttributeMakeCommand;
use Teksite\Module\Console\Make\CastMakeCommand;
use Teksite\Module\Console\Make\ChannelMakeCommand;
use Teksite\Module\Console\Make\ClassMakeCommand;
use Teksite\Module\Console\Make\CommandMakeCommand;
use Teksite\Module\Console\Make\ComponentMakeCommand;
use Teksite\Module\Console\Make\ComponentViewMakeCommand;
use Teksite\Module\Console\Make\ConfigMakeCommand;
use Teksite\Module\Console\Make\ControllerMakeCommand;
use Teksite\Module\Console\Make\EnumMakeCommand;
use Teksite\Module\Console\Make\EventMakeCommand;
use Teksite\Module\Console\Make\ExceptionMakeCommand;
use Teksite\Module\Console\Make\FactoryMakeCommand;
use Teksite\Module\Console\Make\InterfaceMakeCommand;
use Teksite\Module\Console\Make\JobMakeCommand;
use Teksite\Module\Console\Make\JobMiddlewareMakeCommand;
use Teksite\Module\Console\Make\ListenerMakeCommand;
use Teksite\Module\Console\Make\LivewireAttributeMakeCommand;
use Teksite\Module\Console\Make\LivewireFormMakeCommand;
use Teksite\Module\Console\Make\LivewireLayoutMakeCommand;
use Teksite\Module\Console\Make\LivewireMakeCommand;
use Teksite\Module\Console\Make\LogicMakeCommand;
use Teksite\Module\Console\Make\MailMakeCommand;
use Teksite\Module\Console\Make\MiddlewareMakeCommand;
use Teksite\Module\Console\Make\MigrationMakeCommand;
use Teksite\Module\Console\Make\ModelMakeCommand;
use Teksite\Module\Console\Make\NotificationMakeCommand;
use Teksite\Module\Console\Make\ObserverMakeCommand;
use Teksite\Module\Console\Make\PolicyMakeCommand;
use Teksite\Module\Console\Make\ProviderMakeCommand;
use Teksite\Module\Console\Make\RepositoryMakeCommand;
use Teksite\Module\Console\Make\RequestMakeCommand;
use Teksite\Module\Console\Make\ResourceMakeCommand;
use Teksite\Module\Console\Make\RouteChannelMakeCommand;
use Teksite\Module\Console\Make\RuleMakeCommand;
use Teksite\Module\Console\Make\ScopeMakeCommand;
use Teksite\Module\Console\Make\SeederMakeCommand;
use Teksite\Module\Console\Make\TestMakeCommand;
use Teksite\Module\Console\Make\TraitMakeCommand;
use Teksite\Module\Console\Make\TrashControllerMakeCommand;
use Teksite\Module\Console\Make\ViewMakeCommand;
use Teksite\Module\Console\Migrate\FreshCommands;
use Teksite\Module\Console\Migrate\MigrateCommands;
use Teksite\Module\Console\Migrate\RefreshCommands;
use Teksite\Module\Console\Migrate\ResetCommands;
use Teksite\Module\Console\Migrate\RollbackCommands;
use Teksite\Module\Console\Migrate\SeedCommand;
use Teksite\Module\Console\Module\ModuleCacheCommand;
use Teksite\Module\Console\Module\ModuleClearCommand;
use Teksite\Module\Console\Module\ModuleDeleteCommand;
use Teksite\Module\Console\Module\ModuleDisableCommand;
use Teksite\Module\Console\Module\ModuleEnableCommand;
use Teksite\Module\Console\Module\ModuleMakeCommand;
use Teksite\Module\Console\Module\ModuleScanCommand;
use Teksite\Module\Console\Module\StewardDestroy;
use Teksite\Module\Console\Module\StewardInitialize;
use Teksite\Module\Contract\ModuleRepository;
use Teksite\Module\Providers\ModuleManagerServiceProvider;
use Teksite\Module\Registry\DependencyResolver;
use Teksite\Module\Registry\ManifestCache;
use Teksite\Module\Registry\ModuleInfoReader;
use Teksite\Module\Registry\ModuleManifestCompiler;
use Teksite\Module\Registry\ModuleRegistry;
use Teksite\Module\Registry\RegistryFile;
use Teksite\Module\Services\ModuleServices;

class ModuleServiceProvider extends ServiceProvider
{
    /**
     * @throws Exception
     */
    public function register(): void
    {
        $this->registerConfig();
        $this->registerRegistry();
        $this->registerFacades();
        $this->registerAutoloader();
        $this->registerProviders();
        $this->registerStubPath();
    }

    public function boot(): void
    {

        if (! $this->app->runningInConsole()) {
            return;
        }

        $this->bootCommands();
        $this->publish();

        if (method_exists($this, 'optimizes')) {
            $this->optimizes('module:cache', 'module:clear', 'modules');
        }
    }

    public function registerConfig(): void
    {
        $configPath = config_path('modules.php');
        $this->mergeConfigFrom(file_exists($configPath) ? $configPath : __DIR__.'/config/modules.php', 'modules');

        $hqConfigPath = config_path('module-hq.php');
        $this->mergeConfigFrom(file_exists($hqConfigPath) ? $hqConfigPath : __DIR__.'/config/module-hq.php', 'module-hq');
    }

    /**
     * Bind the registry and its collaborators. Everything is stateless apart
     * from the registry, which keeps read-only data and is flushed on writes.
     */
    public function registerRegistry(): void
    {
        $this->app->singleton(RegistryFile::class, static fn (): RegistryFile => new RegistryFile(module_bootstrap_path()));
        $this->app->singleton(ManifestCache::class, static fn (): ManifestCache => new ManifestCache(module_manifest_cache_path()));
        $this->app->singleton(ModuleInfoReader::class);
        $this->app->singleton(DependencyResolver::class);
        $this->app->singleton(ModuleManifestCompiler::class);
        $this->app->singleton(ModuleRegistry::class);
        $this->app->singleton(ModuleRepository::class, ModuleRegistry::class);
    }

    public function registerFacades(): void
    {
        $this->app->singleton('Module', ModuleServices::class);
    }

    /**
     * "composer" mode relies on Composer's autoload (merge plugin + dump-autoload).
     * "auto" (default) adds a PSR-4 fallback consulted only when Composer
     * does not know a module class, "runtime" consults it first.
     *
     * @throws Exception
     */
    public function registerAutoloader(): void
    {
        $mode = (string) config('modules.autoload.mode', 'auto');

        if (! in_array($mode, ['auto', 'runtime'], true)) {
            return;
        }

        $registry = $this->app->make(ModuleRegistry::class);
        $loader = new ModuleAutoloader(base_path());

        foreach ($registry->all() as $definition) {
            $loader->addMap($definition->psr4 !== [] ? $definition->psr4 : ModuleManifestCompiler::conventionalPsr4($definition->name));
        }

        if ($registry->isStewardInstalled()) {
            $loader->addMap(ModuleManifestCompiler::conventionalPsr4('Steward'));
        }

        $loader->register($mode === 'runtime');

        $this->app->instance(ModuleAutoloader::class, $loader);
    }

    public function registerProviders(): void
    {
        $this->app->register(ModuleManagerServiceProvider::class);
    }

    public function registerStubPath(): void
    {
        $this->app->bind('modules.stubs', static function (): string {
            return __DIR__.DIRECTORY_SEPARATOR.'Console'.DIRECTORY_SEPARATOR.'Make'.DIRECTORY_SEPARATOR;
        });
        $this->app->bind('make-module.stubs', static function (): string {
            return __DIR__.DIRECTORY_SEPARATOR.'Console'.DIRECTORY_SEPARATOR.'Module'.DIRECTORY_SEPARATOR;
        });
    }

    public function bootCommands(): void
    {
        $commands = [
            AttributeMakeCommand::class,
            CastMakeCommand::class,
            ConfigMakeCommand::class,
            ChannelMakeCommand::class,
            ClassMakeCommand::class,
            CommandMakeCommand::class,
            ComponentMakeCommand::class,
            ComponentViewMakeCommand::class,
            ControllerMakeCommand::class,
            EnumMakeCommand::class,
            EventMakeCommand::class,
            ExceptionMakeCommand::class,
            FactoryMakeCommand::class,
            InterfaceMakeCommand::class,
            JobMakeCommand::class,
            JobMiddlewareMakeCommand::class,
            ListenerMakeCommand::class,
            LogicMakeCommand::class,
            MailMakeCommand::class,
            MiddlewareMakeCommand::class,
            MigrationMakeCommand::class,
            ModelMakeCommand::class,
            NotificationMakeCommand::class,
            ObserverMakeCommand::class,
            PolicyMakeCommand::class,
            ProviderMakeCommand::class,
            RepositoryMakeCommand::class,
            RequestMakeCommand::class,
            ResourceMakeCommand::class,
            RuleMakeCommand::class,
            ScopeMakeCommand::class,
            SeederMakeCommand::class,
            TestMakeCommand::class,
            TraitMakeCommand::class,
            ViewMakeCommand::class,
            TrashControllerMakeCommand::class,

            /* livewire */
            LivewireMakeCommand::class,
            LivewireAttributeMakeCommand::class,
            LivewireFormMakeCommand::class,
            LivewireLayoutMakeCommand::class,

            /* Module -> Migration and Seeds */
            MigrateCommands::class,
            ResetCommands::class,
            RollbackCommands::class,
            SeedCommand::class,
            FreshCommands::class,
            RefreshCommands::class,

            /* Module -> Generator and lifecycle commands */
            ModuleMakeCommand::class,
            ModuleDeleteCommand::class,
            ModuleEnableCommand::class,
            ModuleDisableCommand::class,
            ModuleScanCommand::class,
            ModuleCacheCommand::class,
            ModuleClearCommand::class,

            /* Steward -> Generator commands */
            StewardInitialize::class,
            StewardDestroy::class,

        ];

        if (is_steward_installed()) {
            $commands[] = RouteChannelMakeCommand::class;
        }

        $this->commands($commands);
    }

    public function publish(): void
    {
        $this->publishes([
            __DIR__.'/config/modules.php' => config_path('modules.php'),
        ], ['modules', 'modules-config']);

        $this->publishes([
            __DIR__.'/config/module-hq.php' => config_path('module-hq.php'),
        ], ['modules', 'module-hq']);

        $this->publishes([
            __DIR__.'/Console/Make/stubs' => base_path('stubs/modules/make'),
            __DIR__.'/Console/Module/stubs' => base_path('stubs/modules/module'),
        ], ['modules', 'modules-stubs']);

    }
}
