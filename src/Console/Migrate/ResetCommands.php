<?php

namespace Teksite\Module\Console\Migrate;

use Symfony\Component\Console\Command\Command as CommandAlias;
use Symfony\Component\Console\Input\InputOption;
use Teksite\Module\Console\BasicMigrator;
use Throwable;

class ResetCommands extends BasicMigrator
{
    protected $name = 'module:migrate-reset';

    protected $description = 'Rollback all database migrations for a specific module or all modules';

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
        $this->components->info('Rolling back module migrations...');

        if ($this->option('step')) {
            $this->components->warn('The --step option is ignored: module:migrate-reset always rolls back every migration of the module.');
        }
        $options = ['pretend' => (bool) $this->option('pretend')];

        $database = $this->getDatabaseConnection();
        $this->ensureMigrationTableExists($database);

        foreach (array_reverse($modules) as $module) {
            $this->processModuleOperation($module, 'reset', $options, function ($module, $path, $opts) {
                $this->executeReset($path, $opts);
            });
        }

        $this->showSummary('reset');

        return $this->failureCount === 0 ? CommandAlias::SUCCESS : CommandAlias::FAILURE;
    }

    private function executeReset(string $migrationPath, array $options): void
    {
        $beforeMigrations = $this->getRanMigrationsForPath($migrationPath);

        if (empty($beforeMigrations)) {
            $this->components->twoColumnDetail('  └─ No migrations to rollback', '<fg=yellow>⏭ skipped</>');

            return;
        }

        $database = $this->getDatabaseConnection();

        $this->usingDatabase($database, function () use ($database, $migrationPath, $options) {
            $this->migrator->setConnection($database);
            $this->migrator->path($migrationPath);

            $this->migrator->reset([$migrationPath], (bool) ($options['pretend'] ?? false));
        });

        $afterMigrations = $this->getRanMigrationsForPath($migrationPath);
        $rolledBackMigrations = array_diff($beforeMigrations, $afterMigrations);

        foreach ($rolledBackMigrations as $migration) {
            $this->components->twoColumnDetail("<fg=gray>  └─ $migration</>", '<fg=yellow>✓ rolled back</>');
        }
    }

    protected function getOptions(): array
    {
        return [
            ['module', 'M', InputOption::VALUE_IS_ARRAY | InputOption::VALUE_OPTIONAL, 'Specific modules to reset (comma-separated or multiple values)', []],
            ['database', null, InputOption::VALUE_OPTIONAL, 'Database connection to use for migrations'],
            ['force', null, InputOption::VALUE_NONE, 'Force the operation to run when in production'],
            ['continue-on-error', null, InputOption::VALUE_NONE, 'Go on with the next module when one fails'],
            ['pretend', null, InputOption::VALUE_NONE, 'Do not actually run migrations, just show SQL'],
            ['step', null, InputOption::VALUE_OPTIONAL, 'Number of migrations to rollback', 0],
        ];
    }

    protected function promptForMissingArgumentsUsing(): array
    {
        return [
            'module' => fn () => $this->components->choice(
                'Which module(s) do you want to reset?',
                $this->getAllModules(true),
                multiple: true,
            ),
        ];
    }
}
