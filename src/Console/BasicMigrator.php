<?php

namespace Teksite\Module\Console;

use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use Illuminate\Console\Prohibitable;
use Illuminate\Contracts\Console\Isolatable;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Symfony\Component\Console\Command\Command as CommandAlias;
use Throwable;

abstract class BasicMigrator extends Command implements Isolatable
{
    use ConfirmableTrait, Prohibitable;

    private array $cachedAllModulesByShape = [];

    private array $cachedEnabledModulesByShape = [];

    private ?array $cachedDisabledModules = null;

    protected int $successCount = 0;

    protected int $failureCount = 0;

    protected array $successItems = [];

    protected array $failedItems = [];

    /**
     * @var Migrator|null The migrator instance for database operations
     */
    protected ?Migrator $migrator = null;

    public function handle(): int
    {
        if ($this->isProhibited() || ! $this->confirmToProceed()) {
            return CommandAlias::FAILURE;
        }

        $this->newLine();

        if (method_exists($this, 'needsMigrator') && $this->needsMigrator()) {
            $this->migrator = app('migrator');
        }

        return $this->handler($this->getModules());
    }

    /**
     * Main business logic of the command
     */
    abstract protected function handler(array $modules): int;

    /**
     * "--continue-on-error" lets a run go on with the next module after a failure.
     * It is separate from "--force", which only skips the production confirmation.
     */
    protected function shouldContinueOnError(): bool
    {
        return $this->hasOption('continue-on-error') && (bool) $this->option('continue-on-error');
    }

    /**
     * Set the migrator instance
     */
    public function setMigrator(Migrator $migrator): self
    {
        $this->migrator = $migrator;

        return $this;
    }

    /**
     * get modules name from the command or get all
     *
     * Without --module every ENABLED module is processed. With --module any
     * registered module is accepted, enabled or not: a disabled module still
     * owns tables, and module:delete needs to roll them back.
     */
    protected function getModules(): array
    {
        $modules = $this->parseModuleOption();
        $this->validateModulesExist($modules);
        $this->warnAboutDisabledModules($modules);
        $this->updateModuleOption($modules);

        return $modules;
    }

    /**
     * Get all enabled modules (cached)
     */
    protected function getEnabledModules(): array
    {
        return $this->cachedEnabledModulesByShape['names'] ??= getEnabledModules(true);
    }

    /**
     * Get all disabled modules (cached)
     */
    protected function getDisabledModules(): array
    {
        return $this->cachedDisabledModules ??= array_diff(getAllModules(true), getEnabledModules(true));
    }

    /**
     * Get all modules (cached)
     */
    protected function getAllModules(bool $onlyName = true, bool $onlyEnabled = true): array
    {
        $cacheKey = $onlyName ? 'names' : 'full';

        if ($onlyEnabled) {
            return $this->cachedEnabledModulesByShape[$cacheKey] ??= getEnabledModules($onlyName);
        }

        return $this->cachedAllModulesByShape[$cacheKey] ??= getAllModules($onlyName);
    }

    /**
     * Check if a specific module is registered (enabled or disabled)
     */
    protected function moduleExists(string $moduleName): bool
    {
        return in_array($moduleName, $this->getAllModules(true, false), true);
    }

    /**
     * Execute a closure and measure execution time in milliseconds
     */
    protected function measureExecutionTime(\Closure $callback): float
    {
        $startTime = Carbon::now();
        $callback();
        $endTime = Carbon::now();

        return $startTime->diffInMilliseconds($endTime);
    }

    /**
     * Execute callback with a specific database connection
     */
    protected function usingDatabase(string $database, \Closure $callback): mixed
    {
        $resolver = app('db');

        $previousConnection = $resolver->getDefaultConnection();

        try {
            $resolver->setDefaultConnection($database);

            return $callback();
        } finally {
            $resolver->setDefaultConnection($previousConnection);
        }
    }

    private function parseModuleOption(): array
    {
        $moduleOption = $this->option('module');

        if (empty($moduleOption)) {
            return $this->getAllModules(true, true);
        }

        return Collection::make($moduleOption)
            ->flatMap(fn ($module) => $this->splitAndTrimModuleString((string) $module))
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Split comma-separated module string and trim each item
     */
    private function splitAndTrimModuleString(string $moduleString): array
    {
        return Collection::make(explode(',', $moduleString))
            ->map(static fn (string $module): string => trim($module))
            ->filter()
            ->values()
            ->all();
    }

    /**
     * Validate that all requested modules are registered
     *
     * @throws InvalidArgumentException
     */
    private function validateModulesExist(array $modules): void
    {
        $invalidModules = array_diff($modules, $this->getAllModules(true, false));

        if (! empty($invalidModules)) {
            throw new InvalidArgumentException(sprintf('Modules not found: [%s]', implode(', ', $invalidModules)));
        }
    }

    /**
     * Tell the user when an explicitly requested module is disabled.
     */
    private function warnAboutDisabledModules(array $modules): void
    {
        $disabled = array_intersect($modules, $this->getDisabledModules());

        if ($disabled !== []) {
            $this->components->warn(sprintf('Module(s) currently disabled: [%s]', implode(', ', $disabled)));
        }
    }

    /**
     * Update the module option value in input
     */
    private function updateModuleOption(array $modules): void
    {
        $this->input->setOption('module', $modules);
    }

    /**
     * Display a two-column detail with timing
     *
     * @throws Throwable
     */
    protected function showTimedDetail(string $label, \Closure $callback, ?string $errorMessage = null): float
    {
        try {
            $time = $this->measureExecutionTime($callback);
            $this->components->twoColumnDetail($label, "<fg=green>{$time} ms</>");

            return $time;
        } catch (Throwable $e) {
            Log::error($e);
            if ($errorMessage) {
                $this->components->twoColumnDetail($label, "<fg=red>Failed: {$errorMessage}</>");
            }
            throw $e;
        }
    }

    protected function getMigrationPath(string $module): string
    {
        if ($module === 'Steward') {
            return steward_path(modules_setting('steward', 'migration_path', 'database/migrations'), true);
        }

        return (string) module_path($module, modules_setting('module', 'migration_path', 'database/migrations'), true);
    }

    /**
     * Validate if migration path exists and is readable
     */
    protected function isValidMigrationPath(string $path): bool
    {
        return is_dir($path) && is_readable($path);
    }

    /**
     * Format migration name for display
     */
    protected function formatMigrationName(string $migration): string
    {
        $name = preg_replace('/^\d{4}_\d{2}_\d{2}_\d{6}_/', '', $migration);
        $name = str_replace('_', ' ', (string) $name);

        return ucwords($name);
    }

    /**
     * Get ran migrations for a specific path
     */
    protected function getRanMigrationsForPath(string $migrationPath): array
    {
        if (! $this->migrator) {
            return [];
        }

        try {
            $repository = $this->migrator->getRepository();

            if (! $repository->repositoryExists()) {
                return [];
            }

            $ran = $repository->getRan();

            $migrationFiles = $this->migrator->getMigrationFiles($migrationPath);

            return array_intersect($ran, array_keys($migrationFiles));

        } catch (\Exception $e) {
            Log::error($e);

            return [];
        }
    }

    /**
     * Process a single module migration/rollback operation
     *
     * @throws Throwable
     */
    protected function processModuleOperation(
        string $module,
        string $operationType, // 'migrate', 'reset', 'rollback', 'fresh'
        array $options,
        callable $operationCallback,
    ): bool {
        $migrationPath = $this->getMigrationPath($module);

        if (! $this->isValidMigrationPath($migrationPath)) {
            $this->warn("No migration path found for module: {$module}");
            $this->addFailureItem($module);

            return false;
        }
        $relativePath = Str::after($migrationPath, base_path().DIRECTORY_SEPARATOR);
        try {
            $this->components->twoColumnDetail("<fg=cyan;options=bold>{$module}</>", $relativePath);

            $time = $this->measureExecutionTime(function () use ($operationCallback, $module, $migrationPath, $options) {
                $operationCallback($module, $migrationPath, $options);
            });

            $this->components->twoColumnDetail("<fg=green>✓ {$module} {$operationType} completed</>", "<fg=green>{$time}ms</>");
            $this->addSuccessItem($module);

            return true;

        } catch (Throwable $e) {
            Log::error($e);
            $this->components->error("✗ {$module} failed: ".$e->getMessage());
            $this->addFailureItem($module);

            if (! $this->shouldContinueOnError()) {
                throw $e;
            }

            return false;
        }
    }

    protected function addFailureItem($module): void
    {
        $this->failureCount++;
        $this->failedItems[] = $module;
    }

    protected function addSuccessItem($module): void
    {
        $this->successCount++;
        $this->successItems[] = $module;
    }

    /**
     * Show seeding summary
     */
    protected function showSummary(?string $operationType = null): void
    {
        $this->newLine();

        $total = $this->successCount + $this->failureCount;

        $this->components->twoColumnDetail(
            "<fg=yellow>{$operationType} Summary</>",
            sprintf(
                '✅ Success: %d | ❌ Failed: %d | 📁 Total: %d',
                $this->successCount,
                $this->failureCount,
                $total
            )
        );

        if (! empty($this->failedItems)) {
            $this->newLine();
            $this->components->error('Failed items:');
            $this->components->bulletList(array_map(fn ($item) => "<fg=red>✗ {$item}</>", $this->failedItems));
        }
        $this->newLine();
    }

    /**
     * Create the migrations table through Laravel's repository, so the table
     * name and schema always match what "php artisan migrate" would create.
     */
    protected function ensureMigrationTableExists(?string $database): void
    {
        $repository = ($this->migrator ?? app('migrator'))->getRepository();
        $repository->setSource($database);

        if ($repository->repositoryExists()) {
            return;
        }

        $this->line('<fg=cyan;options=bold> migrations table</>');

        $this->components->task('<fg=gray> └─creating migration table</>', function () use ($repository): void {
            $repository->createRepository();
        });

        $this->successCount++;
    }

    /**
     * Reset statistics
     */
    protected function resetStats(): void
    {
        $this->successCount = 0;
        $this->failureCount = 0;
        $this->successItems = [];
        $this->failedItems = [];
    }

    /**
     * Get the database connection name
     */
    protected function getDatabaseConnection(): string
    {
        return $this->option('database') ?: $this->laravel['config']['database.default'];
    }
}
