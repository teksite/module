<?php

namespace Teksite\Module\Console\Module;

use Illuminate\Console\Command;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\Console\Formatter\OutputFormatterStyle;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;
use Teksite\Module\Console\Module\traits\ModuleGeneratorCommandTrait;
use Teksite\Module\Facade\Module;

class StewardInitialize extends Command
{
    use ModuleGeneratorCommandTrait;

    protected $name = 'module:steward';

    protected $description = 'Developing STEWARD module to manage modules that are overseen by headquarters.';

    protected string $type = 'Module';

    public function handle(): int
    {
        $stewardName = 'Steward';
        $stewardPath = steward_path();

        if (File::exists($stewardPath)) {
            $this->error("the Steward directory already exists at {$stewardPath}.");
            return self::FAILURE;
        }

        $this->newLine();
        $this->line("making <fg=cyan;options=bold>$stewardName</>:");

        try {
            $this->createScaffoldDirectories($stewardPath, $stewardName);
            $this->createFiles($stewardPath, $stewardName);
        } catch (\Throwable $exception) {
            $this->components->error("Steward creation failed: {$exception->getMessage()}");
            $this->rollbackScaffold($stewardPath);
            return self::FAILURE;
        }

        $this->newLine();
        module_registry()->flush();
        $this->dumpingComposer();

        $this->output->getFormatter()->setStyle('success', new OutputFormatterStyle('black', 'blue', ['bold']));
        $this->newLine();

        $this->info("<success>SUCCESS</success> $stewardName created successfully.");
        return self::SUCCESS;
    }


    private function createFiles(string $path, string $stewardName): void
    {
        $namespace = Module::stewardNamespace();
        $modulePath = Module::stewardPath(absolute: false);

        $this->line(' └─ making files');

        $this->generateFile(
            'stubs/steward/composer.stub',
            [
                '{{ moduleLowerName }}' => strtolower($stewardName),
                '{{ moduleName }}'      => $stewardName,
                '{{ modulePath }}'      => str_replace('\\', '/', $modulePath),
                '{{ namespace }}'       => str_replace('\\', '\\\\', $namespace),
            ],
            "{$path}/composer.json",
        );

        $this->generateFile(
            'stubs/steward/provider-steward.stub',
            [
                '{{ namespace }}'       => "{$namespace}\\App\\Providers",
                '{{ class }}'           => "{$stewardName}ServiceProvider",
                '{{ module }}'          => $stewardName,
                '{{ moduleLowerName }}' => strtolower($stewardName),
            ],
            "{$path}/app/Providers/StewardServiceProvider.php",
        );

        $this->generateFile(
            'stubs/steward/provider-modules-hq.stub',
            [
                '{{ namespace }}'       => "{$namespace}\\App\\Providers",
                '{{ class }}'           => 'ModulesHeadquarterServiceProvider',
                '{{ module }}'          => $stewardName,
                '{{ moduleLowerName }}' => strtolower($stewardName),
            ],
            "{$path}/app/Providers/ModulesHeadquarterServiceProvider.php",
        );

        $this->generateFile(
            'stubs/steward/provider-route.stub',
            [
                '{{ namespace }}'       => "{$namespace}\\App\\Providers",
                '{{ class }}'           => 'RoutesHeadquarterServiceProvider',
                '{{ module }}'          => $stewardName,
                '{{ moduleLowerName }}' => strtolower($stewardName),
            ],
            "{$path}/app/Providers/RoutesHeadquarterServiceProvider.php",
        );

        $this->generateFile(
            'stubs/provider-event.stub',
            [
                '{{ namespace }}'       => "{$namespace}\\App\\Providers",
                '{{ class }}'           => 'EventServiceProvider',
                '{{ moduleLowerName }}' => strtolower($stewardName),
                '{{ module }}'          => $stewardName,
            ],
            "{$path}/app/Providers/EventServiceProvider.php",
        );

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
                '{{ module }}' => $stewardName,
            ],
            "{$path}/config/config.php",
        );

        $this->generateFile(
            'stubs/js.stub',
            [],
            "{$path}/resources/js/app.js"
        );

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
                '{{ module }}' => strtolower($stewardName),
            ],
            "{$path}/routes/web.php",
        );

        $this->generateFile(
            'stubs/seeder.stub',
            [
                '{{ module }}'    => strtolower($stewardName),
                '{{ namespace }}' => "{$namespace}\\Database\\Seeders",
                '{{ class }}'     => "{$stewardName}DatabaseSeeder",
            ],
            "{$path}/database/seeders/{$stewardName}DatabaseSeeder.php",
        );

        $this->generateFile(
            'stubs/info.stub',
            [
                '{{ name }}'      => $stewardName,
                '{{ alias }}'     => strtolower($stewardName),
                '{{ providers }}' => str_replace('\\', '\\\\', "$namespace\\App\\Providers\\".$stewardName.'ServiceProvider'),
            ],
            "{$path}/info.json",
        );
    }


    private function generateFile(string $stub, array $replacements, string $destination): void
    {
        $this->generateScaffoldFile($stub, $replacements, $destination);
    }

    protected function getArguments(): array
    {
        return [];
    }

}
