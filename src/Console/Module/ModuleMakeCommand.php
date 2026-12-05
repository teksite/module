<?php

namespace Teksite\Module\Console\Module;

use Illuminate\Console\Command;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Str;
use Symfony\Component\Console\Formatter\OutputFormatterStyle;
use Symfony\Component\Console\Input\InputOption;
use Teksite\Module\Console\Module\traits\ModuleGeneratorCommandTrait;
use Teksite\Module\Exception\UnsafePathException;
use Teksite\Module\Facade\Module;
use Teksite\Module\Support\PathGuard;

class ModuleMakeCommand extends Command
{

    use ModuleGeneratorCommandTrait;

    protected $name = 'module:make';

    protected $description = 'Create a new module';

    protected string $type = 'Module';

    public function handle(): int
    {
        $name = $this->resolveModuleName((string)$this->argument('name'));

        if ($name === null) return self::FAILURE;

        $moduleName = $name->value;
        $modulePath = $this->getModulePath($moduleName);
        $moduleType = $this->isSteward() ? 'steward' : 'self';

        if (!$this->validating($moduleName, $modulePath)) return self::FAILURE;


        try {
            PathGuard::assertInside($modulePath, module_path());
        } catch (UnsafePathException $exception) {
            $this->error($exception->getMessage());
            return self::FAILURE;
        }

        $this->newLine();
        $this->line("making <fg=cyan;options=bold>$moduleName</> module:");

        try {
            $this->createDirectories($modulePath, $moduleName);
            $this->createFiles($modulePath, $moduleName);
            $this->registerModule($moduleName, $moduleType);
        } catch (\Throwable $exception) {
            $this->components->error("Module creation failed: {$exception->getMessage()}");
            $this->rollbackScaffold($modulePath);

            return self::FAILURE;
        }

        $this->newLine();
        $this->dumpingComposer();

        $this->output->getFormatter()->setStyle('success', new OutputFormatterStyle('black', 'blue', ['bold']));
        $this->newLine();

        $this->info("<success>SUCCESS</success> Module $moduleName created successfully.");
        return self::SUCCESS;
    }

    private function validating(string $moduleName, string $modulePath): bool
    {
        return $this->validateModuleState($moduleName, $modulePath, shouldAlreadyExist: false, shouldAlreadyBeRegistered: false);
    }


    private function createDirectories(string $path, string $moduleName): void
    {
        $this->createScaffoldDirectories($path, $moduleName);
    }


    private function createFiles(string $path, string $moduleName): void
    {
        $namespace = Module::moduleNamespace($moduleName);

        $modulePath = Module::modulePath($moduleName, absolute: false);

        $this->line(" └─ making files");

        $this->generateFile(
            'stubs/composer.stub',
            [
                '{{ moduleLowerName }}' => strtolower($moduleName),
                '{{ moduleName }}'      => $moduleName,
                '{{ modulePath }}'      => str_replace('\\', '/', $modulePath),
                '{{ namespace }}'       => str_replace('\\', '\\\\', $namespace),
            ],
            "{$path}/composer.json",
        );

        $providerStub = $this->isSteward() ? 'stubs/provider-steward-managed.stub' : 'stubs/provider-self-service.stub';

        $this->generateFile(
            $providerStub,
            [
                '{{ namespace }}'       => "{$namespace}\\App\\Providers",
                '{{ class }}'           => "{$moduleName}ServiceProvider",
                '{{ module }}'          => $moduleName,
                '{{ moduleLowerName }}' => strtolower($moduleName),
            ],
            "{$path}/app/Providers/{$moduleName}ServiceProvider.php",
        );

        $this->generateFile(
            'stubs/provider-event.stub',
            [
                '{{ namespace }}'       => "{$namespace}\\App\\Providers",
                '{{ class }}'           => 'EventServiceProvider',
                '{{ moduleLowerName }}' => strtolower($moduleName),
                '{{ module }}'          => $moduleName,
            ],
            "{$path}/app/Providers/EventServiceProvider.php",
        );


        if (!$this->isSteward()) {
            $this->generateFile(
                'stubs/provider-route.stub',
                [
                    '{{ namespace }}'       => "{$namespace}\\App\\Providers",
                    '{{ class }}'           => 'RouteServiceProvider',
                    '{{ moduleLowerName }}' => strtolower($moduleName),
                    '{{ module }}'          => $moduleName,
                ],
                "{$path}/app/Providers/RouteServiceProvider.php",
            );
        }

        $this->generateFile(
            'stubs/controller-abstract.stub',
            [
                '{{$namespace}}' => "{$namespace}\\App\\Http\\Controllers",
            ],
            "{$path}/app/Http/Controllers/Controller.php",
        );

        $this->generateFile(
            'stubs/config.stub',
            [
                '{{ module }}' => $moduleName,
            ],
            "{$path}/config/config.php",
        );

        $this->generateFile(
            'stubs/js.stub',
            [],
            "{$path}/resources/js/app.js");


        $this->generateFile(
            'stubs/css.stub',
            [],
            "{$path}/resources/css/app.css");


        $this->generateFile(
            'stubs/view.stub',
            [
                '{{ quote }}' => Inspiring::quote(),
            ],
            "{$path}/resources/views/master.blade.php",
        );

        $this->generateFile(
            'stubs/route-web.stub',
            [
                '{{ module }}' => strtolower($moduleName),
            ],
            "{$path}/routes/web.php",
        );

        $this->generateFile(
            'stubs/seeder.stub',
            [
                '{{ module }}'    => strtolower($moduleName),
                '{{ namespace }}' => "{$namespace}\\Database\\Seeders",
                '{{ class }}'     => "{$moduleName}DatabaseSeeder",
            ],
            "{$path}/database/seeders/{$moduleName}DatabaseSeeder.php",
        );

        $this->generateFile(
            'stubs/info.stub',
            [
                '{{ name }}'      => $moduleName,
                '{{ alias }}'     => strtolower($moduleName),
                '{{ providers }}' => str_replace('\\', '\\\\', "$namespace\\App\\Providers\\".$moduleName.'ServiceProvider'),
            ],
            "{$path}/info.json",
        );
    }

    /**
     * @param array<string, string> $replacements
     */
    private function generateFile(string $stub, array $replacements, string $destination): void
    {
        $this->generateScaffoldFile($stub, $replacements, $destination);
    }

    protected function getOptions(): array
    {
        if (!Module::isStewardInstalled()) return [];

        return [
            ['steward', 's', InputOption::VALUE_NONE, 'to be managed by steward'],
        ];
    }
}
