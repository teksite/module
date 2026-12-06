<?php

namespace Teksite\Module\Console\Make;

use Exception;
use Symfony\Component\Console\Input\InputOption;
use Teksite\Module\Console\GeneratorModuleCommand;

class TraitMakeCommand extends GeneratorModuleCommand
{

    /**
     * The console command name.
     *
     * @var string
     */
    protected $name = 'module:make-trait';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Create a new trait in modules or steward';

    /**
     * The type of class being generated.
     *
     * @var string
     */
    protected string $type = 'Trait';

    /**
     * Get the stub file for the generator.
     *
     * @return string
     * @throws Exception
     */
    protected function getStub(): string
    {
        return $this->resolveStubPath('stubs/trait.stub');
    }

    protected function path(): string
    {
        return match (true) {
            is_dir($this->module_path($this->getModuleInput(), 'app/Concerns', true)) => 'app/Concerns',
            is_dir($this->module_path($this->getModuleInput(), 'app/Traits', true))   => 'app/Traits',
            default                                                                   => 'app/Traits',
        };
    }

    /**
     * set replacements
     *
     * @return array [string $searchable , string $replace ]
     */
    protected function replacements(): array
    {
        return [];
    }

    /**
     * Get the console command arguments.
     *
     * @return array
     */
    protected function getOptions(): array
    {
        return [
            ['force', 'f', InputOption::VALUE_NONE, "Create the class or file even if the {$this->type} already exists"],
        ];
    }


}
