<?php

namespace Teksite\Module\Services;

use Exception;
use Teksite\Module\Exception\InvalidManifestException;
use Teksite\Module\Exception\ModuleDependencyException;
use Teksite\Module\Exception\ModuleNotFoundException;
use Teksite\Module\Registry\ModuleInfoReader;
use Teksite\Module\Registry\ModuleRegistry;

readonly class ModuleServices
{

    public function __construct(private ModuleRegistry $registry, private ModuleInfoReader $infoReader) {}

    /**
     * @throws Exception
     */
    public function modulePath(?string $moduleName = null, ?string $path = null, bool $absolute = true): string
    {
        return (string)modulePath((string)$moduleName, $path, $absolute);
    }

    /**
     * @throws Exception
     */
    public function stewardPath(?string $path = null, bool $absolute = true): string
    {
        return modulePath('Steward', $path, $absolute);
    }

    /**
     * @throws Exception
     */
    public function moduleNamespace(?string $moduleName = null): string
    {
        return module_namespace($moduleName);
    }

    public function stewardNamespace(): string
    {
        return steward_namespace();
    }

    /**
     * get all modules in bootstrap modules file
     *
     * @return array|string[]
     */
    public function all(bool $steward = false): array
    {
        $modules = array_keys($this->registry->all());

        return ($steward && $this->isStewardInstalled()) ? array_merge($modules, ['Steward']) : $modules;
    }

    /**
     * @return array<string, array{provider: string, active: bool, type: string}>
     */
    public function availableModules(): array
    {
        return $this->registry->raw();
    }

    public function isRegistered(string $moduleName): bool
    {
        return $this->registry->has($moduleName);
    }

    /**
     * @return array<string, array{provider: string, active: bool, type: string}>|list<string>
     */
    public function enables(bool $onlyName = false): array
    {
        return get_enabled_modules($onlyName);
    }

    /**
     * @return array<string, array{provider: string, active: bool, type: string}>|list<string>
     */
    public function disables(bool $onlyName = false): array
    {
        return get_disabled_modules($onlyName);
    }

    /**
     * @return bool|null null when the module is not registered
     */
    public function isEnabled(string $moduleName): null|bool
    {
        return $this->registry->isEnabled($moduleName);
    }

    /**
     * @return bool|null null when the module is not registered
     */
    public function isDisable(string $moduleName): null|bool
    {
        $enabled = $this->registry->isEnabled($moduleName);
        return $enabled === null ? null : !$enabled;
    }

    public function exists(string $moduleName): bool
    {
        return $this->registry->has($moduleName);
    }


    public function getType(string $moduleName): ?string
    {
        return $this->registry->find($moduleName)?->type->value;
    }


    /**
     * @param string|array<int, string> $key
     *
     * @throws InvalidManifestException
     */
    public function info(string $moduleName, string|array $key = ['*']): mixed
    {
        $key = is_array($key) ? $key : [$key];

        $info = $this->infoReader->info($moduleName);

        if ($info !== []) {
            $info['isEnabled'] = $this->isEnabled($moduleName);
            $info['type'] = $this->getType($moduleName);
        }
        if (in_array('*', $key, true)) return $info;
        return array_intersect_key($info, array_flip($key));
    }

    /**
     * @throws ModuleNotFoundException
     * @throws ModuleDependencyException|Exception when a required module is missing or disabled
     */
    public function enable($moduleName): int
    {
        $this->registry->setActive($moduleName, true);
        return 1;
    }


    /**
     * @throws ModuleNotFoundException
     * @throws ModuleDependencyException when an enabled module requires it
     */
    public function disable($moduleName): int
    {
        $this->registry->setActive($moduleName, false);
        return 0;
    }

    /**
     * @return bool
     */
    public function isStewardInstalled(): bool
    {
        return $this->registry->isStewardInstalled();
    }

}
