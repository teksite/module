<?php

namespace Teksite\Module\Console\Migrate;

use Symfony\Component\Console\Command\Command as CommandAlias;
use Symfony\Component\Console\Input\InputOption;
use Teksite\Module\Console\BasicMigrator;
use Throwable;

class RollbackCommands extends BasicMigrator
{
    protected $name = 'module:migrate-rollback';

    protected $description = 'Rollback the last database migrations of a specific module or all modules.';

    protected function needsMigrator(): bool
    {
        return true;
    }

    /**
     * @throws Throwable
     */
    protected function handler(array $modules): int
    {
        $this->resetStats();

        $step = max(1, (int) $this->option('step'));

        $this->components->info("Rolling back the last {$step} migration(s) of each module...");

        foreach (array_reverse($modules) as $module) {
            $this->rollbackModule($module, $step);
        }

        $this->showSummary('rollback');

        return $this->failureCount === 0 ? CommandAlias::SUCCESS : CommandAlias::FAILURE;
    }

    /**
     * @throws Throwable
     */
    private function rollbackModule(string $module, int $step): void
    {
        $migrationPath = $this->getMigrationPath($module);

        if (! $this->isValidMigrationPath($migrationPath)) {
            $this->components->twoColumnDetail($module, '<fg=yellow>No migration path found</>');

            $this->addFailureItem($module);

            return;
        }

        if ($this->getRanMigrationsForPath($migrationPath) === []) {
            $this->components->twoColumnDetail($module, '<fg=yellow>No executed migrations found</>');

            $this->addSuccessItem($module);

            return;
        }

        $this->components->twoColumnDetail("<fg=cyan;options=bold>{$module}</>", $migrationPath);

        try {
            $this->rollback([$migrationPath], $step);
            $this->addSuccessItem($module);
        } catch (Throwable $e) {
            $this->addFailureItem($module);

            $this->components->error("✗ {$module} failed: {$e->getMessage()}");

            if (! $this->shouldContinueOnError()) {
                throw $e;
            }
        }
    }

    /**
     * Uses Laravel's public Migrator::rollback() API.
     *
     * @param  array<int, string>  $paths
     *
     * @throws Throwable
     */
    private function rollback(array $paths, int $step): void
    {
        $database = $this->getDatabaseConnection();

        $this->usingDatabase($database, function () use ($paths, $step): void {
            $this->migrator->rollback($paths, [
                'step' => $step,
                'pretend' => (bool) $this->option('pretend'),
            ]);
        });
    }

    protected function getOptions(): array
    {
        return [
            ['module', 'M', InputOption::VALUE_IS_ARRAY | InputOption::VALUE_OPTIONAL, 'Specific modules to rollback (comma-separated or multiple values)', []],
            ['step', null, InputOption::VALUE_OPTIONAL, 'Number of migrations to rollback in each module', 1],
            ['database', null, InputOption::VALUE_OPTIONAL, 'The database connection to use'],
            ['force', null, InputOption::VALUE_NONE, 'Force the operation to run when in production'],
            ['continue-on-error', null, InputOption::VALUE_NONE, 'Go on with the next module when one fails'],
            ['pretend', null, InputOption::VALUE_NONE, 'Display the SQL queries without executing them'],
        ];
    }

    protected function promptForMissingArgumentsUsing(): array
    {
        return [
            'module' => fn () => $this->components->choice(
                'Which module(s) do you want to rollback?',
                $this->getAllModules(true),
                multiple: true,
            ),
        ];
    }
}
