<?php

namespace Teksite\Module\Console\Module;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;
use Teksite\Module\Console\Module\traits\ModuleGeneratorCommandTrait;
use Teksite\Module\Exception\InvalidModuleNameException;
use Teksite\Module\Exception\ModuleDependencyException;
use Teksite\Module\Exception\ModuleNotFoundException;
use Teksite\Module\Exception\UnsafePathException;
use Teksite\Module\Facade\Module;
use Teksite\Module\Support\ModuleName;
use Teksite\Module\Support\PathGuard;

class ModuleDeleteCommand extends Command
{
    use ModuleGeneratorCommandTrait;

    protected $name = 'module:delete';

    protected $description = 'delete a module';

    protected string $type = 'Module';

    protected ?string $confirmRollback = null;

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $modules = $this->resolveModuleNames((array) $this->argument('name'));

        if ($modules === null) {
            return self::FAILURE;
        }

        if ($modules === []) {
            $this->error('Please provide at least one module name.');

            return self::FAILURE;
        }

        if (! File::exists(module_bootstrap_path())) {
            $this->error('The file bootstrap/modules.php does not exist!');

            return self::FAILURE;
        }

        $status = self::SUCCESS;
        $deleted = 0;

        foreach ($modules as $module) {
            if (! $this->deleteConfirmation($module)) {
                continue;
            }
            if ($this->rollBackConfirmation($module)) {
                $this->rollbackMigrations($module);
            }

            $this->newLine();
            $this->line("<fg=yellow> Deleting module $module</>");

            try {
                if ($this->deleteModule($module)) {
                    $deleted++;
                } else {
                    $status = self::FAILURE;
                }
            } catch (\Throwable $exception) {
                Log::error($exception);
                $this->error($exception->getMessage());
                $status = self::FAILURE;
            }
        }

        $this->newLine();

        if ($deleted > 0) {
            $this->dumpingComposer();
        }

        return $status;
    }

    /**
     * Every name is validated before anything is deleted, so one bad name
     * cannot leave the run half-done.
     *
     * @param  array<int, mixed>  $inputs
     * @return list<string>|null null when a name is invalid
     */
    private function resolveModuleNames(array $inputs): ?array
    {
        $names = [];

        foreach ($inputs as $input) {
            try {
                $names[] = ModuleName::fromInput((string) $input)->value;
            } catch (InvalidModuleNameException $exception) {
                $this->error($exception->getMessage());

                return null;
            }
        }

        return array_values(array_unique($names));
    }

    private function deleteConfirmation(string $moduleName): bool
    {
        if ($this->option('all')) {
            return true;
        }

        return $this->confirm("Are you sure you want to delete the module ($moduleName)? [y|n]?", false);
    }

    private function rollBackConfirmation(string $moduleName): bool
    {

        if ($this->option('no-rollback')) {
            return false;
        }

        if ($this->confirmRollback === 'ya' || $this->option('rollback')) {
            return true;
        }

        if ($this->confirmRollback === 'na') {
            return false;
        }

        if (! $this->input->isInteractive()) {
            return false;
        }

        $answer = $this->choice(
            "Do you want to rollback the module ($moduleName) migrations? (yes|y, no|n, yes for all|ya, no for all|na)",
            ['y', 'n', 'ya', 'na'],
            'n',
        );

        if ($answer === 'ya' || $answer === 'na') {
            $this->confirmRollback = $answer;
        }

        return in_array($answer, ['y', 'ya'], true);
    }

    private function rollbackMigrations(string $module): void
    {
        try {
            $exitCode = $this->call('module:migrate-reset', ['--module' => [$module]]);

            if ($exitCode !== self::SUCCESS) {
                $this->warn("Rolling back the migrations of $module did not complete cleanly.");
            }
        } catch (\Throwable $exception) {
            Log::error($exception);
            $this->error($exception->getMessage());
        }
    }

    /**
     * @return bool false when the module could not be removed completely
     */
    private function deleteModule(string $module): bool
    {
        $path = Module::modulePath($module);

        $dependants = module_registry()->dependantsOf($module);

        if ($dependants !== []) {
            $this->components->error(ModuleDependencyException::requiredBy($module, $dependants)->getMessage());

            return false;
        }

        try {
            PathGuard::assertInside($path, (string) module_path());
            PathGuard::assertNotSymlink($path);
        } catch (UnsafePathException $exception) {
            $this->components->error($exception->getMessage());

            return false;
        }

        if (is_dir($path)) {
            if (! File::deleteDirectory($path)) {
                $this->components->twoColumnDetail("<fg=gray> └─ deleting $module directory</>", '<fg=red>✘ could not be deleted!</>');

                return false;
            }
            $this->components->twoColumnDetail("<fg=gray> └─ deleting $module directory</>", '<fg=green>✓ DONE</>');
        } else {
            $this->components->twoColumnDetail("<fg=gray> └─ deleting $module directory", '<fg=red>✘ directory not found!</>');
        }

        $this->unregister($module);

        return true;
    }

    /**
     * @throws ModuleNotFoundException
     */
    private function unregister(string $module): void
    {
        $registry = module_registry();
        if (! $registry->has($module)) {
            $this->components->twoColumnDetail("<fg=gray> └─ unregistering $module</>", '<fg=red>✘ not found in bootstrap/modules.php!</>');

            return;
        }

        $registry->unregister($module);
        $this->components->twoColumnDetail("<fg=gray> └─ unregistering $module</>", '<fg=green>✓ DONE</>');
    }

    protected function getArguments(): array
    {
        return [
            ['name', InputArgument::IS_ARRAY, 'module(s) to be deleted'],
        ];
    }

    protected function getOptions(): array
    {
        return [
            ['all', 'a', InputOption::VALUE_NONE, 'skip the confirmation prompt for every given module'],
            ['rollback', 'r', InputOption::VALUE_NONE, 'rollback module(s)'],
            ['no-rollback', null, InputOption::VALUE_NONE, 'skip migration rollback'],
        ];
    }
}
