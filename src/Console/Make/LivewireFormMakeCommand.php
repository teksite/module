<?php

namespace Teksite\Module\Console\Make;

use Symfony\Component\Console\Input\InputOption;
use Teksite\Module\Console\GeneratorModuleCommand;

/**
 * Livewire form object (Livewire\Form), for Livewire 3 and 4.
 */
class LivewireFormMakeCommand extends GeneratorModuleCommand
{
    /**
     * The console command name.
     *
     * @var string
     */
    protected $name = 'module:make-livewire-form';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Create a Livewire form object in a module or steward';

    /**
     * The type of class being generated.
     *
     * @var string
     */
    protected string $type = 'Livewire form';

    /**
     * @throws \Exception
     */
    protected function getStub(): string
    {
        return $this->resolveStubPath('stubs/livewire/form.stub');
    }

    /**
     * @throws \Exception
     */
    protected function path(): string
    {
        return module_livewire_paths($this->getModuleInput())['class_directory'].'/Forms';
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
            ['force', 'f', InputOption::VALUE_NONE, 'Create the form even if it already exists'],
        ];
    }
}
