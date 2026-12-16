<?php

namespace Teksite\Module\Console\Module;

use Illuminate\Console\Command;
use Teksite\Module\Registry\ModuleRegistry;

class ModuleClearCommand extends Command
{
    protected $name = 'module:clear';

    protected $description = 'Remove the compiled modules manifest (also run by "optimize:clear")';

    public function handle(ModuleRegistry $registry): int
    {
        $registry->clearCompiled();

        $this->components->info('Compiled modules manifest removed.');

        return self::SUCCESS;
    }
}
