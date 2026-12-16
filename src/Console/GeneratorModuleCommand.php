<?php

namespace Teksite\Module\Console;

use Exception;
use Illuminate\Console\Command;
use Illuminate\Console\Concerns\CreatesMatchingTest;
use Illuminate\Contracts\Filesystem\FileNotFoundException as FilesystemFileNotFoundException;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;
use RuntimeException;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Teksite\Module\Console\Make\traits\CreatesModuleMatchingTest;
use Teksite\Module\Console\Make\traits\ModuleGeneratorTrait;
use Teksite\Module\Console\Make\traits\ModuleValidationGeneratorTrait;
use Teksite\Module\Console\Make\traits\ReplaceStubGeneratorTrait;
use Teksite\Module\Exception\FileNotFoundException;
use Teksite\Module\Exception\UnsafePathException;
use Teksite\Module\Support\PathGuard;
use Teksite\Module\Support\StubLocator;

abstract class GeneratorModuleCommand extends Command
{
    use ModuleGeneratorTrait, ModuleValidationGeneratorTrait, ReplaceStubGeneratorTrait;

    /**
     * The type of generation (class or file).
     */
    protected string $generatorType = 'class';

    /**
     * namespace before filename
     * Namespace instances.
     */
    protected ?string $namespace = null;

    /**
     * namespace of the file
     */
    protected ?string $fullNamespace = null;

    /**
     * modules root namespace
     */
    protected ?string $modulesNamespace = null;

    /**
     * module root namespace
     */
    protected ?string $moduleNamespace = null;

    /**
     * final filename
     */
    protected ?string $filename = null;

    /**
     * The filesystem instance.
     */
    protected Filesystem $files;

    /**
     * The type of class being generated.
     */
    protected string $type;

    protected ?string $resolvedName = null;

    // Abstract methods

    /**
     * path of stub file
     */
    abstract protected function getStub(): string;

    /**
     * desired path for making file or class - based on autoload(-dev)
     */
    abstract protected function path(): string;

    /**
     * replace items is stub file
     */
    abstract protected function replacements(): array;

    public function __construct(Filesystem $files)
    {
        parent::__construct();

        if ($this->usesCreatesMatchingTestTrait()) {
            $this->addTestOptions(); // @phpstan-ignore method.notFound (defined by the test trait, guarded above)
        }

        $this->files = $files;
    }

    /**
     * Execute the console command.
     *
     * Every expected failure (unsafe input, a missing stub or composer.json,
     * an invalid option) is reported as a clean error with a failure exit code
     * instead of a stack trace that would also expose absolute paths.
     *
     * @return int exit code
     *
     * @throws Exception
     */
    public function handle(): int
    {
        $this->resetState();
        $this->prepareToProcess();

        $this->newLine();

        try {
            $this->prepareToProcess();

            return $this->generate();
        } catch (UnsafePathException|FileNotFoundException|InvalidArgumentException|LogicException|RuntimeException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }
    }

    /**
     * @throws FileNotFoundException|Exception
     */
    private function generate(): int
    {
        $name = $this->getNameInput();

        if ($this->isReservedName($name)) {
            $this->errorReservedName($name);

            return self::FAILURE;
        }

        $module = $this->getModuleInput();

        if (! $this->isModuleExist($module)) {
            $this->errorModuleNotExists($module);

            return self::FAILURE;
        }

        $module = $this->getModuleInput();

        $this->prepareNamespaces($module, $name);

        $path = $this->getPath($name, $module);
        $relativeFilePath = $this->buildFullFilePath($path);
        $absoluteFilePath = base_path($relativeFilePath);

        PathGuard::assertInside($absoluteFilePath, (string) modulePath($module, null, true));

        if (! $this->checkForce($absoluteFilePath)) {
            return self::FAILURE;
        }

        $this->ensureDirectoryExistence($absoluteFilePath);
        $this->generateAndWriteFile($absoluteFilePath);

        $this->handleTestCreationIfNeeded($relativeFilePath);
        $this->displaySuccessMessage($module, $relativeFilePath);
        $this->newLine();

        return self::SUCCESS;
    }

    /**
     * A command object can be reused (tests, Octane, nested $this->call()), so
     * nothing from a previous run may leak into the next one.
     */
    private function resetState(): void
    {
        $this->filename = null;
        $this->namespace = null;
        $this->fullNamespace = null;
        $this->moduleNamespace = null;

        $this->composerCache = [];
        $this->modelCache = [];
        $this->availableModelsCache = null;
        $this->possibleEventsCache = null;
    }

    /**
     * Build the complete file path with proper filename.
     */
    private function buildFullFilePath(string $path): string
    {
        $pathParts = explode(DIRECTORY_SEPARATOR, $path);
        $fileName = array_pop($pathParts);
        $resolvedFilename = $this->resolveFilename($fileName);
        $this->filename = $resolvedFilename;
        $finalFilename = $this->addExtensionToFilename($resolvedFilename);

        return implode(DIRECTORY_SEPARATOR, $pathParts).DIRECTORY_SEPARATOR.$finalFilename;
    }

    /**
     * Generate and write the file content.
     *
     * @throws FilesystemFileNotFoundException
     */
    private function generateAndWriteFile(string $fullFilePath): void
    {
        $content = $this->buildFile();
        $this->makeFile($content, $fullFilePath);
        $this->handler();
    }

    /**
     * Handle test creation if the trait is used.
     */
    private function handleTestCreationIfNeeded(string $fullFilePath): void
    {
        if ($this->usesCreatesMatchingTestTrait()) {
            $this->handleTestCreation($fullFilePath); // @phpstan-ignore method.notFound (defined by the test trait, guarded above)
        }
    }

    /**
     * Display success message.
     */
    private function displaySuccessMessage(string $module, string $fullFilePath): void
    {
        $this->components->twoColumnDetail("{$module} | the {$this->type} file has been created.", $fullFilePath);
    }

    /**
     * Display reserved name error.
     */
    private function errorReservedName(string $name): void
    {
        $this->components->error("The name \"{$name}\" is reserved by PHP or Lareon.");
    }

    /**
     * Display module not exists error.
     */
    private function errorModuleNotExists(string $module): void
    {
        $this->components->error("The module \"{$module}\" is not registered or does not exist.");
    }

    /**
     * Prepare namespace configurations.
     *
     * @throws Exception|FileNotFoundException
     */
    private function prepareNamespaces(string $module, string $name): void
    {
        if ($this->generatorType === 'class') {
            $this->getNamespace($module, $name);
            $this->moduleNamespace = moduleNamespace($module);
        }
    }

    /**
     * Check if the command uses the CreatesMatchingTest trait.
     */
    private function usesCreatesMatchingTestTrait(): bool
    {
        $traits = class_uses_recursive($this);

        return isset($traits[CreatesMatchingTest::class]) || isset($traits[CreatesModuleMatchingTest::class]);
    }

    /**
     * Resolve the stub file path.
     *
     * @throws RuntimeException
     */
    protected function resolveStubPath(string $stub): string
    {
        $path = StubLocator::locate($stub, app('modules.stubs'), base_path('stubs/modules/make'));

        if ($path === null) {
            throw new RuntimeException("{$stub} doesn't exist in the stub directories.");
        }

        return $path;
    }

    /**
     * Get the full file path for generation.
     *
     * @throws Exception
     */
    protected function getPath(string $name, string $module): string
    {
        return modulePath($module, $this->path().DIRECTORY_SEPARATOR.$name, false);
    }

    /**
     * Resolve filename (override in child classes if needed).
     */
    protected function resolveFilename(string $filename): string
    {
        return $filename;
    }

    /**
     * Add extension to filename.
     */
    protected function addExtensionToFilename(string $filename): string
    {
        return "{$filename}.php";
    }

    /**
     * Ensure directory exists for the given path.
     */
    protected function ensureDirectoryExistence(string $path): void
    {
        $directory = dirname($path);

        if (! $this->files->isDirectory($directory)) {
            $this->files->makeDirectory($directory, 0755, true, true);
        }
    }

    /**
     * Check if file already exists.
     */
    protected function alreadyExists(string $path): bool
    {
        return $this->files->exists($path);
    }

    /**
     * Get the full namespace for a given class.
     *
     * @throws FileNotFoundException
     */
    protected function getNamespace(string $module, string $name): string
    {
        $classPath = str_replace(['/', '\\'], '\\', $name);

        $fullNamespace = $this->getModuleDirNamespace($module, $this->path()).'\\'.$classPath;
        $namespaceParts = explode('\\', $fullNamespace);
        $namespace = trim(implode('\\', array_slice($namespaceParts, 0, -1)), '\\');

        $this->namespace = normalizeSlashNamespace($namespace);
        $this->fullNamespace = $fullNamespace;

        return $this->namespace;
    }

    /**
     * Get the desired class name from input.
     *
     * The value ends up in file paths and in generated PHP source, so it is
     * validated here, once, for every generator.
     *
     * @throws UnsafePathException
     */
    protected function getNameInput(): string
    {
        if (is_string($this->resolvedName)) {
            return $this->resolvedName;
        }

        $name = trim((string) $this->argument('name'));

        if (Str::endsWith($name, '.php')) {
            $name = Str::substr($name, 0, -4);
        }

        $name = PathGuard::assertSafeRelativePath($name);

        if ($this->generatorType === 'class') {
            PathGuard::assertIdentifierSegments($name);
        }

        $this->resolvedName = $name;

        return $name;
    }

    /**
     * Get the class name without namespace.
     */
    protected function getClassName(): string
    {
        if ($this->filename) {
            return $this->filename;
        }

        $name = $this->getNameInput();
        $parts = preg_split('#[\\\\/]+#', $name) ?: [$name];

        return array_pop($parts);
    }

    /**
     * Get the module name from input.
     */
    protected function getModuleInput(): string
    {
        return trim($this->argument('module'));
    }

    /**
     * Get lowercase module name.
     */
    protected function getLowerNameModule(): string
    {
        return Str::lower($this->getModuleInput());
    }

    /**
     * Build the file content with replacements.
     *
     * @throws FilesystemFileNotFoundException
     */
    protected function buildFile(): string
    {
        $stub = $this->files->get($this->getStub());

        $replacements = array_merge($this->getDefaultReplacements(), $this->replacements());

        return str_replace(array_keys($replacements), array_values($replacements), $stub);
    }

    /**
     * Get default replacements array.
     */
    private function getDefaultReplacements(): array
    {
        return [
            '{{ namespace }}' => $this->namespace,
            '{{namespace}}' => $this->namespace,
            '{{ class }}' => $this->getClassName(),
            '{{class}}' => $this->getClassName(),
        ];
    }

    /**
     * Write content to file.
     */
    public function makeFile(string $content, string $path): void
    {
        if ($this->files->put($path, $content) === false) {
            throw new RuntimeException("Unable to write file: {$path}");
        }
    }

    /**
     * integrate module and steward paths
     */
    protected function module_path(string $module, ?string $path = null, bool $absolute = false): string
    {
        if ($module === 'Steward' && is_steward_installed()) {
            return steward_path($path, $absolute);
        }

        return module_path($module, $path, $absolute);
    }

    /**
     * integrate module and steward paths
     *
     * @throws Exception
     */
    protected function module_namespace(string $module, ?string $path = null): string
    {
        $pathNamespace = $path ? '\\'.normalizeSlashNamespace($path) : '';

        return moduleNamespace($module).$pathNamespace;
    }

    /**
     * Whether any option was given on the command line (Laravel's GeneratorCommand
     * has this method, this base class did not, so the interactive prompts of
     * several generators crashed).
     */
    protected function didReceiveOptions(InputInterface $input): bool
    {
        return collect($this->getOptions())
            ->reject(static fn (array $option): bool => $input->getOption($option[0]) === ($option[4] ?? null))
            ->isNotEmpty();
    }

    protected function needNameArgument(): bool
    {
        return true;
    }

    /**
     * Get console command arguments.
     */
    protected function getArguments(): array
    {
        $arguments = [];

        if ($this->needNameArgument()) {
            $arguments[] = ['name', InputArgument::REQUIRED, 'The name of the '.strtolower($this->type)];
        }

        $arguments[] = ['module', InputArgument::REQUIRED, 'The name of the module or steward'];

        return $arguments;
    }

    /**
     * Additional handler logic (override in child classes).
     */
    protected function handler(): void
    {
        // Override in child classes
    }

    protected function prepareToProcess() {}
}
