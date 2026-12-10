<?php

namespace Teksite\Module\Console\Make;

use Exception;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Symfony\Component\Console\Input\InputOption;
use Teksite\Module\Console\GeneratorModuleCommand;
use Teksite\Module\Exception\UnsafePathException;
use Teksite\Module\Support\PathGuard;

/**
 * Creates a Livewire component inside a module (or Steward).
 *
 * Formats: "class" (Livewire 3 and 4), "sfc" and "mfc" (Livewire 4 only).
 * The component is then available as <livewire:blog::post.create />.
 */
class LivewireMakeCommand extends GeneratorModuleCommand
{
    private const EMOJI = '⚡';

    /**
     * The console command name.
     *
     * @var string
     */
    protected $name = 'module:livewire';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Create a Livewire component (class, single-file or multi-file) in a module or steward';

    /**
     * The type of class being generated.
     */
    protected string $type = 'Livewire component';

    /**
     * Only the class format has a PHP namespace; the namespace and the paths are
     * built here, so the generic class-name validation does not apply.
     */
    protected string $generatorType = 'file';

    /** @var list<string> StudlyCase segments of the component name, the last one is the component itself */
    private array $segments = [];

    private ?string $format = null;

    public function handle(): int
    {
        try {
            $this->format = $this->resolveFormat();
            $this->segments = $this->parseSegments();
        } catch (InvalidArgumentException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        return parent::handle();
    }

    /**
     * @throws Exception
     */
    protected function getStub(): string
    {
        return $this->resolveStubPath(match ($this->format) {
            'sfc' => 'stubs/livewire/sfc.stub',
            'mfc' => 'stubs/livewire/mfc.class.stub',
            default => $this->option('inline') ? 'stubs/livewire/class.inline.stub' : 'stubs/livewire/class.stub',
        });
    }

    /**
     * @throws Exception
     */
    protected function path(): string
    {
        return module_livewire_paths($this->getModuleInput())['class_directory'];
    }

    /**
     * The name the generic code works with: the StudlyCase path of the component.
     */
    protected function getNameInput(): string
    {
        return implode(DIRECTORY_SEPARATOR, $this->segments);
    }

    /**
     * Project-relative path of the main file, without extension.
     *
     * @throws Exception
     */
    protected function getPath(string $name, string $module): string
    {
        $paths = module_livewire_paths($module);
        $kebab = $this->kebabSegments();
        $last = array_pop($kebab);

        $relative = match ($this->format) {
            'class' => $paths['class_directory'].'/'.implode('/', $this->segments),
            'sfc' => $paths['view_directory'].'/'.implode('/', [...$kebab, $this->emoji().$last]),
            default => $paths['view_directory'].'/'.implode('/', [...$kebab, $this->emoji().$last, $last]),
        };

        return (string) modulePath($module, $relative, false);
    }

    protected function addExtensionToFilename(string $filename): string
    {
        return $filename.($this->format === 'sfc' ? '.blade.php' : '.php');
    }

    /**
     * @return array<string, string>
     *
     * @throws Exception
     */
    protected function replacements(): array
    {
        $paths = module_livewire_paths($this->getModuleInput());

        return [
            '{{ namespace }}' => $this->componentNamespace($paths),
            '{{ class }}' => $this->lastSegment(),
            '{{ view }}' => $this->viewName($paths),
            '{{ name }}' => $this->componentName(),
        ];
    }

    /**
     * Writes the files that belong to the component besides the main one.
     *
     * @throws Exception
     */
    protected function handler(): void
    {
        module_registry()->clearCompiled();

        $module = $this->getModuleInput();
        $paths = module_livewire_paths($module);
        $kebab = $this->kebabSegments();
        $last = (string) end($kebab);

        if ($this->format === 'class' && ! $this->option('inline')) {
            $this->writeExtra(
                'stubs/livewire/view.stub',
                $paths['view_directory'].'/'.implode('/', $kebab).'.blade.php',
            );
        }

        if ($this->format === 'mfc') {
            $directory = $paths['view_directory'].'/'.implode('/', [...array_slice($kebab, 0, -1), $this->emoji().$last]);

            $this->writeExtra('stubs/livewire/mfc.view.stub', "{$directory}/{$last}.blade.php");

            if ($this->option('css')) {
                $this->writeExtra('stubs/livewire/mfc.css.stub', "{$directory}/{$last}.css");
            }

            if ($this->option('js')) {
                $this->writeExtra('stubs/livewire/mfc.js.stub', "{$directory}/{$last}.js");
            }

            if ($this->wantsTest()) {
                $this->writeExtra('stubs/livewire/pest.stub', "{$directory}/{$last}.test.php", ['{{ target }}' => $this->testTarget($paths)]);
            }
        } elseif ($this->wantsTest()) {
            $this->writeTest($paths);
        }

        $tag = '<livewire:'.strtolower($module).'::'.$this->componentName().' />';

        $this->components->twoColumnDetail('Tag', $tag);

        if ($this->format === 'class') {
            $this->components->twoColumnDetail('Class', $this->classFqcn($paths));
        }
    }

    /**
     * @return array<int, array<int, mixed>>
     */
    protected function getOptions(): array
    {
        return [
            ['class', null, InputOption::VALUE_NONE, 'Create a class-based component (Livewire 3 and 4)'],
            ['sfc', null, InputOption::VALUE_NONE, 'Create a single-file component (Livewire 4)'],
            ['mfc', null, InputOption::VALUE_NONE, 'Create a multi-file component (Livewire 4)'],
            ['inline', null, InputOption::VALUE_NONE, 'Class component whose render() returns the markup (no view file)'],
            ['page', null, InputOption::VALUE_NONE, 'Put the component in the "pages" directory (full-page component)'],
            ['css', null, InputOption::VALUE_NONE, 'Add a CSS file (multi-file components)'],
            ['js', null, InputOption::VALUE_NONE, 'Add a JavaScript file (multi-file components)'],
            ['test', null, InputOption::VALUE_NONE, 'Create a test for the component'],
            ['pest', null, InputOption::VALUE_NONE, 'Create a Pest test (implies --test)'],
            ['phpunit', null, InputOption::VALUE_NONE, 'Create a PHPUnit test (implies --test)'],
            ['emoji', null, InputOption::VALUE_OPTIONAL, 'Prefix single/multi-file components with the lightning emoji (true|false)'],
            ['force', 'f', InputOption::VALUE_NONE, 'Create the component even if it already exists'],
        ];
    }

    /**
     * @throws InvalidArgumentException
     */
    private function resolveFormat(): string
    {
        $chosen = array_values(array_filter(['sfc', 'mfc', 'class'], fn (string $format): bool => (bool) $this->option($format)));

        if (count($chosen) > 1) {
            throw new InvalidArgumentException('Use only one of --sfc, --mfc and --class.');
        }

        $major = livewire_major_version();

        $format = $chosen[0] ?? null;

        if ($format === null) {
            $configured = config('modules.livewire.make.type');

            $format = in_array($configured, ['sfc', 'mfc', 'class'], true)
                ? $configured
                : (($major ?? 3) >= 4 ? 'sfc' : 'class');
        }

        if ($major !== null && $major < 4 && $format !== 'class') {
            throw new InvalidArgumentException("Single-file and multi-file components need Livewire 4, but Livewire {$major} is installed. Use --class.");
        }

        if ($format !== 'class' && $this->option('inline')) {
            throw new InvalidArgumentException('--inline is only for class components.');
        }

        if ($format !== 'mfc' && ($this->option('css') || $this->option('js'))) {
            throw new InvalidArgumentException('--css and --js are only for multi-file components (--mfc).');
        }

        if ($major === null) {
            $this->components->warn('Livewire is not installed; the files are created, install livewire/livewire to use them.');
        }

        return $format;
    }

    /**
     * "post.create", "Post/Create", "Post\Create" and "PostCreate" are all accepted.
     *
     * @return list<string>
     *
     * @throws UnsafePathException
     */
    private function parseSegments(): array
    {
        $raw = trim((string) $this->argument('name'));

        if ($raw === '' || str_contains($raw, "\0")) {
            throw UnsafePathException::invalidSegment($raw);
        }

        $parts = preg_split('#[./\\\\]+#', $raw, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        if (preg_match('#(^|[./\\\\])\.\.([./\\\\]|$)#', $raw)) {
            throw UnsafePathException::traversal($raw);
        }

        if ($this->option('page') && strtolower($parts[0] ?? '') !== 'pages') {
            array_unshift($parts, 'pages');
        }

        if ($parts === []) {
            throw UnsafePathException::invalidSegment($raw);
        }

        $segments = [];

        foreach ($parts as $part) {
            if (preg_match('/^[A-Za-z][A-Za-z0-9_-]*$/', $part) !== 1) {
                throw UnsafePathException::invalidSegment($raw);
            }

            $segment = Str::studly($part);

            if ($this->format === 'class' && $this->isReservedName($segment)) {
                throw new InvalidArgumentException("The segment \"{$segment}\" is a reserved PHP word and cannot be used in a class name or namespace.");
            }

            $segments[] = $segment;
        }

        return $segments;
    }

    /**
     * @return list<string>
     */
    private function kebabSegments(): array
    {
        return array_map(static fn (string $segment): string => Str::kebab($segment), $this->segments);
    }

    private function lastSegment(): string
    {
        return (string) end($this->segments);
    }

    /** Dotted kebab-case name: post.create-form */
    private function componentName(): string
    {
        return implode('.', $this->kebabSegments());
    }

    private function emoji(): string
    {
        $option = $this->option('emoji');

        $use = $option === null
            ? (bool) config('modules.livewire.make.emoji', false)
            : (filter_var($option, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? false);

        return $use ? self::EMOJI : '';
    }

    /**
     * @param  array<string, string>  $paths
     */
    private function componentNamespace(array $paths): string
    {
        $directories = array_slice($this->segments, 0, -1);

        return $paths['class_namespace'].($directories === [] ? '' : '\\'.implode('\\', $directories));
    }

    /**
     * @param  array<string, string>  $paths
     */
    private function classFqcn(array $paths): string
    {
        return $this->componentNamespace($paths).'\\'.$this->lastSegment();
    }

    /**
     * View of a class component: blog::livewire.post.create
     *
     * @param  array<string, string>  $paths
     */
    private function viewName(array $paths): string
    {
        $prefix = $paths['view_prefix'] === '' ? '' : $paths['view_prefix'].'.';

        return strtolower($this->getModuleInput()).'::'.$prefix.$this->componentName();
    }

    private function wantsTest(): bool
    {
        return $this->option('test') || $this->option('pest') || $this->option('phpunit');
    }

    private function usingPest(): bool
    {
        if ($this->option('phpunit')) {
            return false;
        }

        return $this->option('pest')
            || (function_exists('Pest\version') && file_exists(base_path('tests').'/Pest.php'));
    }

    /**
     * The argument of Livewire::test(): the class for class components, the name otherwise.
     *
     * @param  array<string, string>  $paths
     */
    private function testTarget(array $paths): string
    {
        if ($this->format === 'class') {
            return '\\'.$this->classFqcn($paths).'::class';
        }

        return "'".strtolower($this->getModuleInput()).'::'.$this->componentName()."'";
    }

    /**
     * @param  array<string, string>  $paths
     *
     * @throws Exception
     */
    private function writeTest(array $paths): void
    {
        $module = $this->getModuleInput();
        $directories = array_slice($this->segments, 0, -1);
        $testClass = $this->lastSegment().'Test';

        $relative = 'tests/Feature/Livewire/'.implode('/', [...$directories, $testClass.'.php']);

        $namespace = moduleNamespace($module).'\\Tests\\Feature\\Livewire'.($directories === [] ? '' : '\\'.implode('\\', $directories));

        $this->writeExtra(
            $this->usingPest() ? 'stubs/livewire/pest.stub' : 'stubs/livewire/test.stub',
            $relative,
            [
                '{{ testNamespace }}' => $namespace,
                '{{ testClass }}' => $testClass,
                '{{ target }}' => $this->testTarget($paths),
            ],
        );
    }

    /**
     * Write one more file of the component, never outside the module.
     *
     * @param  array<string, string>  $replacements
     *
     * @throws Exception
     */
    private function writeExtra(string $stub, string $moduleRelativePath, array $replacements = []): void
    {
        $module = $this->getModuleInput();
        $relative = (string) modulePath($module, $moduleRelativePath, false);
        $absolute = base_path($relative);

        PathGuard::assertInside($absolute, (string) modulePath($module, null, true));

        if ($this->alreadyExists($absolute) && ! $this->option('force')) {
            $this->components->warn("{$relative} already exists, skipped (use --force to overwrite).");

            return;
        }

        $this->ensureDirectoryExistence($absolute);

        $content = strtr($this->files->get($this->resolveStubPath($stub)), $replacements + ['{{ name }}' => $this->componentName()]);

        $this->makeFile($content, $absolute);

        $this->components->twoColumnDetail("{$module} | file created.", $relative);
    }
}
