<?php

namespace Teksite\Module\Console\Make\traits;

use Exception;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

trait ViewHandlerTrait
{
    /**
     * Get the first view directory path from the application configuration.
     */
    protected function viewDirectory(string $path = ''): string
    {
        $views = $this->getModuleInput() === 'Steward'
            ? modules_setting('steward', 'views', 'resources/views')
            : modules_setting('module', 'views', 'resources/views');

        return $views.($path ? DIRECTORY_SEPARATOR.$path : $path);
    }

    /**
     * Get the view name relative to the view path.
     *
     * @return string view
     */
    protected function viewPath($starterDir = null): string
    {
        return ($starterDir ? "$starterDir." : '').(new Collection($this->getViewArray()))
                ->map(fn($segment) => Str::kebab($segment))
                ->implode('.');
    }

    protected function viewPathDir($starterDir = null): string
    {
        return ($starterDir ? "$starterDir\\" : '').(new Collection($this->getViewArray()))
                ->map(fn($segment) => Str::kebab($segment))
                ->implode('\\');
    }

    protected function getViewArray(): array
    {
        $segments = explode(DIRECTORY_SEPARATOR, $this->getNameInput());

        $name = array_pop($segments);

        $path = [...$segments,];

        $path[] = $name;

        return $path;
    }

    /**
     * Write the Markdown template for the mailable.
     *
     * @throws Exception
     */
    protected function writeMarkdownTemplate($module, ?string $dir = null, string $extension = '.blade.php'): void
    {
        $this->writeTemplate($module, 'stubs/markdown.stub', 'markdown', $dir, $extension);
    }

    /**
     * Write the Blade template for the mailable.
     *
     * @throws Exception
     */
    protected function writeView($module, ?string $dir = null, string $extension = '.blade.php'): void
    {
        $this->writeTemplate($module, 'stubs/view.stub', 'view', $dir, $extension);
    }

    /**
     * @throws Exception
     */
    private function writeTemplate($module, string $stub, string $label, ?string $dir, string $extension): void
    {
        $stubPath = $this->resolveStubPath($stub);

        $viewsPath = $this->getModuleInput() === 'Steward'
            ? steward_view_path(true)
            : module_view_path($module, true);

        $filePath = normalizeSlashPath($viewsPath.DIRECTORY_SEPARATOR.$this->viewPathDir($dir)).$extension;

        if ($this->files->exists($filePath)) {
            $this->components->error(sprintf('%s [%s] already exists.', 'View', $filePath));
            return;
        }

        $this->files->ensureDirectoryExists(dirname($filePath));

        $content = str_replace(
            ['{{ quote }}', '{{quote}}'],
            Inspiring::quotes()->random(),
            $this->files->get($stubPath)
        );

        $this->files->put($filePath, $content);

        $this->components->twoColumnDetail("$module| the {$label} file has been created.", $filePath);
    }
}
