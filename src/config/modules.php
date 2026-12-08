<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Path
    |--------------------------------------------------------------------------
    |
    | Main path where modules folder placed there.
    |
    */
    "main_path"                 => 'lareon',

    /*
    |--------------------------------------------------------------------------
    | registration
    |--------------------------------------------------------------------------
    |
    | The file contains registration and activation of modules.
    | CAUTION: if you don't have enough information DO NOT CHANGE it.
    |
    */
    'registration_modules_file' => base_path('bootstrap').'/modules.php',

    /*
    |--------------------------------------------------------------------------
    | Compiled manifest
    |--------------------------------------------------------------------------
    |
    | "php artisan module:cache" (run by "php artisan optimize") validates the
    | modules, sorts them by their dependencies and writes this file, so a
    | request reads one file instead of inspecting every module.
    | Every change made through the package invalidates it automatically; after
    | editing the registration file by hand run "php artisan module:clear".
    |
    */
    'cache_file'                => base_path('bootstrap/cache/modules.php'),


    /*
    |--------------------------------------------------------------------------
    | Disabled modules
    |--------------------------------------------------------------------------
    |
    | true : the service providers of disabled modules are registered too.
    | false: only enabled modules are registered (recommended).
    | This replaces the old "boot_all_modules" key (1 meant "only enabled"),
    | which is still honoured when this key is absent.
    |
    */
    'boot_disabled_modules'     => false,

    /*
    |--------------------------------------------------------------------------
    | Autoload
    |--------------------------------------------------------------------------
    |
    | How the classes of modules are found:
    |  "composer": only through Composer (merge plugin + composer dump-autoload).
    |              Fastest in production when combined with `composer dump-autoload -o`.
    |  "auto"    : Composer first, and a built-in PSR-4 loader for classes Composer
    |              does not know yet (a new module works without dump-autoload).
    |  "runtime" : the built-in PSR-4 loader first.
    |
    */
    'autoload'                  => [
        'mode' => 'auto',
    ],


    /*
   |--------------------------------------------------------------------------
   | Livewire
   |--------------------------------------------------------------------------
   |
   | The components of a module are registered under the module name:
   | <livewire:blog::post.create />. Nothing happens when Livewire is not installed.
   |
   |  directory : class components, relative to the module (namespace: App\Livewire)
   |  views     : views of class components and single/multi-file components
   |  exclude   : directories of the class directory that hold no components
   |  make.type : "sfc", "mfc" or "class"; null picks "sfc" on Livewire 4, "class" on Livewire 3
   |  make.emoji: prefix single/multi-file components with the lightning emoji
   |
   */
    'livewire'                  => [
        'enable'    => true,
        'directory' => 'app/Livewire',
        'views'     => 'resources/views/livewire',
        'exclude'   => ['Forms', 'Attributes', 'Concerns', 'Traits', 'Contracts'],
        'make'      => [
            'type'  => null,
            'emoji' => false,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Module and Steward configuration
    |--------------------------------------------------------------------------
    |
    */
    'module'                    => [
        'directory'      => 'modules',
        'namespace'      => 'Lareon\Modules',
        'lang_path'      => 'lang',
        'views'          => 'resources/views',
        'config_path'    => 'config',
        'migration_path' => 'database/migrations',
    ],

    'steward' => [
        'enable'           => true,
        'Name'             => 'Steward',
        'directory'        => 'steward',
        'namespace'        => 'Lareon\Steward',
        'lang_path'        => 'lang',
        'views'            => 'resources/views',
        'config_path'      => 'config',
        'migration_path'   => 'database/migrations',
        'module_manager'   => '\\Lareon\\Steward\\App\\Providers\\ModulesHeadquarterServiceProvider',
        'steward_provider' => '\\Lareon\\Steward\\App\\Providers\\StewardServiceProvider',
    ],

];
