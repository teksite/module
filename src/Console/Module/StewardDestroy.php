<?php

namespace Teksite\Module\Console\Module;

use Exception;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Formatter\OutputFormatterStyle;
use Teksite\Module\Console\Module\Traits\ModuleGeneratorCommandTrait;
use Teksite\Module\Exception\UnsafePathException;
use Teksite\Module\Support\PathGuard;

class StewardDestroy extends Command
{
    use ModuleGeneratorCommandTrait;

    protected $name = 'module:destroy:steward';

    protected $description = 'Remove the STEWARD module.';

    protected string $type = 'Module';

    protected array $dependantModules = [];

    /**
     * @throws Exception
     */
    public function handle(): int
    {
        $dryRun = (bool)$this->option('dry-run');

        if (!$dryRun && !$this->option('yes') && !$this->confirm('Are you sure you want to delete STEWARD? It may affect the application.', false)) {
            $this->line('Aborted.');
            return self::SUCCESS;
        }


        $stewardName = 'Steward';
        $stewardPath = steward_path();

        if (!File::isDirectory($stewardPath)) {
            $this->error("The {$stewardName} directory does not exist at {$stewardPath}.");
            return self::FAILURE;
        }

        try {
            PathGuard::assertInside($stewardPath, base_path());
            PathGuard::assertNotSymlink($stewardPath);
        } catch (UnsafePathException $exception) {
            $this->error($exception->getMessage());
            return self::FAILURE;
        }

        $this->newLine();

        $this->line($dryRun
            ? "Simulating removal of <fg=cyan;options=bold>{$stewardName}</>..."
            : "Removing <fg=cyan;options=bold>{$stewardName}</>...");

        $this->showStewardModules();

        if($this->dependantModules !== [] ){
            if (!$this->confirmForceDelete()) return self::FAILURE;
        }

        if ($dryRun) {
            $this->newLine();
            $this->info('<fg=yellow;options=bold>DRY-RUN</> No files or Composer configuration were changed.');
            return self::SUCCESS;
        }

        if (!File::deleteDirectory($stewardPath)) {
            $this->newLine();
            $this->error("FAILED: Something went wrong while deleting {$stewardName}.");

            return self::FAILURE;
        }

        module_registry()->flush();
        $this->dumpingComposer();
        $this->newLine();

        $this->output->getFormatter()->setStyle('success', new OutputFormatterStyle('black', 'blue', ['bold']));
        $this->info("<success>SUCCESS</success> {$stewardName} deleted successfully.");
        return self::SUCCESS;

    }

    private function showStewardModules(): void
    {
        $stewardModules = array_filter(
            get_modules(),
            static fn(array $module): bool => ($module['type'] ?? 'self') === 'steward',
        );

        $this->dependantModules = $stewardModules;
        if ($stewardModules === []) return;

        $this->newLine();
        $this->line('These modules work with Steward:');


        foreach (array_keys($stewardModules) as $name) {
            $this->line("  - {$name}");
        }
        $this->newLine();
    }

    protected function confirmForceDelete(): bool{

        $force = $this->option('force');
        if ($force) return true;

        if ($this->confirm('Are you sure you want to delete STEWARD? ')) return true;
        $this->line('Aborted.');
        return false;
    }

    protected function getOptions(): array
    {
        return [
            ['dry-run', null, InputOption::VALUE_NONE, 'Simulate deleting Steward without making any changes.'],
            ['yes', 'y', InputOption::VALUE_NONE, 'delete without confirmation.'],
            ['force', null, InputOption::VALUE_NONE, 'Force delete.'],
        ];
    }

    protected function getArguments(): array
    {
        return [];
    }
}
