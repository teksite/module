<?php

namespace Teksite\Module\Console\Module;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Console\Formatter\OutputFormatterStyle;
use Teksite\Module\Console\Module\traits\ModuleGeneratorCommandTrait;
use Teksite\Module\Facade\Module;

class ModuleDisableCommand extends Command
{
    use ModuleGeneratorCommandTrait;

    protected $name = 'module:disable';

    protected $description = 'disable the module';

    protected string $type = 'Module';

    public function handle(): int
    {
        $name = $this->resolveModuleName((string) $this->argument('name'));

        if ($name === null) {
            return self::FAILURE;
        }

        $moduleName = $name->value;
        $modulePath = $this->getModulePath($moduleName);

        $this->newLine();

        if (! $this->validating($moduleName, $modulePath)) {
            return self::FAILURE;
        }

        if (! $this->disableModule($moduleName)) {
            return self::FAILURE;
        }

        $this->output->getFormatter()->setStyle('success', new OutputFormatterStyle('black', 'blue', ['bold']));
        $this->newLine();

        $this->info("<success>SUCCESS</success> Module $moduleName is disabled successfully.");
        $this->newLine();

        return self::SUCCESS;

    }

    private function validating(string $moduleName, string $modulePath): bool
    {
        return $this->validateModuleState($moduleName, $modulePath, shouldAlreadyExist: true, shouldAlreadyBeRegistered: true);
    }

    private function disableModule(string $moduleName): bool
    {
        $this->warn("disabling $moduleName");

        try {
            Module::disable($moduleName);
            $this->components->twoColumnDetail('<fg=gray>  └─ updating bootstrap file</>', '<fg=green>✓ DONE</>');

            return true;
        } catch (\Throwable $exception) {
            Log::error($exception);
            $this->components->twoColumnDetail('<fg=gray>  └─ updating bootstrap file</>', '<fg=red>✗  failed</>');
            $this->error($exception->getMessage());

            return false;
        }
    }
}
