# Modular Laravel Package

A Laravel package that brings modularity to your applications. It lets you organise your code into self-contained modules — each with its own controllers, models, views, routes, migrations, config, translations and service providers. The Artisan commands mirror Laravel's native ones, prefixed with `module:`.

## Table of Contents

- [About](#about)
- [Installation](#installation)
- [Usage](#usage)
    - [Creating a module](#creating-a-module)
    - [Module commands](#module-commands)
    - [Module lifecycle](#module-lifecycle)
    - [Dependencies between modules](#dependencies-between-modules)
    - [Load order](#load-order)
    - [Module type: self or steward](#module-type-self-or-steward)
- [Performance and deployment](#performance-and-deployment)
    - [Compiled manifest](#compiled-manifest)
    - [Autoloading modules](#autoloading-modules)
- [Customising](#customising)
- [Testing](#testing)
- [Credits](#credits)
- [License](#license)

## About

`teksite/module` stores modules in `lareon/modules`, each one a small Laravel-like application. From version 3 on the package includes the former `teksite/lareon`: **Steward** is an optional module that loads part of the resources (for example routes) of the modules that are not fully independent.

- **self** modules are fully independent: they register and control all of their own resources.
- **steward** modules are managed by Steward.

## Installation

### Compatibility

| Laravel Version | Package Version |
|-----------------|-----------------|
| 11.x            | ^1.0 or ^4.0    |
| 12.x            | ^2.0 or ^4.0    |
| 13.x            | ^3.0 or ^4.0    |

Version 4 supports PHP 8.2+ and Laravel 11, 12 and 13 in one release.

### Step 1: Install via Composer

```bash
composer require teksite/module
```

The package registers itself through Laravel's package discovery.

### Step 2: Publish the configuration (optional)

```bash
php artisan vendor:publish --provider="Teksite\Module\ModuleServiceProvider"
```

Available tags: `modules` (everything), `modules-config`, `module-hq`, `modules-stubs`.

- `modules.php` – general behaviour of the package
- `module-hq.php` – routes and broadcast channels of the modules managed by Steward

### Step 3: Install Steward (optional but recommended)

```bash
php artisan module:steward
```

Without Steward every module has to manage itself.

### Step 4: Autoloading

By default (`modules.autoload.mode` = `auto`) nothing else is needed: the package resolves module classes itself when Composer does not know them. See [Autoloading modules](#autoloading-modules) for the faster production setup.

## Usage

### Creating a module

```bash
php artisan module:make Example
php artisan module:make Example --steward   # managed by Steward
```

Module names contain letters only and cannot be `Steward` or `Lareon` (in any letter case).

### Module commands

Generator commands take the name of the file first and the module second:

```bash
php artisan module:make-controller ExampleController ExampleModule --resource
php artisan module:make-model ExampleModel ExampleModule -a
php artisan module:make-middleware ExampleMiddleware ExampleModule
```

Use `Steward` as the module name to create files inside Steward. A name may contain sub-directories (`Admin/UserController`); `..`, absolute paths and names that are not valid PHP identifiers are rejected.

Migration commands work per module (or for all enabled modules):

```bash
php artisan module:migrate [--module=Blog]
php artisan module:migrate-rollback --step=1
php artisan module:migrate-reset
php artisan module:migrate-refresh --seed
php artisan module:migrate-fresh --seed      # drops ALL tables of the connection
php artisan module:db-seed
```

- Without `--module`, every **enabled** module is processed; with `--module` any registered module is accepted.
- `--force` only skips the production confirmation. Use `--continue-on-error` to go on with the next module after a failure.

### Module lifecycle

```bash
php artisan module:scan                  # register modules that exist on disk but not in the registry
php artisan module:disable Blog
php artisan module:enable Blog
php artisan module:delete Blog [--rollback] [--all]   # --all skips the confirmation prompt
php artisan module:destroy:steward
```

`module:scan` never executes the code of a module: it reads the provider file statically. The provider must extend one of the base providers or declare `protected string $type = 'self'|'steward';`.

The registry lives in `bootstrap/modules.php`:

```php
return [
    'Blog' => [
        'provider' => 'Lareon\\Modules\\Blog\\App\\Providers\\BlogServiceProvider',
        'active'   => true,
        'type'     => 'self',
    ],
];
```

Registry writes are atomic. The package dispatches `ModuleRegistered`, `ModuleUnregistered`, `ModuleEnabled` and `ModuleDisabled` (namespace `Teksite\Module\Events`) after a change is saved.

### Dependencies between modules

Declare them in the module's `info.json`:

```json
{
    "requires": ["Blog"]
}
```

- A module cannot be enabled while a module it requires is disabled or missing.
- A module cannot be disabled or deleted while an enabled module requires it.
- Modules are written to the registry (and registered at boot) with their dependencies first.
- `php artisan module:cache` reports missing and circular dependencies.

### Load order

The order of `bootstrap/modules.php` is the load order. The package keeps it dependency-sorted when it writes the file; independent modules keep their relative position, so you can still move a module up or down by hand (then run `php artisan module:clear`).

### Module type: self or steward

To switch a module between self-managed and steward-managed change the `type` in `bootstrap/modules.php` **and** the `$type` property of `{ModuleName}ServiceProvider`:

```php
protected string $type = 'steward'; // or 'self'
```

## Performance and deployment

### Compiled manifest

```bash
php artisan module:cache     # also run by "php artisan optimize"
php artisan module:clear     # also run by "php artisan optimize:clear"
```

`module:cache` validates every registry entry and manifest, checks dependencies, sorts the modules and writes `bootstrap/cache/modules.php` (path: `modules.cache_file`). With it, a request reads one file instead of inspecting modules; it also stores each module's PSR-4 map and config file list, so config files are not scanned on every request.

Every change made through the package or its commands deletes the manifest automatically. Adding a config file to a module does not: run `module:cache` again (or `module:clear`) so the stored config file list is refreshed. After editing `bootstrap/modules.php` or an `info.json` by hand run `module:clear` (or `module:cache` again). `module:cache` follows the same rules as `config:cache`: run it on deploy.

### Autoloading modules

`modules.autoload.mode`:

| Mode       | Behaviour |
|------------|-----------|
| `auto`     | Composer first; a built-in PSR-4 loader answers only for classes Composer does not know. A new module works without `composer dump-autoload`. (default) |
| `runtime`  | The built-in PSR-4 loader first. |
| `composer` | Composer only, through `wikimedia/composer-merge-plugin`. |

For the fastest production setup use `composer` mode with an optimised classmap:

```bash
composer require wikimedia/composer-merge-plugin
```

```json
"extra": {
    "merge-plugin": {
        "include": [
            "lareon/steward/composer.json",
            "lareon/modules/*/composer.json"
        ]
    }
}
```

```bash
composer dump-autoload -o
```

During development keep `auto`.

To measure the effect, time the boot of your application (for example with `hyperfine 'php artisan about'` or Telescope/Debugbar timings) with and without `module:cache`.

## Customising

- **Stubs:** publish them with `php artisan vendor:publish --tag=modules-stubs` into `stubs/modules/make` and `stubs/modules/module`. A file there overrides the package stub with the same relative path; stubs you do not copy keep using the package version.
- **Config of a module:** a module's `config/*.php` files are merged into the application config (`config.php` becomes `config('blog')`, `config/settings.php` becomes `config('blog.settings')`). Values defined by the application — for example in a published `config/blog.php` — win over the module's defaults.
- **Views and translations:** override them the Laravel way: `resources/views/vendor/{module}` and `lang/vendor/{module}`.
- **Replacing components:** the registry is bound to `Teksite\Module\Contract\ModuleRepository`.

## Testing

```bash
composer install
composer test        # PHPUnit on Orchestra Testbench
composer analyse     # Larastan
composer lint-check  # Pint
```

The GitHub Actions workflow runs the suite on PHP 8.2–8.4 with Laravel 11, 12 and 13.

## Credits

- [Sina Zangiband](https://github.com/teksite)

## License

This package is open-sourced under the [MIT License](LICENSE.md).
