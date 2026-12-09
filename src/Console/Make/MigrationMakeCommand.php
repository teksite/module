<?php

namespace Teksite\Module\Console\Make;

use Exception;
use Symfony\Component\Console\Input\InputOption;
use Teksite\Module\Console\GeneratorModuleCommand;
use Teksite\Module\Exception\UnsafePathException;

class MigrationMakeCommand extends GeneratorModuleCommand
{
    protected string $generatorType = 'file';

    /**
     * The console command name.
     *
     * @var string
     */
    protected $name = 'module:make-migration';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Create a new migration file in modules or steward';

    /**
     * The type of class being generated.
     *
     * @var string
     */
    protected string $type = 'Migration';


    public function handle(): int
    {
        try {
            $name = $this->getNameInput();
        } catch (UnsafePathException $exception) {
            $this->components->error($exception->getMessage());
            return self::FAILURE;
        }

        if (str_contains($name, DIRECTORY_SEPARATOR)) {
            $this->components->error('A migration name cannot contain directory separators.');
            return self::FAILURE;
        }

        if (preg_match('/^[A-Za-z0-9_-]+$/', $name) !== 1) {
            $this->components->error('A migration name may only contain letters, digits, "_" and "-".');
            return self::FAILURE;
        }

        foreach (['table', 'create'] as $option) {
            $value = $this->option($option);

            if (is_string($value) && preg_match('/^[A-Za-z_][A-Za-z0-9_.]*$/', $value) !== 1) {
                $this->components->error("The --{$option} option may only contain letters, digits, \"_\" and \".\".");
                return self::FAILURE;
            }
        }

        if ($this->isReservedName($name)) {
            $this->components->error('The name "'.$name.'" is reserved by PHP.');
            return self::FAILURE;
        }

        $module = $this->getModuleInput();

        if (!$this->isModuleExist($module)) {
            $this->components->error('The module "'.$module.'" is not registered or does not exist.');
            $this->components->error('To create a migration in Steward, use the module name "Steward".');

            return self::FAILURE;
        }

        return $this->generateMigration($name, $this->getModuleInput());
    }

    protected function generateMigration(string $name, string $module,): int
    {
        $path = $module === 'Steward'
            ? steward_path(config('modules.steward.migration_path', 'database/migrations'), false)
            : module_path($module, config('modules.module.migration_path', 'database/migrations'), false);

        $this->ensureDirectoryExistence($path);

        $options = array_filter([
            'name'     => $name,
            '--table'  => $this->option('table'),
            '--create' => $this->option('create'),
            '--path'   => $path,
        ], static fn (mixed $value): bool => $value !== null && $value !== false);

        return $this->call('make:migration', $options);
    }

    /**
     * Get the stub file for the generator.
     *
     * @return string
     * @throws Exception
     */
    protected function getStub(): string
    {
        return '';
    }

    protected function path(): string
    {
        return 'database/migrations';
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

    protected function getOptions(): array
    {
        return [
            ['create', 'f', InputOption::VALUE_OPTIONAL, "The table to be created"],
            ['table', null, InputOption::VALUE_OPTIONAL, 'The table to migrate'],
        ];
    }
}
