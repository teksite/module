<?php



namespace Teksite\Module\Tests;

use Illuminate\Support\Facades\File;
use Orchestra\Testbench\TestCase as Orchestra;
use Teksite\Module\ModuleServiceProvider;

abstract class TestCase extends Orchestra
{
    /** Directory (relative to the project root) used as the "lareon" main path of the test. */
    protected string $mainPath;

    /** Temporary directory holding the registry file and the compiled manifest. */
    protected string $sandbox;

    protected function getPackageProviders($app): array
    {
        return [ModuleServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $id = bin2hex(random_bytes(6));

        $this->mainPath = 'storage/framework/testing/lareon_'.$id;
        $this->sandbox = sys_get_temp_dir().DIRECTORY_SEPARATOR.'teksite_module_'.$id;

        mkdir($this->sandbox.'/bootstrap/cache', 0755, true);

        $app['config']->set('modules.main_path', $this->mainPath);
        $app['config']->set('modules.registration_modules_file', $this->sandbox.'/bootstrap/modules.php');
        $app['config']->set('modules.cache_file', $this->sandbox.'/bootstrap/cache/modules.php');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(base_path($this->mainPath));
        File::deleteDirectory($this->sandbox);

        parent::tearDown();
    }

    /**
     * Create a module directory with an info.json.
     *
     * @param array<string, mixed> $info
     */
    protected function writeInfo(string $module, array $info): void
    {
        $path = module_path($module, 'info.json');

        File::ensureDirectoryExists(dirname($path));
        File::put($path, json_encode($info, JSON_THROW_ON_ERROR));
    }
}
