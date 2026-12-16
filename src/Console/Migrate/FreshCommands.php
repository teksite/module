<?php

namespace Teksite\Module\Console\Migrate;

use Illuminate\Support\Facades\Log;
use RuntimeException;
use Symfony\Component\Console\Command\Command as CommandAlias;
use Symfony\Component\Console\Input\InputOption;
use Teksite\Module\Console\BasicMigrator;
use Teksite\Module\Contract\MigrationContract;
use Throwable;

class FreshCommands extends BasicMigrator implements MigrationContract
{
    protected $name = 'module:migrate-fresh';

    protected $description = 'Drop ALL tables of the database and re-run the migrations of a specific module or all modules';

    protected function needsMigrator(): bool
    {
        return true;
    }

    /**
     * The production confirmation has already been asked by BasicMigrator::handle().
     *
     * @throws Throwable
     */
    protected function handler(array $modules): int
    {
        $this->resetStats();

        $database = $this->getDatabaseConnection();

        $this->components->warn('db:wipe drops ALL tables of the "'.$database.'" connection, not only the tables of the selected modules.');

        $previous = config('cache.default');

        try {
            $this->swapCacheStore('array');

            $this->migrator->usingConnection($database, function () use ($database) {
                try {
                    $repositoryExists = $this->migrator->repositoryExists();
                    $this->successCount++;
                } catch (Throwable $e) {
                    Log::error($e);
                    $this->failureCount++;
                    $repositoryExists = false;
                }

                if ($repositoryExists) {
                    $this->wipeDB($database);
                }
            });

            $this->ensureMigrationTableExists($database);

            $this->migrateModules($database, $modules);

            $this->seeding($database, $modules);
        } finally {
            $this->swapCacheStore($previous);
        }
        $this->showSummary('fresh');

        return $this->failureCount === 0 ? CommandAlias::SUCCESS : CommandAlias::FAILURE;
    }

    private function swapCacheStore(string $store): void
    {
        config(['cache.default' => $store]);

        $cache = app('cache');
        foreach (array_keys(config('cache.stores', [])) as $name) {
            $cache->purge($name);
        }
    }

    public function wipeDB(string $database): void
    {
        $this->line('<fg=cyan;options=bold> dropping tables</>');

        try {
            $this->components->task('<fg=gray> └─dropped</>', function () use ($database) {
                return $this->callSilent('db:wipe', array_filter([
                    '--database' => $database,
                    '--drop-views' => $this->option('drop-views'),
                    '--drop-types' => $this->option('drop-types'),
                    '--force' => true,
                ])) === 0;
            });
            $this->successCount++;
        } catch (Throwable $e) {
            Log::error($e);
            $this->failureCount++;
        }
    }

    /**
     * @param  list<string>  $modules
     */
    public function migrateModules(string $database, array $modules = []): void
    {
        $this->newLine();

        try {
            $result = $this->call('module:migrate', array_filter([
                '--module' => $modules,
                '--database' => $database,
                '--force' => true,
                '--step' => $this->option('step'),
                '--pretend' => $this->option('pretend'),
                '--realpath' => $this->option('realpath'),
                '--continue-on-error' => $this->option('continue-on-error'),
            ]));
            if ($result !== CommandAlias::SUCCESS) {
                throw new RuntimeException('migration failed');
            }

            $this->successCount++;

        } catch (Throwable $e) {
            Log::error($e);
            $this->failureCount++;
        }
    }

    /**
     * @param  list<string>  $modules
     */
    public function seeding(string $database, array $modules = []): void
    {
        if ($this->option('seed')) {
            try {
                $result = $this->call('module:db-seed', array_filter([
                    '--module' => $modules,
                    '--database' => $database,
                    '--force' => true,
                    '--continue-on-error' => $this->option('continue-on-error'),
                ]));
                if ($result !== CommandAlias::SUCCESS) {
                    throw new RuntimeException('seeding failed');
                }

                $this->successCount++;
            } catch (Throwable $e) {
                Log::error($e);
                $this->failureCount++;
            }
        }
    }

    protected function getOptions(): array
    {
        return [
            ['module', 'M', InputOption::VALUE_IS_ARRAY | InputOption::VALUE_OPTIONAL, 'Specific modules to migrate (comma-separated or multiple values)', []],
            ['database', null, InputOption::VALUE_OPTIONAL, 'The database connection to use'],
            ['drop-views', null, InputOption::VALUE_NONE, 'Drop all tables and views'],
            ['drop-types', null, InputOption::VALUE_NONE, 'Drop all tables and types (Postgres only)'],
            ['force', null, InputOption::VALUE_NONE, 'Force the operation to run when in production'],
            ['continue-on-error', null, InputOption::VALUE_NONE, 'Go on with the next module when one fails'],
            ['pretend', null, InputOption::VALUE_NONE, 'Do not actually run migrations, just show SQL'],
            ['step', null, InputOption::VALUE_NONE, 'Force the migrations to be run so they can be rolled back individually'],
            ['realpath', null, InputOption::VALUE_NONE, 'Indicate any provided migration file paths are pre-resolved absolute paths'],
            ['seed', null, InputOption::VALUE_NONE, 'Indicates if the seed task should be re-run'],
        ];
    }

    protected function promptForMissingArgumentsUsing(): array
    {
        return [
            'module' => fn () => $this->components->choice(
                'Which module(s) do you want to fresh migrate?',
                $this->getAllModules(true),
                multiple: true,
            ),
        ];
    }
}
