# Changelog

All notable changes to `teksite/module` are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project follows [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

This section describes the changes of the 4.x branch compared with the last published release, `3.0.13`. It will become `4.0.0`. See [UPGRADE.md](UPGRADE.md) for how to adapt an existing project.

### Breaking changes

#### Requirements

- Laravel 12 and 13 are supported (`laravel/framework: ^12.0|^13.0`). Version 3 required Laravel 13. PHP stays at `^8.3`.
- `wikimedia/composer-merge-plugin` is no longer a dependency. It is only needed for the `composer` autoload mode (`modules.autoload.mode`); install it yourself if you use that mode. The default `auto` mode does not need it.
- The PHP extensions `ext-dom` and `ext-simplexml` are no longer required. `ext-mbstring` is now required.

#### Removed

- `Teksite\Module\Foundations\ApiFormRequest` was removed. Copy it into your application if you extend it.
- `Teksite\Module\Traits\Migration\ModuleMigrationTrait` was removed.
- The helper function `get_all_modules()` was removed. Use `get_modules()` (or `get_modules_bootstrap()`).
- The protected method `publishableViewPaths()` of the base module providers was removed.

#### Renamed

- `Module::registeredModules()` is now `Module::availableModules()`.
- The protected method `merge_config_from()` of the base module providers is now `mergeModuleConfigFrom()`.
- The helper `isStewardInstalled()` is deprecated in favour of `is_steward_installed()`.
- The Steward routes configuration is read with `config('module-hq')` instead of `config('modules.hq')`. A published `config/module-hq.php` keeps working. Its layout now also supports `steward.modules` (the old top-level `modules` key is still read) and `steward.broadcast`.

#### Behaviour

- `Module::enable()` and `Module::disable()` (and `module:enable`, `module:disable`, `module:delete`) enforce the `requires` list of `info.json` and throw `ModuleDependencyException` when a dependency is missing, disabled or still needed.
- The default `config/module-hq.php` no longer adds the `verified` middleware to the admin and panel routes, and the route name prefix of `panel/ajax.php` is `panel.ajax.` (it was `admin.ajax.`). A config you already published is not affected.
- The configuration of a module is merged **under** the application config: values defined by the application (for example in a published `config/blog.php`) now win over the module defaults. In 3.x the module values replaced the existing ones.
- Nested config files of a module are published to `config/{module}/{file}.php` (3.x wrote them to `config/{file}.php`).
- Views and translations are overridden the Laravel way: `resources/views/vendor/{module}` and `lang/vendor/{module}`. The 3.x locations `resources/views/modules/{module}` and `resources/lang/modules/{module}` are no longer read.
- `modulePath('Steward')`, `Module::stewardPath()` and `Module::modulePath('Steward')` no longer throw an exception when Steward is not installed.
- `Teksite\Module\Services\ModuleServices` is a `readonly` class that receives the registry from the container. Creating it with `new ModuleServices()` is no longer possible.
- Generators validate their input: names must be valid PHP identifiers (sub-directories are allowed), `..`, absolute paths and reserved words are rejected, and `module:make-migration` only accepts names made of letters, digits, `_` and `-` and a plain table name in `--table` and `--create`.
- `--force` now also applies to the view and markdown templates created next to a class (`module:make-mail`, `module:make-notification`, `module:make-component`). Without it an existing template is kept and a warning is printed.
- `module:make-component` writes the view to `views/components/` (it used `views/component/`, which the generated class could not find). Move the views of components created with 3.x.
- `module:migrate-reset` ignores `--step` (it always rolls back every migration of the module) and prints a warning.

### Added

- **Module registry.** One validated source of truth (`bootstrap/modules.php`) behind the `Teksite\Module\Contract\ModuleRepository` contract, with typed definitions (`ModuleType` enum), atomic writes and clear exceptions: `InvalidManifestException`, `InvalidModuleNameException`, `ModuleDependencyException`, `UnsafePathException`.
- **Compiled manifest.** `module:cache` and `module:clear` write and remove `bootstrap/cache/modules.php`; both are hooked into `php artisan optimize` and `optimize:clear`.
- **Dependencies.** Modules can declare `requires` in `info.json`. The package detects missing and circular dependencies and keeps the registry in dependency order.
- **Autoload modes.** `modules.autoload.mode` can be `auto` (default), `runtime` or `composer`. In `auto` a new module works without `composer dump-autoload`.
- **Events.** `ModuleRegistered`, `ModuleUnregistered`, `ModuleEnabled` and `ModuleDisabled` are dispatched after the registry changes.
- **Livewire.** Components of modules and Steward are discovered and registered (`<livewire:blog::post.create />`) on Livewire 3 and 4, with the `modules.livewire` configuration. New generators: `module:livewire`, `module:livewire-form`, `module:livewire-attribute`, `module:livewire-layout`.
- **New commands:** `module:cache`, `module:clear`, `module:destroy:steward`, `module:make-repository`, `module:make-route-channel` (when Steward is installed) and `module:migrate-rollback`, which existed in 3.x but was not registered.
- **Publish tags:** `modules-config` and `modules-stubs`, besides `modules` and `module-hq`. The stubs can be overridden by publishing them to `stubs/modules/make` and `stubs/modules/module`.
- **Configuration:** `boot_disabled_modules`, `autoload.mode` and `livewire.*`.
- **Helper functions:** `module_registry()`, `module_manifest_cache_path()`, `reset_modules_cache()`, `modules_setting()`, `module_php_files()`, `livewire_major_version()`, `module_livewire_paths()` and `is_steward_installed()`.
- **Quality tooling:** a PHPUnit suite on Orchestra Testbench, Larastan (PHPStan) and Pint, and GitHub Actions workflows (PHP 8.3–8.5 with Laravel 12 and 13 on Linux, a Windows run and a run on the lowest allowed versions).
- `CHANGELOG.md` and a rewritten `README.md`.

### Changed

- The registry is read once per request, or from the compiled manifest, instead of being required again on every call.
- `boot_all_modules` is replaced by `boot_disabled_modules` (default `false`: only enabled modules are registered, as before). The old key is still honoured when the new one is absent.
- `registration_modules_file` is no longer written with `base_path()` in the default config, so the path follows the application when its base path changes (for example in `config:cache` with symlinked releases). The key and `cache_file` are still read when you set them.
- Modules are registered in dependency order.
- `module:scan` reads provider files statically and never executes module code.
- `module:delete` refuses symlinked directories and refuses to remove a module that another enabled module requires.
- Generators report expected errors (missing `composer.json`, unknown stub, invalid option) as a clean error message with a failure exit code instead of a stack trace.
- Commands are registered only when the application runs in the console.
- The delete command class `DeleteMakeCommand` is now `ModuleDeleteCommand`.

### Fixed

- The `views` setting (`modules.module.views`, `modules.steward.views`) is honoured. The 3.x code read a key named `view` that the config file does not define; both are accepted.
- `module:make-component` creates the view where the generated class looks for it (see Breaking changes).

### Security

- Names, paths and namespaces that end up in the file system or in generated code are validated; paths with `..`, absolute paths and symbolic links below the module root are refused, and nothing is overwritten without `--force`.
- Registry and manifest files are validated before use and are written atomically.

## [3.0.13] - 2026-07-25

### Fixed

- The trash controller generator.

## [3.0.12] - 2026-06-06

### Fixed

- The namespace used to load the translation files of modules.

## [3.0.11] - 2026-05-24

### Fixed

- An issue in `module:db-seed`.

## [3.0.9] - 2026-05-20

### Added

- More helper functions.

### Changed

- Code cleanup.

## [3.0.8] - 2026-05-17

### Fixed

- The order of the modules when migration files are rolled back (it is now reversed).

## [3.0.7] - 2026-05-17

### Added

- The migration commands check whether a module that is missing from the registry is Steward.

## [3.0.0] - 2026-05-12

### Added

- Support for Laravel 13.

### Changed

- The package was refactored and restyled.
- The package was merged with `teksite/lareon`.

## [2.0.4] - 2025-12-16

### Fixed

- A minor bug.

## [2.0.2] - 2025-07-03

### Fixed

- Several bugs.

## [2.0.1] - 2025-05-05

### Added

- The enable and disable commands.

## [2.0.0] - 2025-05-05

### Added

- Support for Laravel 12.

## [0.1.0] - 2025-02-03

### Added

- Compatibility with [teksite/lareon](https://github.com/teksite/lareon).

### Fixed

- Several bugs.

## [0.0.4] - 2025-02-02

### Added

- A package to create modules for Laravel, compatible with Lareon.

[Unreleased]: https://github.com/teksite/module/compare/3.0.13...dev-v4
[3.0.13]: https://github.com/teksite/module/releases/tag/3.0.13
[3.0.12]: https://github.com/teksite/module/releases/tag/3.0.12
[3.0.11]: https://github.com/teksite/module/releases/tag/3.0.11
[3.0.9]: https://github.com/teksite/module/releases/tag/3.0.9
[3.0.8]: https://github.com/teksite/module/releases/tag/3.0.8
[3.0.7]: https://github.com/teksite/module/releases/tag/3.0.7
[3.0.0]: https://github.com/teksite/module/releases/tag/3.0.0
[2.0.4]: https://github.com/teksite/module/releases/tag/2.0.4
[2.0.2]: https://github.com/teksite/module/releases/tag/2.0.2
[2.0.1]: https://github.com/teksite/module/releases/tag/2.0.1
[2.0.0]: https://github.com/teksite/module/releases/tag/2.0.0
[0.1.0]: https://github.com/teksite/module/releases/tag/v0.1.0
[0.0.4]: https://github.com/teksite/module/releases/tag/v0.0.4
