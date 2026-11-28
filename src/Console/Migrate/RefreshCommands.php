<?php

namespace Teksite\Module\Console\Migrate;

use Exception;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Console\Command\Command as CommandAlias;
use Symfony\Component\Console\Input\InputOption;
use Teksite\Module\Console\BasicMigrator;
use Teksite\Module\Console\Migrate\traits\TrackOperationStatusTrait;

class RefreshCommands extends BasicMigrator
{

    protected $name = 'module:migrate-refresh';

    protected $description = 'Reset and re-run all migrations for a specific module or all modules';

    /**
     * The production confirmation has already been asked by BasicMigrator::handle(),
     * so the inner commands are run with --force.
     */
    protected function handler(array $modules): int
    {
        $this->resetStats();

        $this->components->info('Refreshing module migrations...');

        $continue = $this->shouldContinueOnError();

        try {
            $resetResult = $this->call('module:migrate-reset', array_filter([
                '--module'            => array_reverse($modules),
                '--database'          => $this->option('database'),
                '--force'             => true,
                '--step'              => $this->option('step'),
                '--continue-on-error' => $continue,
            ]));

            if ($resetResult !== CommandAlias::SUCCESS) throw new Exception('reset failed');

            $this->components->info('✓ Reset completed successfully.');

            $migrateResult = $this->call('module:migrate', array_filter([
                '--module'            => $modules,
                '--database'          => $this->option('database'),
                '--force'             => true,
                '--continue-on-error' => $continue,
            ]));

            if ($migrateResult !== CommandAlias::SUCCESS) throw new Exception('migration failed');

            $this->successCount++;

        } catch (\Throwable $e) {

            $this->failureCount++;
            Log::error($e);

            if (!$continue) {
                $this->components->error('✗ '.$e->getMessage());
                $this->showSummary('refresh');
                return CommandAlias::FAILURE;
            }
        }

        if ($this->option('seed')) {
            try {
                $seedingResult = $this->call('module:db-seed', array_filter([
                    '--module'            => $modules,
                    '--database'          => $this->option('database'),
                    '--force'             => true,
                    '--continue-on-error' => $continue,
                ]));

                if ($seedingResult !== CommandAlias::SUCCESS) throw new Exception('seeding failed');
                $this->successCount++;

            } catch (Exception $e) {
                $this->failureCount++;
                Log::error($e);
                $this->components->error('✗ seeding failed: '.$e->getMessage());

                if (!$continue) {
                    $this->showSummary('refresh');
                    return CommandAlias::FAILURE;
                }
            }
        }

        if ($this->failureCount === 0) {
            $this->line('<fg=green>refreshing completed successfully.</>');
            $this->newLine();
            return CommandAlias::SUCCESS;
        }

        $this->line('<fg=red>refreshing failed to complete.</>');
        $this->newLine();
        return CommandAlias::FAILURE;
    }

    protected function getOptions(): array
    {
        return [
            ['module', 'M', InputOption::VALUE_IS_ARRAY | InputOption::VALUE_OPTIONAL, 'Specific modules to refresh (comma-separated or multiple values)', []],
            ['database', null, InputOption::VALUE_OPTIONAL, 'Database connection to use for migrations'],
            ['force', null, InputOption::VALUE_NONE, 'Force the operation to run when in production'],
            ['continue-on-error', null, InputOption::VALUE_NONE, 'Go on with the next step when one fails'],
            ['seed', null, InputOption::VALUE_NONE, 'Indicates if the seed task should be re-run'],
            ['step', null, InputOption::VALUE_OPTIONAL, 'Number of migrations to rollback before refreshing', 0],
        ];
    }

    protected function promptForMissingArgumentsUsing(): array
    {
        return [
            'module' => fn() => $this->components->choice(
                'Which module(s) do you want to refresh?',
                $this->getAllModules(true),
                multiple: true,
            ),
        ];
    }
}
