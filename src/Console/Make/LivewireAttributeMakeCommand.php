<?php

namespace Teksite\Module\Console\Make;

use Exception;
use Symfony\Component\Console\Input\InputOption;
use Teksite\Module\Console\GeneratorModuleCommand;

/**
 * Custom Livewire attribute class, for Livewire 3 and 4.
 */
class LivewireAttributeMakeCommand extends GeneratorModuleCommand
{
    /**
     * The console command name.
     *
     * @var string
     */
    protected $name = 'module:make-livewire-attribute';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Create a Livewire attribute class in a module or steward';

    /**
     * The type of class being generated.
     *
     * @var string
     */
    protected string $type = 'Livewire attribute';

    /**
     * @throws Exception
     */
    protected function getStub(): string
    {
        return $this->resolveStubPath('stubs/livewire/attribute.stub');
    }

    /**
     * @throws Exception
     */
    protected function path(): string
    {
        return module_livewire_paths($this->getModuleInput())['class_directory'].'/Attributes';
    }

    /**
     * @return array<string, string>
     */
    protected function replacements(): array
    {
        return [];
    }

    /**
     * @return array<int, array<int, mixed>>
     */
    protected function getOptions(): array
    {
        return [
            ['force', 'f', InputOption::VALUE_NONE, 'Create the attribute even if it already exists'],
        ];
    }
}
