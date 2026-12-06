<?php

namespace Teksite\Module\Console\Make\traits;

use Exception;
use Illuminate\Support\Str;
use Symfony\Component\Console\Input\InputOption;

trait CreatesModuleMatchingTest
{
    /**
     * Add the standard command options for generating matching tests.
     *
     * */
    protected function addTestOptions(): void
    {
        foreach (['test' => 'Test', 'pest' => 'Pest', 'phpunit' => 'PHPUnit'] as $option => $name) {
            $this->getDefinition()->addOption(new InputOption(
                $option,
                null,
                InputOption::VALUE_NONE,
                "Generate an accompanying {$name} test for the {$this->type} in modules or steward",
            ));
        }
    }

    /**
     * Create the matching test case if requested.
     *
     * @param string $path file path relative to the project root, e.g. lareon/modules/Blog/app/Models/Post.php
     * @return bool
     * @throws Exception
     */
    protected function handleTestCreation(string $path): bool
    {
        if (!$this->option('test') && !$this->option('pest') && !$this->option('phpunit')) return false;

        $appDirectory = normalizeSlashPath((string)modulePath($this->getModuleInput(), 'app', false)).DIRECTORY_SEPARATOR;

        $name = Str::of(normalizeSlashPath((string)$path))
                   ->after($appDirectory)
                   ->beforeLast('.php')
                   ->append('Test')
                   ->replace('\\', '/')
                   ->toString();

        return $this->call('module:make-test', [
                'name'      => $name,
                'module'    => $this->getModuleInput(),
                '--pest'    => $this->option('pest'),
                '--phpunit' => $this->option('phpunit'),
                '--force'   => $this->hasOption('force') && $this->option('force'),
            ]) === 0;
    }
}
