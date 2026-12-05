<?php

namespace Teksite\Module\Facade;

use Illuminate\Support\Facades\Facade;

/**
 * @method static string modulePath(?string $moduleName = null, ?string $path = null, bool $absolute = true)
 * @method static string stewardPath(?string $path = null, bool $absolute = true)
 * @method static string moduleNamespace(?string $moduleName = null)
 * @method static string stewardNamespace()
 * @method static array all(bool $steward = false)
 * @method static array availableModules()
 * @method static bool isRegistered(string $moduleName)
 * @method static array enables(bool $onlyName = false)
 * @method static array disables(bool $onlyName = false)
 * @method static bool|null isEnabled(string $moduleName)
 * @method static bool|null isDisable(string $moduleName)
 * @method static bool exists(string $moduleName)
 * @method static string|null getType(string $moduleName)
 * @method static mixed info(string $moduleName, string|array $key = ['*'])
 * @method static int enable(string $moduleName)
 * @method static int disable(string $moduleName)
 * @method static bool isStewardInstalled()
 *
 * @see ModuleServices
 */

class Module extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return 'Module';
    }

}
