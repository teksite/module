<?php

namespace Teksite\Module\Providers\Support;

use Exception;

class SelfModuleServiceProvider extends BaseModuleServiceProvider
{
    /**
     *  module type (self|steward)
     */
    protected string $type = 'self';

    /**
     * @throws Exception
     */
    public function boot(): void
    {
        $this->bootCommands();
        $this->bootCommandSchedules();
        $this->bootTranslations();
        $this->bootConfig();
        $this->bootViews();
        $this->bootLivewireComponents();
        $this->bootMigrations();
    }
}
