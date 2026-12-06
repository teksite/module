<?php

namespace Teksite\Module\Console\Make;

use Illuminate\Foundation\Inspiring;
use InvalidArgumentException;
use Symfony\Component\Console\Input\InputOption;
use Teksite\Module\Console\GeneratorModuleCommand;
use Teksite\Module\Console\Make\traits\ViewHandlerTrait;

class ViewMakeCommand extends GeneratorModuleCommand
{
    use ViewHandlerTrait;

    /**
     * The console command name.
     *
     * @var string
     */
    protected $name = 'module:make-view';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Create a new view in modules or steward';

    /**
     * The type of class being generated.
     *
     * @var string
     */
    protected string $type = 'View';

    protected string $generatorType = 'file';

    /**
     * Get the stub file for the generator.
     *
     * @return string
     * @throws \Exception
     */
    protected function getStub(): string
    {
        return $this->resolveStubPath('stubs/view.stub');
    }

    protected function path(): string
    {
        return $this->viewDirectory();
    }

    /**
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
        $quote = Inspiring::quotes()->random();

        return [
            '{{ quote }}' => $quote,
            '{{quote}}'   => $quote,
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
