<?php

namespace Teksite\Module\Console\Make;

use Exception;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Symfony\Component\Console\Input\InputOption;
use Teksite\Module\Console\GeneratorModuleCommand;
use Teksite\Module\Console\Make\traits\ViewHandlerTrait;

class ComponentViewMakeCommand extends GeneratorModuleCommand
{
    use ViewHandlerTrait;

    /**
     * The console command name.
     *
     * @var string
     */
    protected $name = 'module:make-component-view';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Create a new view file in modules or steward';

    /**
     * The type of class being generated.
     *
     * @var string
     */
    protected string $type = 'Component';

    protected string $generatorType = 'file';

    /**
     * Get the stub file for the generator.
     *
     * @return string
     * @throws Exception
     */
    protected function getStub(): string
    {
        return $this->resolveStubPath('stubs/view.stub');
    }

    /**
     * The views directory of the module plus "components". It used to be built
     * from the view NAME ("my-view/Components"), which put the file outside the views' directory.
     */
    protected function path(): string
    {
        return $this->viewDirectory('components');
    }

    /**
     * Component views are kebab-cased, like the view name the component class
     * renders (see ComponentMakeCommand).
     */
    protected function resolveFilename(string $filename,): string
    {
        return Str::kebab($filename);
    }

    /**
     * add extension to filename
     *
     * @throws InvalidArgumentException
     */
    protected function addExtensionToFilename(string $filename,): string
    {
        $extension = ltrim((string) ($this->option('extension') ?: 'blade.php'), '.');

        if (preg_match('/^[A-Za-z0-9]+(\.[A-Za-z0-9]+)*$/', $extension) !== 1) {
            throw new InvalidArgumentException('The --extension option may only contain letters, digits and dots.');
        }

        return $filename.'.'.$extension;
    }

    /**
     * set replacements
     *
     * @return array [string $searchable , string $replace ]
     */
    protected function replacements(): array
    {
        return [
            '{{ quote }}' => Inspiring::quotes()->random(),
            '{{quote}}'   => Inspiring::quotes()->random(),
        ];
    }

    /**
     * Get the console command arguments.
     *
     * @return array
     */
    protected function getOptions(): array
    {
        return [
            ['extension', null, InputOption::VALUE_OPTIONAL, 'The extension of the generated view', 'blade.php'],
            ['force', 'f', InputOption::VALUE_NONE, 'Create the view even if the view already exists'],
        ];
    }
}
