<?php

namespace Teksite\Module\Console\Module;

use Illuminate\Console\Command;
use Illuminate\Contracts\Filesystem\FileNotFoundException;
use Illuminate\Support\Facades\File;
use Symfony\Component\Console\Input\InputOption;
use Teksite\Module\Console\Module\traits\ModuleGeneratorCommandTrait;
use Teksite\Module\Exception\InvalidModuleNameException;
use Teksite\Module\Facade\Module;
use Teksite\Module\Support\ModuleName;
use Teksite\Module\Support\ProviderSourceInspector;

class ModuleScanCommand extends Command
{
    use ModuleGeneratorCommandTrait;

    /**
     * Provider base classes shipped by this package, mapped to the module type
     * they imply when the provider does not declare $type itself.
     */
    private const PARENT_TYPES = [
        'Teksite\\Module\\Providers\\Support\\SelfModuleServiceProvider' => 'self',
        'Teksite\\Module\\Providers\\Support\\StewardMangedModuleServiceProvider' => 'steward',
        'Teksite\\Module\\Providers\\Support\\BaseModuleServiceProvider' => 'self',
    ];

    protected $name = 'module:scan';

    protected $description = 'scan and register widowed modules';

    protected string $type = 'Module';

    /**
     * @throws \Exception
     */
    public function handle(): int
    {
        $this->newLine();
        $widowedModules = $this->getWidowModules();

        if ($widowedModules === []) {
            $this->line('<fg=yellow>** all modules has been registered already, nothing to scan **</>');
            $this->newLine();

            return self::SUCCESS;
        }

        $this->line('** some directories have been found: '.implode(', ', $widowedModules));
        $this->line('** now we are trying to validate and register them (provider files are inspected, never executed)');
        $this->newLine();

        $active = filter_var($this->option('active'), FILTER_VALIDATE_BOOLEAN);
        $registered = 0;
        $failed = 0;

        foreach ($widowedModules as $directory) {
            $this->line("scan <fg=cyan;options=bold>{$directory}</> ...");

            $module = $this->validDirectoryName($directory);
            $type = $module === null ? null : $this->detectModuleType($module);

            if ($module === null || $type === null) {
                $failed++;

                continue;
            }

            $this->registerModule($module, $type, $active);

            $this->components->twoColumnDetail("<fg=green> └─ $module is registered</>", '<fg=green;options=bold>✓ DONE</>');
            $registered++;
        }

        $this->newLine();

        if ($registered > 0) {
            $this->dumpingComposer();
        }

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }

    /**
     * The directory name is both the registry key and part of the provider
     * namespace, so it must already be a valid StudlyCase module name.
     */
    private function validDirectoryName(string $directory): ?string
    {
        try {
            $name = ModuleName::fromInput($directory);
        } catch (InvalidModuleNameException $exception) {
            $this->components->twoColumnDetail($directory, '<fg=red>✗ '.$exception->getMessage().'</>');

            return null;
        }

        if ($name->value !== $directory) {
            $this->components->twoColumnDetail($directory, "<fg=red>✗ rename the directory to {$name->value}</>");

            return null;
        }

        return $name->value;
    }

    /**
     * @throws FileNotFoundException
     */
    private function detectModuleType(string $module): ?string
    {
        $providerPath = module_path($module, "app/Providers/{$module}ServiceProvider.php");

        if (! File::exists($providerPath)) {
            $this->components->twoColumnDetail("{$module}ServiceProvider.php", '<fg=red>✗file can not be found</>');

            return null;
        }

        $expectedClass = module_namespace($module).'\\App\\Providers\\'.$module.'ServiceProvider';

        $info = (new ProviderSourceInspector)->inspect(File::get($providerPath));

        $declaredClass = $info['class'] === null
            ? null
            : ($info['namespace'] === null ? '' : $info['namespace'].'\\').$info['class'];

        if ($declaredClass !== $expectedClass) {
            $this->components->twoColumnDetail($expectedClass, '<fg=red>✗class is not declared in the provider file</>');

            return null;
        }

        $type = $info['type'] ?? self::PARENT_TYPES[$info['parent'] ?? ''] ?? null;

        if (! in_array($type, ['steward', 'self'], true)) {
            $this->components->twoColumnDetail($expectedClass, '<fg=red>✗module type is not valid or can not be detected</>');
            $this->line("<fg=gray>extend SelfModuleServiceProvider / StewardMangedModuleServiceProvider, or declare: protected string \$type = 'self' | 'steward';</>");

            return null;
        }

        return $type;
    }

    /**
     * @return list<string>
     */
    private function getWidowModules(): array
    {
        $modulesBasePath = module_path();

        if (! File::isDirectory($modulesBasePath)) {
            return [];
        }

        $registeredModules = get_modules_name();
        $widowed = [];

        foreach (File::directories($modulesBasePath) as $directory) {
            $name = basename($directory);

            if (str_starts_with($name, '.') || in_array($name, $registeredModules, true)) {
                continue;
            }

            $widowed[] = $name;
        }

        sort($widowed);

        return $widowed;
    }

    protected function getArguments(): array
    {
        return [];
    }

    protected function getOptions(): array
    {
        return [
            ['active', null, InputOption::VALUE_OPTIONAL, 'activate modules while scanning (true or false | default : false)'],
        ];
    }
}
