# Modular Laravel Package

A Laravel package that brings modularity to your applications. It lets you organise your code into self-contained modules — each with its own controllers, models, views, routes, migrations, config, translations, Livewire components and service providers. The Artisan commands mirror Laravel's native ones, prefixed with `module:`.

## Table of Contents

- [About](#about)
- [Requirements and compatibility](#requirements-and-compatibility)
- [Installation](#installation)
- [Usage](#usage)
    - [Creating a module](#creating-a-module)
    - [Generator commands](#generator-commands)
    - [Livewire](#livewire)
    - [Migrations and seeders](#migrations-and-seeders)
    - [Module lifecycle](#module-lifecycle)
    - [Dependencies between modules](#dependencies-between-modules)
    - [Load order](#load-order)
    - [Module type: self or steward](#module-type-self-or-steward)
    - [Working with modules from code](#working-with-modules-from-code)
- [Performance and deployment](#performance-and-deployment)
    - [Compiled manifest](#compiled-manifest)
    - [Autoloading modules](#autoloading-modules)
- [Configuration reference](#configuration-reference)
- [Customising](#customising)
- [Safety](#safety)
- [Upgrading from 3.x](#upgrading-from-3x)
- [Testing and contributing](#testing-and-contributing)
- [Author](#author)
- [Credits](#credits)
- [License](#license)
- [Support](#support)

## About

`teksite/module` stores modules in `lareon/modules`, each one a small Laravel-like application. Since version 3 the package includes the former `teksite/lareon`: **Steward** is an optional module that loads part of the resources (for example routes) of the modules that are not fully independent.

- **self** modules are fully independent: they register and control all of their own resources.
- **steward** modules are managed by Steward.

## Requirements and compatibility

- PHP 8.3 or newer
- Laravel 12 or 13
- PHP extensions `json` and `mbstring`

| Laravel Version | Package Version |
|-----------------|-----------------|
| 11.x            | ^1.0            |
| 12.x            | ^2.0 or ^4.0    |
| 13.x            | ^3.0 or ^4.0    |

Version 4 supports Laravel 12 and 13 in one release.

## Installation

### Step 1: Install via Composer

```bash
composer require teksite/module
```

The package registers itself through Laravel's package discovery. You do not need to edit `composer.json` or register the service provider by hand.

### Step 2: Publish the configuration (optional)

```bash
php artisan vendor:publish --provider="Teksite\Module\ModuleServiceProvider"
```

Available tags: `modules` (everything), `modules-config`, `module-hq`, `modules-stubs`.

- `modules.php` – general behaviour of the package
- `module-hq.php` – routes and broadcast channels of Steward and of the modules it manages (read with `config('module-hq')`)

### Step 3: Install Steward (optional but recommended)

```bash
php artisan module:steward
```

Without Steward every module has to manage itself.

### Step 4: Autoloading

By default (`modules.autoload.mode` = `auto`) nothing else is needed: the package resolves module classes itself when Composer does not know them. See [Autoloading modules](#autoloading-modules) for the faster production setup. The plugin `wikimedia/composer-merge-plugin` is only needed for the `composer` mode.

## Usage

### Creating a module

```bash
php artisan module:make Example
php artisan module:make Example --steward   # managed by Steward
```

Module names contain letters only and cannot be `Steward` or `Lareon` (in any letter case). The command refuses to overwrite an existing directory or registry entry, creates the module and registers it in `bootstrap/modules.php`.

A new module looks like this:

```text
lareon/modules/Example
├── app
│   ├── Http/Controllers
│   ├── Models
│   └── Providers
├── config
├── database
│   ├── factories
│   ├── migrations
│   └── seeders
├── lang
├── resources
│   ├── css
│   ├── js
│   └── views
├── routes
├── tests
│   ├── Feature
│   └── Unit
├── composer.json
└── info.json
```

### Generator commands

Generator commands take the name of the file first and the module second:

```bash
php artisan module:make-controller ExampleController ExampleModule --resource
php artisan module:make-model ExampleModel ExampleModule -a
php artisan module:make-middleware ExampleMiddleware ExampleModule
```

Run `php artisan list module` to see every command. The package covers the usual Laravel generators (attribute, cast, channel, class, command, component, component-view, config, controller, enum, event, exception, factory, interface, job, job-middleware, listener, logic, mail, middleware, migration, model, notification, observer, policy, provider, repository, request, resource, rule, scope, seeder, test, trait, view and trash-controller). `module:make-route-channel` is available when Steward is installed and the broadcasting package is installed.

- Use `Steward` as the module name to create files inside Steward.
- A name may contain sub-directories (`Admin/UserController`). `..`, absolute paths and names that are not valid PHP identifiers are rejected.
- A file that already exists is never overwritten unless you pass `--force`. This also applies to the view or markdown template that `module:make-mail`, `module:make-notification` and `module:make-component` create next to the class.
- Stubs can be customised, see [Customising](#customising).

### Livewire

When Livewire is installed, the components of a module are discovered and registered under the module name:

```blade
<livewire:blog::post.create />
```

```bash
php artisan module:livewire Post/Create Blog            # format from config, or sfc on Livewire 4 / class on Livewire 3
php artisan module:livewire Post/Create Blog --class    # class component (Livewire 3 and 4)
php artisan module:livewire Post/Create Blog --sfc      # single-file component (Livewire 4)
php artisan module:livewire Post/Create Blog --mfc --css --js --test
php artisan module:livewire Dashboard Blog --page       # full-page component in the "pages" directory

php artisan module:livewire-form PostForm Blog          # Livewire form object
php artisan module:livewire-attribute Slugged Blog      # custom Livewire attribute
php artisan module:livewire-layout app Blog             # layout for page components
```

- Names accept `post.create`, `Post/Create`, `Post\Create` and `PostCreate`.
- Options of `module:livewire`: `--class`, `--sfc`, `--mfc`, `--inline` (class components only), `--page`, `--css` and `--js` (multi-file only), `--test`, `--pest`, `--phpunit`, `--emoji[=true|false]` and `--force`.
- A layout created with `module:livewire-layout` lives in the module and is used as `<x-blog::layouts.app>` or `#[Layout('blog::components.layouts.app')]`.
- The component list is stored in the [compiled manifest](#compiled-manifest) when you run `module:cache`.
- Set `modules.livewire.enable` to `false` to turn the integration off. Nothing happens when Livewire is not installed.

### Migrations and seeders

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
- `module:migrate-reset` always rolls back every migration of the module and ignores `--step` (it prints a warning).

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

Registry writes are atomic. After a change is saved the package dispatches `ModuleRegistered`, `ModuleUnregistered`, `ModuleEnabled` and `ModuleDisabled` (namespace `Teksite\Module\Events`), so you can hook into the lifecycle with ordinary listeners.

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

Switching is safe as long as you do not override the internal methods of the base providers.

### Working with modules from code

The `Module` facade (`Teksite\Module\Facade\Module`) wraps the registry:

```php
use Teksite\Module\Facade\Module;

Module::all();                      // ['Blog', 'Page']  (pass true to include 'Steward')
Module::availableModules();         // the registry entries ['Blog' => ['provider' => ..., 'active' => true, 'type' => 'self']]
Module::isRegistered('Blog');
Module::isEnabled('Blog');          // true | false | null when the module is not registered
Module::enables();                  // enabled modules (pass true for names only)
Module::disables();
Module::getType('Blog');            // 'self' | 'steward' | null
Module::info('Blog');               // contents of info.json plus 'isEnabled' and 'type'
Module::enable('Blog');             // may throw ModuleDependencyException
Module::disable('Blog');            // may throw ModuleDependencyException
Module::modulePath('Blog', 'routes/web.php');
Module::moduleNamespace('Blog');
Module::isStewardInstalled();
```

Helper functions are also available: `module_path()`, `module_namespace()`, `module_view_path()`, `module_resource_path()`, `steward_path()`, `steward_namespace()`, `get_modules()`, `get_enabled_modules()`, `get_disabled_modules()`, `is_steward_installed()`, `module_registry()` and `module_livewire_paths()`.

The registry is bound to the contract `Teksite\Module\Contract\ModuleRepository`. Errors are reported with dedicated exceptions in `Teksite\Module\Exception` (`ModuleNotFoundException`, `ModuleDependencyException`, `InvalidManifestException`, `InvalidModuleNameException`, `StewardNotInstalledException`, `UnsafePathException`).

## Performance and deployment

### Compiled manifest

```bash
php artisan module:cache     # also run by "php artisan optimize"
php artisan module:clear     # also run by "php artisan optimize:clear"
```

`module:cache` validates every registry entry and manifest, checks dependencies, sorts the modules and writes `bootstrap/cache/modules.php`. With it, a request reads one file instead of inspecting modules; it also stores each module's PSR-4 map, config file list and Livewire components, so those are not scanned on every request.

Every change made through the package or its commands deletes the manifest automatically. Adding a config file to a module does not: run `module:cache` again (or `module:clear`) so the stored list is refreshed. After editing `bootstrap/modules.php` or an `info.json` by hand run `module:clear` (or `module:cache` again). `module:cache` follows the same rules as `config:cache`: run it on deploy.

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

## Configuration reference

`config/modules.php`:

| Key | Default | Meaning |
|-----|---------|---------|
| `main_path` | `lareon` | Directory (relative to the project) that holds the modules and Steward |
| `boot_disabled_modules` | `false` | `true` also registers the providers of disabled modules. Replaces the old `boot_all_modules` key, which is still honoured when the new key is absent |
| `autoload.mode` | `auto` | `auto`, `runtime` or `composer` (see above) |
| `livewire.enable` | `true` | Discover and register the Livewire components of modules |
| `livewire.directory` | `app/Livewire` | Class components, relative to the module |
| `livewire.views` | `resources/views/livewire` | Views of class components and single/multi-file components |
| `livewire.exclude` | `Forms`, `Attributes`, `Concerns`, `Traits`, `Contracts` | Directories of the class directory that hold no components |
| `livewire.make.type` | `null` | Default format of `module:livewire`: `sfc`, `mfc` or `class` |
| `livewire.make.emoji` | `false` | Prefix single/multi-file components with the lightning emoji |
| `module.directory` | `modules` | Directory of the modules inside `main_path` |
| `module.namespace` | `Lareon\Modules` | Root namespace of the modules |
| `module.lang_path`, `module.views`, `module.config_path`, `module.migration_path` | `lang`, `resources/views`, `config`, `database/migrations` | Where a module keeps those resources |
| `steward.enable` | `true` | Turn Steward support off completely |
| `steward.directory`, `steward.namespace`, `steward.lang_path`, `steward.views`, `steward.config_path`, `steward.migration_path` | see the file | The same settings for Steward |

Two optional keys are not in the published file but are honoured when you add them: `registration_modules_file` (default `bootstrap/modules.php`) and `cache_file` (default `bootstrap/cache/modules.php`). Do not call `base_path()` in a config file for them; leave the defaults unless you need to move the files.

`config/module-hq.php` lists the route files (`steward.routes`) and the broadcast channel files (`steward.broadcast`) that Steward loads, and the same lists for the modules it manages (`steward.modules.routes`, `steward.modules.broadcast`), each route file with its middleware, URL prefix and route-name prefix.

## Customising

- **Stubs:** publish them with `php artisan vendor:publish --tag=modules-stubs` into `stubs/modules/make` and `stubs/modules/module`. A file there overrides the package stub with the same relative path; stubs you do not copy keep using the package version.
- **Config of a module:** a module's `config/*.php` files are merged into the application config (`config.php` becomes `config('blog')`, `config/settings.php` becomes `config('blog.settings')`). Values defined by the application — for example in a published `config/blog.php` — win over the module's defaults. Publishing a module's nested config file writes it to `config/blog/settings.php`.
- **Views and translations:** override them the Laravel way: `resources/views/vendor/{module}` and `lang/vendor/{module}`.
- **Replacing components:** the registry is bound to `Teksite\Module\Contract\ModuleRepository`.

## Safety

The package writes files and deletes directories based on names you type, so it validates them first:

- Module names, file names and namespaces are checked before anything is written. A namespace read from a module's `composer.json` is validated before it is put into generated code.
- Paths that contain `..`, absolute paths, hidden segments and symbolic links below the module root are refused.
- Existing files are never overwritten without `--force`. Destructive commands ask for confirmation (`module:delete` accepts `--all` to skip it) and refuse symlinked directories.
- Registry and manifest writes are atomic, manifests are validated, and `module:scan` and the registry never execute module code to read it.

## Upgrading from 3.x

Version 4 requires Laravel 12 or 13 and has breaking changes in the facade, the helper functions, the config keys, the override paths for views and translations, and the removal of two classes. Follow the [upgrade guide](UPGRADE.md) step by step; the complete list of changes is in [CHANGELOG.md](CHANGELOG.md).

## Testing and contributing

```bash
composer install
composer test        # PHPUnit on Orchestra Testbench
composer analyse     # Larastan (PHPStan)
composer lint        # fix the code style with Pint
composer lint:check  # check the code style without changing files
```

The GitHub Actions workflow runs the suite on PHP 8.3–8.5 (and 8.6 as an informational run) with Laravel 12 and 13 on Linux, one run on Windows and one on the lowest allowed versions, and checks static analysis and the code style.

Contributions are welcome. Open an issue or a pull request on [GitHub](https://github.com/teksite/module).

## Author

**Sina Zangiband**

- Website: [teksite.net](https://teksite.net), [laratek.ir](https://laratek.ir), [laratek.net](https://laratek.net)
- Email: [sina.zangiband@gmail.com](mailto:sina.zangiband@gmail.com)

## Credits

- [Sina Zangiband](https://github.com/teksite)

## License

This package is open-sourced under the [MIT License](LICENSE.md).

## Support

For questions, issues or feature requests, please reach out via:

- **Website**: [teksite.net](https://teksite.net)
- **Email**: [sina.zangiband@gmail.com](mailto:sina.zangiband@gmail.com)
- **GitHub Issues**: [teksite/module](https://github.com/teksite/module/issues)
