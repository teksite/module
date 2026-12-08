<?php

namespace Teksite\Module\Console\Make;

use Illuminate\Support\Str;
use Symfony\Component\Console\Input\InputOption;
use Teksite\Module\Console\GeneratorModuleCommand;

/**
 * Blade layout for full-page Livewire components, kept in the module:
 * resources/views/components/layouts/app.blade.php.
 *
 * Use it as <x-blog::layouts.app> or, from a class component,
 * #[Layout('blog::components.layouts.app')].
 */
class LivewireLayoutMakeCommand extends GeneratorModuleCommand
{
    /**
     * The console command name.
     *
     * @var string
     */
    protected $name = 'module:livewire-layout';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Create a layout for Livewire page components in a module or steward';

    /**
     * The type of class being generated.
     *
     * @var string
     */
    protected string $type = 'Livewire layout';

    protected string $generatorType = 'file';

    /**
     * @throws \Exception
     */
    protected function getStub(): string
    {
        return $this->resolveStubPath('stubs/livewire/layout.stub');
    }

    protected function path(): string
    {
        $scope = $this->getModuleInput() === 'Steward' ? 'steward' : 'module';
        return modules_setting($scope, 'views', 'resources/views').'/components/layouts';
    }

    /**
     * Layout files are kebab-case, like the Blade components that use them.
     */
    protected function resolveFilename(string $filename,): string
    {
        return Str::kebab($filename);
    }

    protected function addExtensionToFilename(string $filename,): string
    {
        return $filename.'.blade.php';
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
            ['force', 'f', InputOption::VALUE_NONE, 'Create the layout even if it already exists'],
        ];
    }
}
