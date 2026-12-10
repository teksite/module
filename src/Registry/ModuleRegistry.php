<?php

namespace Teksite\Module\Registry;

use Exception;
use Illuminate\Contracts\Events\Dispatcher;
use Teksite\Module\Contract\ModuleRepository;
use Teksite\Module\Enums\ModuleType;
use Teksite\Module\Events\ModuleDisabled;
use Teksite\Module\Events\ModuleEnabled;
use Teksite\Module\Events\ModuleRegistered;
use Teksite\Module\Events\ModuleUnregistered;
use Teksite\Module\Exception\InvalidManifestException;
use Teksite\Module\Exception\ModuleDependencyException;
use Teksite\Module\Exception\ModuleNotFoundException;

/**
 * Reads the installed modules (from the compiled manifest when it exists,
 * otherwise from the registry file) and is the only writer of both files.
 *
 * The state is read-only after it has been loaded, so a long-lived worker
 * (Octane) can share it between requests safely; every write flushes it.
 */
final class ModuleRegistry implements ModuleRepository
{
    /**
     * @var array<string, ModuleDefinition>|null
     */
    private ?array $definitions = null;

    private ?bool $stewardInstalled = null;

    public function __construct(
        private readonly RegistryFile $file,
        private readonly ManifestCache $cache,
        private readonly ModuleManifestCompiler $compiler,
        private readonly ModuleInfoReader $info,
        private readonly Dispatcher $events,
    ) {}

    public function all(): array
    {
        return $this->definitions ??= $this->load();
    }

    public function enabled(): array
    {
        return array_filter($this->all(), static fn (ModuleDefinition $definition): bool => $definition->active);
    }

    public function find(string $name): ?ModuleDefinition
    {
        return $this->all()[$name] ?? null;
    }

    public function has(string $name): bool
    {
        return isset($this->all()[$name]);
    }

    public function isEnabled(string $name): ?bool
    {
        return $this->find($name)?->active;
    }

    public function isStewardInstalled(): bool
    {
        return $this->stewardInstalled ??= config('modules.steward.enable', true) && is_dir(steward_path());
    }

    /**
     * The registry in the legacy array shape used by get_modules().
     *
     * @return array<string, array{provider: string, active: bool, type: string}>
     */
    public function raw(): array
    {
        return array_map(static fn (ModuleDefinition $definition): array => $definition->toRegistryEntry(), $this->all());
    }

    /**
     * Forget everything that was loaded; the next read goes back to disk.
     */
    public function flush(): void
    {
        $this->definitions = null;
        $this->stewardInstalled = null;
    }

    public function registryFile(): RegistryFile
    {
        return $this->file;
    }

    public function manifestCache(): ManifestCache
    {
        return $this->cache;
    }

    /**
     * Validate the whole registry and write the compiled manifest.
     *
     * @return array<string, mixed> the compiled manifest
     *
     * @throws InvalidManifestException
     * @throws ModuleDependencyException|Exception
     */
    public function compile(): array
    {
        $manifest = $this->compiler->compile($this->file->read());

        $this->cache->write($manifest);
        $this->flush();

        return $manifest;
    }

    public function clearCompiled(): void
    {
        $this->cache->forget();
        $this->flush();
    }

    public function register(string $name, string $provider, ModuleType $type, bool $active = true): void
    {
        $registry = $this->file->read();

        $registry[$name] = (new ModuleDefinition($name, $provider, $active, $type))->toRegistryEntry();

        $this->persist($registry);

        $this->events->dispatch(new ModuleRegistered($name));
    }

    /**
     * @throws ModuleNotFoundException
     * @throws ModuleDependencyException when another enabled module requires it
     */
    public function unregister(string $name): void
    {
        $registry = $this->file->read();

        if (! isset($registry[$name])) {
            throw new ModuleNotFoundException("The module [{$name}] is not registered.");
        }

        $this->assertNotRequired($name, $registry);

        unset($registry[$name]);

        $this->persist($registry);

        $this->events->dispatch(new ModuleUnregistered($name));
    }

    /**
     * @throws ModuleNotFoundException
     * @throws ModuleDependencyException
     * @throws InvalidManifestException
     */
    public function setActive(string $name, bool $active): void
    {
        $registry = $this->file->read();

        if (! isset($registry[$name])) {
            throw new ModuleNotFoundException("The module [{$name}] is not registered or installed.");
        }

        if (($registry[$name]['active'] ?? false) === $active) {
            return;
        }

        if ($active) {
            $this->assertRequirementsEnabled($name, $registry);
        } else {
            $this->assertNotRequired($name, $registry);
        }

        $registry[$name]['active'] = $active;

        $this->persist($registry);

        $this->events->dispatch($active ? new ModuleEnabled($name) : new ModuleDisabled($name));
    }

    /**
     * Enabled modules that require the given module.
     *
     * @param  array<string, array<string, mixed>>|null  $registry
     * @return list<string>
     */
    public function dependantsOf(string $name, ?array $registry = null): array
    {
        $registry ??= $this->file->read();
        $dependants = [];

        foreach ($registry as $other => $entry) {
            $other = (string) $other;

            if ($other === $name || ($entry['active'] ?? false) !== true) {
                continue;
            }

            if (in_array($name, $this->safeRequires($other), true)) {
                $dependants[] = $other;
            }
        }

        return $dependants;
    }

    /**
     * @param  array<string, array<string, mixed>>  $registry
     */
    private function assertRequirementsEnabled(string $name, array $registry): void
    {
        foreach ($this->info->requires($name) as $dependency) {
            if (! isset($registry[$dependency])) {
                throw ModuleDependencyException::notInstalled($name, $dependency);
            }

            if (($registry[$dependency]['active'] ?? false) !== true) {
                throw ModuleDependencyException::disabled($name, $dependency);
            }
        }
    }

    /**
     * @param  array<string, array<string, mixed>>  $registry
     */
    private function assertNotRequired(string $name, array $registry): void
    {
        $dependants = $this->dependantsOf($name, $registry);

        if ($dependants !== []) {
            throw ModuleDependencyException::requiredBy($name, $dependants);
        }
    }

    /**
     * @return list<string>
     *
     * @throws Exception
     */
    private function safeRequires(string $module): array
    {
        try {
            return $this->info->requires($module);
        } catch (InvalidManifestException) {
            return [];
        }
    }

    /**
     * Write the registry in load order and drop the compiled manifest.
     *
     * @param  array<string, array<string, mixed>>  $registry
     */
    private function persist(array $registry): void
    {
        $this->file->write($this->ordered($registry));
        $this->cache->forget();
        $this->flush();
    }

    /**
     * Keep the file itself dependency-sorted so the order is right even
     * without a compiled manifest. Best effort: an invalid manifest or a
     * circular dependency must not block lifecycle commands, "module:cache"
     * reports those problems.
     *
     * @param  array<string, array<string, mixed>>  $registry
     * @return array<string, array<string, mixed>>
     */
    private function ordered(array $registry): array
    {
        try {
            $order = $this->compiler->order($registry);
        } catch (InvalidManifestException|ModuleDependencyException) {
            return $registry;
        }

        $sorted = [];

        foreach ($order as $name) {
            $sorted[$name] = $registry[$name];
        }

        return $sorted;
    }

    /**
     * @return array<string, ModuleDefinition>
     */
    private function load(): array
    {
        $manifest = $this->cache->load();

        if ($manifest !== null) {
            $this->stewardInstalled ??= (bool) ($manifest['steward'] ?? false);

            $definitions = [];

            foreach ($manifest['modules'] as $name => $data) {
                if (is_array($data)) {
                    $definitions[(string) $name] = ModuleDefinition::fromCompiled((string) $name, $data);
                }
            }

            return $definitions;
        }

        $definitions = [];

        foreach ($this->file->read() as $name => $entry) {
            $definitions[(string) $name] = ModuleDefinition::fromRegistryEntry((string) $name, $entry);
        }

        return $definitions;
    }
}
