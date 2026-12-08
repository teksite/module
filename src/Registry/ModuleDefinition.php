<?php

namespace Teksite\Module\Registry;

use Teksite\Module\Enums\ModuleType;

/**
 * One registered module, as the rest of the package sees it.
 */
final readonly class ModuleDefinition
{
    /**
     * @param list<string>          $requires    names of the modules that must be enabled first
     * @param array<string, list<string>> $psr4  namespace prefix => directories relative to the project root
     * @param list<string>|null     $configFiles config files relative to the module config directory,
     *                                           null when the list has not been compiled
     */
    public function __construct(
        public string $name,
        public string $provider,
        public bool $active,
        public ModuleType $type,
        public array $requires = [],
        public array $psr4 = [],
        public ?array $configFiles = null,
        public ?array $livewire = null,
    ) {
    }

    /**
     * @param array<string, mixed> $entry one entry of bootstrap/modules.php
     */
    public static function fromRegistryEntry(string $name, array $entry): self
    {
        return new self(
            name: $name,
            provider: is_string($entry['provider'] ?? null) ? $entry['provider'] : '',
            active: ($entry['active'] ?? false) === true,
            type: ModuleType::fromRegistryValue($entry['type'] ?? null),
        );
    }

    /**
     * @param array<string, mixed> $data one entry of the compiled manifest
     */
    public static function fromCompiled(string $name, array $data): self
    {
        return new self(
            name: $name,
            provider: (string) ($data['provider'] ?? ''),
            active: ($data['active'] ?? false) === true,
            type: ModuleType::fromRegistryValue($data['type'] ?? null),
            requires: array_values(array_filter((array) ($data['requires'] ?? []), 'is_string')),
            psr4: self::normalisePsr4((array) ($data['psr4'] ?? [])),
            configFiles: isset($data['config_files']) ? array_values(array_filter((array) $data['config_files'], 'is_string')) : null,
            livewire: isset($data['livewire']) && is_array($data['livewire']) ? $data['livewire'] : null,
        );
    }

    /**
     * @param array $psr4
     *
     * @return array<string, list<string>>
     */
    private static function normalisePsr4(array $psr4): array
    {
        $normalised = [];

        foreach ($psr4 as $prefix => $directories) {
            $directories = array_values(array_filter((array) $directories, 'is_string'));

            if ($directories !== []) {
                $normalised[(string) $prefix] = $directories;
            }
        }
        return $normalised;
    }

    /**
     * The shape stored in bootstrap/modules.php (kept stable on purpose).
     *
     * @return array{provider: string, active: bool, type: string}
     */
    public function toRegistryEntry(): array
    {
        return [
            'provider' => $this->provider,
            'active'   => $this->active,
            'type'     => $this->type->value,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toCompiled(): array
    {
        return [
            'provider'     => $this->provider,
            'active'       => $this->active,
            'type'         => $this->type->value,
            'requires'     => $this->requires,
            'psr4'         => $this->psr4,
            'config_files' => $this->configFiles,
            'livewire'     => $this->livewire,
        ];
    }

    public function withActive(bool $active): self
    {
        return new self($this->name, $this->provider, $active, $this->type, $this->requires, $this->psr4, $this->configFiles, $this->livewire);
    }
}
