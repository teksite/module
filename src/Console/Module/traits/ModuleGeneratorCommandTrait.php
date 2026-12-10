<?php

namespace Teksite\Module\Console\Module\traits;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use RuntimeException;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputArgument;
use Teksite\Module\Enums\ModuleType;
use Teksite\Module\Exception\FileNotFoundException;
use Teksite\Module\Exception\InvalidModuleNameException;
use Teksite\Module\Facade\Module;
use Teksite\Module\Support\ModuleName;
use Teksite\Module\Support\PathGuard;
use Teksite\Module\Support\StubLocator;

trait ModuleGeneratorCommandTrait
{
    private function getModulePath(string $moduleName): string
    {
        return Module::modulePath($moduleName);
    }

    protected function isModuleDirectoryExists(string $modulePath): bool
    {
        return File::exists($modulePath);
    }

    protected function isModuleRegistered(string $module): bool
    {
        return Module::isRegistered($module);
    }

    /**
     * Kept for backward compatibility; the rule itself lives in ModuleName.
     */
    protected function isAllowedName(string $moduleName): bool
    {
        return ! ModuleName::isReserved($moduleName);
    }

    /**
     * Turn raw user input into a validated module name, reporting a failure
     * to the console instead of throwing.
     */
    protected function resolveModuleName(string $input): ?ModuleName
    {
        try {
            return ModuleName::fromInput($input);
        } catch (InvalidModuleNameException $exception) {
            $this->error($exception->getMessage());

            return null;
        }
    }

    protected function validateModuleState(string $moduleName, string $modulePath, bool $shouldAlreadyExist, bool $shouldAlreadyBeRegistered): bool
    {
        try {
            ModuleName::fromInput($moduleName);
        } catch (InvalidModuleNameException $exception) {
            $this->error($exception->getMessage());

            return false;
        }

        $directoryExists = $this->isModuleDirectoryExists($modulePath);

        if ($shouldAlreadyExist && ! $directoryExists) {
            $this->error("directory of the module ($moduleName) does not exist");

            return false;
        }

        if (! $shouldAlreadyExist && $directoryExists) {
            $this->error("a directory with the same name ($moduleName) already exists.");

            return false;
        }

        $isRegistered = $this->isModuleRegistered($moduleName);

        if ($shouldAlreadyBeRegistered && ! $isRegistered) {
            $this->error("the module ($moduleName) exists but is not registered. run module:scan first to be registered in bootstrap/modules file");

            return false;
        }

        if (! $shouldAlreadyBeRegistered && $isRegistered) {
            $this->error("a module with the same name ($moduleName) already exists in bootstrap module file.");

            return false;
        }

        return true;
    }

    /**
     * @throws \Exception
     */
    private function registerModule(string $moduleName, string $type, bool $active = true): void
    {
        $registry = module_registry();

        if ($registry->has($moduleName)) {
            $this->error("Module $moduleName is already in bootstrap/modules.php");

            return;
        }

        $namespace = Module::moduleNamespace($moduleName);

        $this->line(' └─ updating bootstrap file');
        $registry->register(
            $moduleName,
            "{$namespace}\\App\\Providers\\{$moduleName}ServiceProvider",
            ModuleType::fromRegistryValue($type),
            $active,
        );

        $this->components->twoColumnDetail("<fg=gray>  └─ module <fg=cyan;options=bold>$moduleName</> is added to bootstrap/modules.php</>", '<fg=green;options=bold>✓ DONE</>');
    }

    /**
     * @param  array<string, string>  $replace
     *
     * @throws RuntimeException
     */
    protected function replaceStub(string $stub, array $replace, string $destination): void
    {
        $content = $this->getStubContent($this->getStubFile($stub), $replace);
        $directory = dirname($destination);

        if (! File::isDirectory($directory)) {
            File::makeDirectory($directory, 0755, true, true);
        }

        if (File::put($destination, $content) === false) {
            throw new RuntimeException("Unable to write file: {$destination}");
        }
    }

    /**
     * @throws FileNotFoundException
     */
    protected function getStubFile($path): string
    {
        $located = StubLocator::locate($path, app('make-module.stubs'), base_path('stubs/modules/module'));

        if ($located === null) {
            throw new FileNotFoundException("Stub file not found: {$path}");
        }

        return $located;
    }

    /**
     * @param  array<string, string>  $replacements
     *
     * @throws FileNotFoundException|\Illuminate\Contracts\Filesystem\FileNotFoundException
     */
    protected function getStubContent(string $stubPath, array $replacements = []): string
    {
        if (! File::exists($stubPath)) {
            throw new FileNotFoundException("Stub file not found: {$stubPath}");
        }

        $content = File::get($stubPath);

        $replacements = array_filter(
            array_map(static fn ($value): string => (string) $value, $replacements),
            static fn ($value, $key): bool => $key !== '',
            ARRAY_FILTER_USE_BOTH,
        );

        return $replacements === [] ? $content : strtr($content, $replacements);
    }

    protected function dumpingComposer(): bool
    {

        $this->warn('wait to dump autoload of composer, it may take a while ...');

        try {
            $result = Process::path(base_path())->timeout(600)->run(['composer', 'dump-autoload']);
        } catch (\Throwable $exception) {
            $this->components->warn('composer dump-autoload could not be started; run it manually. '.OutputFormatter::escape($exception->getMessage()));

            return false;
        }

        $this->newLine();

        if ($result->failed()) {
            $this->components->warn('composer dump-autoload failed; run it manually.');

            $errorOutput = trim($result->errorOutput());

            if ($errorOutput !== '') {
                $this->line('<fg=gray>'.OutputFormatter::escape($errorOutput).'</>');
            }

            return false;
        }

        return true;
    }

    private function isSteward(): bool
    {
        return $this->hasOption('steward') && $this->option('steward');
    }

    protected function getArguments(): array
    {
        return [
            ['name', InputArgument::REQUIRED, 'The name of the '.strtolower($this->type)],
        ];
    }

    /**
     * @return list<string>
     */
    protected function scaffoldDirectories(): array
    {
        return [
            '',
            'app',
            'app/Http',
            'app/Http/Controllers',
            'app/Models',
            'app/Providers',
            'config',
            'database',
            'database/factories',
            'database/migrations',
            'database/seeders',
            'lang',
            'resources/views',
            'resources/js',
            'resources/css',
            'routes',
            'tests',
            'tests/Feature',
            'tests/Unit',
        ];
    }

    protected function createScaffoldDirectories(string $path, string $label): void
    {
        $this->line(' └─ making directories');

        foreach ($this->scaffoldDirectories() as $directory) {
            $target = $directory === '' ? $path : "{$path}/{$directory}";
            File::makeDirectory($target, 0755, true, true);

            if (! File::isDirectory($target)) {
                throw new RuntimeException("Unable to create directory: {$target}");
            }

            $this->components->twoColumnDetail("<fg=gray>  └─ {$label}/{$directory}</>", '<fg=green>✓ DONE</>');
        }
    }

    /**
     * @param  array<string, string>  $replacements
     */
    protected function generateScaffoldFile(string $stub, array $replacements, string $destination): void
    {
        $this->replaceStub($stub, $replacements, $destination);

        $relativePath = normalizeSlashPath(str_replace(base_path(), '', $destination));

        $this->components->twoColumnDetail("<fg=gray>  └─ $relativePath</>", '<fg=green>✓ DONE</>');
    }

    /**
     * Remove a half-created module directory after a failed scaffold. Only called
     * for directories that did not exist before the command started.
     */
    protected function rollbackScaffold(string $path): void
    {
        try {
            PathGuard::assertNotSymlink($path);

            if (File::isDirectory($path)) {
                File::deleteDirectory($path);
            }

            $this->warn('Partially created files have been removed.');
        } catch (\Throwable) {
            $this->warn("Could not clean up automatically; please remove {$path} manually.");
        }
    }
}
