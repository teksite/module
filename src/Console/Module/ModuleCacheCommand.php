<?php

namespace Teksite\Module\Console\Module;

use Illuminate\Console\Command;
use Teksite\Module\Exception\InvalidManifestException;
use Teksite\Module\Exception\ModuleDependencyException;
use Teksite\Module\Registry\ModuleRegistry;

class ModuleCacheCommand extends Command
{
    protected $name        = 'module:cache';
    protected $description = 'Validate the modules and cache the compiled manifest (also run by "optimize")';

    public function handle(ModuleRegistry $registry): int
    {
        try {
            $manifest = $registry->compile();
        } catch (InvalidManifestException|ModuleDependencyException $exception) {
            $registry->clearCompiled();
            $this->components->error($exception->getMessage());
            return self::FAILURE;
        }

        $this->components->info(sprintf('Modules cached successfully (%d modules).', count($manifest['modules'])));

        return self::SUCCESS;
    }
}
