<?php

namespace Teksite\Module\Console\Make;

use Illuminate\Support\Str;
use Symfony\Component\Console\Input\InputOption;
use Teksite\Module\Console\GeneratorModuleCommand;

class LivewireMakeCommand extends GeneratorModuleCommand
{
    /**
     * The console command name.
     *
     * @var string
     */
    protected $name = 'module:make-livewire';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Create a new Livewire component';

    /**
     * The type of class being generated.
     *
     * @var string
     */
    protected string $type = 'Livewire component';

    /**
     * Single-file Livewire components have no top-level PHP namespace to
     * manage (the component class is an anonymous `new class extends
     * Component {...}` living inside the Blade file), so this is treated
     * as a plain file, like the view/config generators.
     *
     * @var string
     */
    protected string $generatorType = 'file';

    /**
     * Get the stub file for the generator.
     *
     * @return string
     * @throws \Exception
     */
    protected function getStub(): string
    {
        return $this->resolveStubPath('stubs/livewire-sfc.stub');
    }

    /**
     * Livewire 4 auto-discovers single-file components under each module's
     * resources/views/livewire directory once it's registered as a
     * namespace (see BaseModuleServiceProvider::bootLivewireComponents()
     * and StewardServiceProvider::bootLivewireComponents()).
     *
     * @return string
     */
    protected function path(): string
    {
        return config('modules.module.view', 'resources/views') . DIRECTORY_SEPARATOR . 'livewire';
    }

    /**
     * Livewire component file names are kebab-case by convention
     * (e.g. "PostCreate" -> "post-create.blade.php"), matching the
     * `<livewire:module::post-create />` tag the component will be
     * referenced by.
     *
     * @param string $filename
     * @return string
     */
    protected function resolveFilename(string $filename): string
    {
        return Str::kebab($filename);
    }

    /**
     * Livewire single-file components are Blade files.
     *
     * @param string $filename
     * @return string
     */
    protected function addExtensionToFilename(string $filename): string
    {
        return $filename . '.blade.php';
    }

    /**
     * set replacements
     *
     * @return array [string $searchable , string $replace ]
     */
    protected function replacements(): array
    {
        return [
            '{{ module }}' => strtolower($this->getModuleInput()),
            '{{module}}'   => strtolower($this->getModuleInput()),
            '{{ class }}'  => Str::studly($this->getClassName()),
            '{{class}}'    => Str::studly($this->getClassName()),
        ];
    }

    /**
     * Get the console command options.
     *
     * @return array
     */
    protected function getOptions(): array
    {
        return [
            ['force', 'f', InputOption::VALUE_NONE, 'Create the component even if it already exists'],
        ];
    }
}
