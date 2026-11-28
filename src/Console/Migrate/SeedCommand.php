<?php

namespace Teksite\Module\Console\Migrate;

use Exception;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputOption;
use Teksite\Module\Console\BasicMigrator;
use Teksite\Module\Contract\MigrationContract;
use Throwable;

class SeedCommand extends BasicMigrator implements MigrationContract
{

    protected $name = 'module:db-seed';

    protected $description = 'Seed database records for specific modules or all modules';

    /**
     * @throws Throwable
     */
    protected function handler(array $modules): int
    {
        $this->resetStats();

        $this->components->info('Seeding module databases...');

        foreach ($modules as $module) {
            $this->seedModule($module);
        }

        $this->showSummary('Seeding ');

        return $this->failureCount === 0 ? Command::SUCCESS : Command::FAILURE;
    }

    /**
     * Seed a single module
     *
     * @throws Exception
     * @throws Throwable
     */
    private function seedModule(string $module): void
    {
        $seederClass = $this->getSeederClass($module);

        if (!$seederClass) {
            $this->warn("Seeder not found for module: {$module}");
            $this->addFailureItem($module);
            return;
        }

        $database = $this->getDatabaseConnection();

        try {
            $this->line("<fg=cyan;options=bold> $module</>");
            $time = $this->showTimedDetail(
                "<fg=gray> └─$seederClass</>",
                function () use ($seederClass, $database) {
                    $this->executeSeeder($seederClass, $database);
                },
            );

            $this->addSuccessItem($module);

        } catch (Throwable $e) {
            Log::error($e);

            $this->components->twoColumnDetail("Seeding: {$module}", "<fg=red>Error: {$e->getMessage()}</>");
            $this->addFailureItem($module);

            if (!$this->shouldContinueOnError()) throw $e;
        }
    }

    /**
     * Get the fully qualified seeder class name for a module
     *
     * @throws Exception
     */
    private function getSeederClass(string $module,): ?string
    {
        $seederClass = moduleNamespace($module)."\\Database\\Seeders\\{$module}DatabaseSeeder";

        return class_exists($seederClass) ? $seederClass : null;
    }

    /**
     * Execute the seeder
     *
     * @throws BindingResolutionException
     */
    private function executeSeeder(string $seederClass, string $database,): void
    {
        $seeder = $this->laravel->make($seederClass);

        $seeder->setContainer($this->laravel);

        if (method_exists($seeder, 'setCommand')) $seeder->setCommand($this);


        $this->usingDatabase($database, function () use ($seeder) {
            Model::unguarded(function () use ($seeder) {
                $seeder->__invoke();
            });
        });
    }


    protected function getOptions(): array
    {
        return [
            ['module', 'M', InputOption::VALUE_IS_ARRAY | InputOption::VALUE_OPTIONAL, 'Specific modules to seed (comma-separated or multiple values)', []],
            ['database', null, InputOption::VALUE_OPTIONAL, 'Database connection to use for seeding'],
            ['force', null, InputOption::VALUE_NONE, 'Force the operation to run when in production'],
            ['continue-on-error', null, InputOption::VALUE_NONE, 'Go on with the next module when one fails'],
        ];
    }
}
