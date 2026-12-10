<?php

namespace Teksite\Module\Providers\Support\Concerns;

trait PublishesModuleConfig
{
    /**
     * Merge every *.php config file of a module into the application config and
     * make them publishable. Kept for modules that call it directly; the base
     * providers call the two steps separately (merge in register(), publish in boot()).
     *
     * @param  string  $configPath  absolute path to the module/steward config directory
     * @param  string  $keyPrefix  the base config key (usually the lowercase module name)
     */
    protected function publishModuleConfig(string $configPath, string $keyPrefix): void
    {
        $this->registerModuleConfig($configPath, $keyPrefix);
        $this->publishModuleConfigFiles($configPath, $keyPrefix);
    }

    /**
     * Merge the config files into the application config. Values that the
     * application already defines (for example in a published config file) win
     * over the defaults shipped with the module, like Laravel's mergeConfigFrom().
     *
     * @param  list<string>|null  $files  config files relative to $configPath, null to scan the directory
     */
    protected function registerModuleConfig(string $configPath, string $keyPrefix, ?array $files = null): void
    {
        if ($this->app->configurationIsCached()) {
            return;
        }

        foreach ($files ?? module_php_files($configPath) as $relative) {
            $this->mergeModuleConfigFrom($configPath.DIRECTORY_SEPARATOR.$relative, $this->moduleConfigKey($keyPrefix, $relative));
        }
    }

    /**
     * Register the "config" publish group. Only needed by artisan.
     *
     * @param  list<string>|null  $files
     */
    protected function publishModuleConfigFiles(string $configPath, string $keyPrefix, ?array $files = null): void
    {
        if (! $this->app->runningInConsole()) {
            return;
        }

        foreach ($files ?? module_php_files($configPath) as $relative) {
            $key = $this->moduleConfigKey($keyPrefix, $relative);

            $publishPath = $key === $keyPrefix ? config_path($keyPrefix.'.php') : config_path($keyPrefix.DIRECTORY_SEPARATOR.$relative);

            $this->publishes([$configPath.DIRECTORY_SEPARATOR.$relative => $publishPath], 'config');
        }
    }

    /**
     * Config key of a file: "config.php" is the module root key, "a/b.php" is
     * "<prefix>.a.b" (an immediately repeated segment is collapsed).
     */
    protected function moduleConfigKey(string $keyPrefix, string $relative): string
    {
        if ($relative === 'config.php') {
            return $keyPrefix;
        }

        $segments = explode('.', $keyPrefix.'.'.str_replace('/', '.', (string) preg_replace('/\.php$/', '', $relative)));

        $normalized = [];

        foreach ($segments as $segment) {
            if (end($normalized) !== $segment) {
                $normalized[] = $segment;
            }
        }

        return implode('.', $normalized);
    }

    /**
     * Merge config from the given path recursively into the given key.
     */
    protected function mergeModuleConfigFrom(string $path, string $key): void
    {
        $existing = config($key, []);
        $moduleConfig = require $path;

        if (! is_array($moduleConfig)) {
            return;
        }

        config([$key => array_replace_recursive($moduleConfig, is_array($existing) ? $existing : [])]);
    }
}
