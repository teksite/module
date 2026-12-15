# Upgrade Guide

## Upgrading from 3.x to 4.0

Version 4 keeps the file layout of your modules and the format of `bootstrap/modules.php`, so most applications need a few small changes. Read the list below once; items are sorted by how likely they are to affect you. The full list of changes is in [CHANGELOG.md](CHANGELOG.md).

This guide covers 3.x to 4.0 only. If you come from 2.x, 3.0.0 merged the package with `teksite/lareon`; read its [release notes](https://github.com/teksite/module/releases/tag/3.0.0) first.

### Checklist

1. Make sure the project runs Laravel 12 or 13 on PHP 8.3 or newer.
2. Back up `bootstrap/modules.php` and commit your work.
3. Update the package:

   ```bash
   composer require teksite/module:^4.0
   ```

   To try a pre-release use `composer require teksite/module:^4.0@beta` (or `@rc`).

4. If you use the `composer` autoload mode, install the merge plugin yourself (see [item 1](#1-the-composer-merge-plugin-is-no-longer-installed)).
5. Work through the items below.
6. Rebuild the caches and check the result:

   ```bash
   php artisan config:clear
   php artisan view:clear
   php artisan module:clear
   php artisan module:cache      # validates the registry, every info.json and the dependencies
   ```

7. Run your test suite, and add `php artisan module:cache` (or `php artisan optimize`) to your deploy script.

To go back, run `composer require teksite/module:^3.0`, delete `bootstrap/cache/modules.php` and restore your backup. The registry file format did not change, so 3.x reads it as before.

---

## High impact

### 1. The Composer merge plugin is no longer installed

`wikimedia/composer-merge-plugin` was a dependency of 3.x. It is now optional and only used by the `composer` autoload mode. The default mode (`auto`) needs nothing: a new module works without `composer dump-autoload`.

If you use `modules.autoload.mode = composer` (or want the fastest production setup), install the plugin and keep the `extra` section:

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

The extensions `ext-dom` and `ext-simplexml` are no longer required, and `ext-mbstring` is.

### 2. Views and translations are overridden the Laravel way

| | 3.x | 4.x |
|---|---|---|
| Views | `resources/views/modules/{module}` | `resources/views/vendor/{module}` |
| Translations | `resources/lang/modules/{module}` | `lang/vendor/{module}` |

`{module}` is the lower-case module name, for example `blog`. If you overrode a module's views or translations, move the directories:

```bash
mkdir -p resources/views/vendor lang/vendor
mv resources/views/modules/blog resources/views/vendor/blog
mv resources/lang/modules/blog lang/vendor/blog
```

The old locations are not read any more, so the module's own views are shown until you move yours.

### 3. Module config no longer overrides the application config

In 3.x the values of a module's `config/*.php` replaced values that were already in the application config. In 4.x they are merged **under** them, like Laravel's `mergeConfigFrom()`: values you define in a published `config/blog.php` (or set at runtime) win over the module's defaults.

```php
// lareon/modules/Blog/config/config.php
return ['per_page' => 15];

// config/blog.php (published by the application)
return ['per_page' => 50];

config('blog.per_page'); // 3.x: 15   4.x: 50
```

If your application relied on a module value overriding an application value, move that value into the application config. Nested module config files are now published to `config/{module}/{file}.php` (for example `config/blog/settings.php`) and read as `config('blog.settings')`. In 3.x they were published to `config/{file}.php`.

### 4. Steward configuration: `config('module-hq')`

The routes and broadcast channels of Steward are read with `config('module-hq')`. 3.x merged the file into `modules.hq`.

```php
// 3.x
config('modules.hq');

// 4.x
config('module-hq');
```

A published `config/module-hq.php` keeps working. The layout also accepts `steward.modules` and `steward.broadcast`; the old top-level `modules` key is still read.

Two defaults changed. They only matter if you did **not** publish the file:

- The default admin and panel route files no longer carry the `verified` middleware. If you rely on it, publish the config (`php artisan vendor:publish --tag=module-hq`) and add `'verified'` to the `middleware` list of those entries.
- The route names of `panel/ajax.php` now start with `panel.ajax.` (they were `admin.ajax.`). Update `route('admin.ajax....')` calls.

### 5. Facade and helper renames

```php
// 3.x
Module::registeredModules();
get_all_modules();
isStewardInstalled();

// 4.x
Module::availableModules();
get_modules();            // or get_modules_bootstrap()
is_steward_installed();   // isStewardInstalled() still works but is deprecated
```

`Teksite\Module\Services\ModuleServices` is now a `readonly` class that receives the registry from the container. Use the facade or resolve it from the container; `new ModuleServices()` no longer works.

```php
use Teksite\Module\Facade\Module;
use Teksite\Module\Services\ModuleServices;

Module::availableModules();
app(ModuleServices::class)->availableModules();
```

### 6. Enabling and disabling respect dependencies

A module can declare the modules it needs in its `info.json`:

```json
{
    "requires": ["Blog"]
}
```

`Module::enable()`, `Module::disable()` and the commands `module:enable`, `module:disable` and `module:delete` now enforce it. They throw `Teksite\Module\Exception\ModuleDependencyException` when a required module is missing or disabled, or when an enabled module still needs the one you are disabling or deleting.

```php
use Teksite\Module\Exception\ModuleDependencyException;

try {
    Module::disable('Blog');
} catch (ModuleDependencyException $exception) {
    // report $exception->getMessage() to the user, or disable the dependent modules first
}
```

Modules without a `requires` list behave as before.

---

## Medium impact

### 7. Removed classes

**`Teksite\Module\Foundations\ApiFormRequest`.** If your requests extend it, copy it into your application and extend your copy:

```php
<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class ApiFormRequest extends FormRequest
{
    public function failedValidation(Validator $validator)
    {
        $exception = $validator->getException();
        $exc = (new $exception($validator))->errorBag($this->errorBag);

        throw new HttpResponseException(response()->json([
            'message' => $exc->getMessage(),
            'errors' => $exc->errors(),
            'status' => 422,
            'data' => [],
        ], 422));
    }

    public function failedAuthorization()
    {
        throw new HttpResponseException(response()->json([
            'messages' => trans("Forbidden You don't have permission"),
            'errors' => ['auth' => "Forbidden You don't have permission"],
            'status' => 403,
            'data' => [],
        ], 403));
    }
}
```

The 3.x class also imported `Teksite\Lareon\Enums\ResponseType`, which does not exist in this package and was never used; the copy above does not need it.

**`Teksite\Module\Traits\Migration\ModuleMigrationTrait`.** It was a helper of the old migration commands (it calls `$this->warn()` and `$this->getModules()`), so it cannot be used outside a command. The migration commands are now built on `BasicMigrator`; if you copied the trait into your own code, keep your copy.

**`get_all_modules()`.** Use `get_modules()` (see item 5).

### 8. Changes for modules that extend the base providers

If a module provider overrides or calls these protected methods of `BaseModuleServiceProvider`, update it:

```php
// 3.x
$this->merge_config_from($path, 'blog.settings');
$this->publishableViewPaths();

// 4.x
$this->mergeModuleConfigFrom($path, 'blog.settings');   // same arguments, new precedence (item 3)
// publishableViewPaths() was removed: views are published to resources/views/vendor/{module}
```

Providers that only extend the base classes and set `$type` need no change.

### 9. The registry entries are stricter

`bootstrap/modules.php` keeps its format, but the entries are validated:

- `active` must be a real boolean. A value such as `1` or `"true"` is read as disabled.
- `type` must be `self` or `steward`. A legacy or unknown value (for example `lareon`) is read as `self`, and `php artisan module:cache` stops with `InvalidManifestException`. Replace it with `steward` for a module managed by Steward, otherwise with `self`.

```php
return [
    'Blog' => [
        'provider' => 'Lareon\\Modules\\Blog\\App\\Providers\\BlogServiceProvider',
        'active'   => true,
        'type'     => 'self',
    ],
];
```

Run `php artisan module:cache` after the update: it reports invalid entries, missing or circular dependencies and invalid `info.json` files.

### 10. `module:make-component` writes the view to `components/`

The generated class renders `<module>::components.<name>`, but 3.x created the view in `views/component/` (singular), so it was never found. New components are correct. Move the views of components you created with 3.x:

```bash
mv lareon/modules/Blog/resources/views/component lareon/modules/Blog/resources/views/components
```

---

## Low impact

### 11. Generators are stricter

- Names must be valid PHP identifiers (a name may contain sub-directories). `..`, absolute paths, hidden segments, symbolic links below the module and reserved words are rejected.
- `--force` now also covers the view or markdown template that `module:make-mail`, `module:make-notification` and `module:make-component` create next to the class. Without `--force` an existing template is kept and a warning is printed.
- `module:make-migration` only accepts names made of letters, digits, `_` and `-`, and a plain table name (letters, digits, `_` and `.`) in `--table` and `--create`.
- Expected errors (a missing `composer.json`, an unknown stub, an invalid option) are reported as a message with a failure exit code instead of a stack trace.

### 12. `module:migrate-reset` ignores `--step`

`module:migrate-reset` always rolls back every migration of the module, like Laravel's `migrate:reset`. `--step` is accepted but ignored and a warning is printed. Use `module:migrate-rollback --step=N` to roll back in steps. This command was not registered in 3.x.

### 13. Steward path helpers do not throw

`Module::modulePath('Steward')`, `Module::stewardPath()` and `modulePath('Steward')` no longer throw an exception when Steward is not installed. Check `Module::isStewardInstalled()` (or `is_steward_installed()`) if you need that.

### 14. Configuration keys

- `boot_all_modules` is replaced by `boot_disabled_modules` (default `false`: only enabled modules are registered, as before). The old key is still honoured when the new one is absent. In the old file, `1` meant "only enabled modules" although the comment said the opposite.
- `registration_modules_file` is no longer part of the published config. The registry is still `bootstrap/modules.php` and the compiled manifest `bootstrap/cache/modules.php`. If you set `registration_modules_file` or `cache_file` yourself, they are still read.
- The `modules.module.views` and `modules.steward.views` settings are now honoured. 3.x read a key named `view`; both spellings work.

---

## New in 4.0 (nothing to change)

- `module:cache` and `module:clear`, run by `php artisan optimize` and `optimize:clear`.
- `module:migrate-rollback`, `module:destroy:steward`, `module:make-repository` and, when Steward is installed, `module:make-route-channel`.
- Livewire support: `module:livewire`, `module:livewire-form`, `module:livewire-attribute` and `module:livewire-layout`, and automatic registration of module components.
- Lifecycle events: `ModuleRegistered`, `ModuleUnregistered`, `ModuleEnabled` and `ModuleDisabled`.
- Autoload modes: `auto` (default), `runtime` and `composer`.

See the [README](README.md) for details.
