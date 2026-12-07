<?php

namespace Teksite\Module\Tests\Feature;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Teksite\Module\Tests\TestCase;

final class ModuleCommandsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Process::fake();
    }

    public function test_module_make_creates_and_registers_a_module(): void
    {
        $this->artisan('module:make', ['name' => 'Blog'])->assertExitCode(0);

        self::assertFileExists(module_path('Blog', 'app/Providers/BlogServiceProvider.php'));
        self::assertFileExists(module_path('Blog', 'database/seeders/BlogDatabaseSeeder.php'));
        self::assertFileExists(module_path('Blog', 'info.json'));
        self::assertTrue(module_registry()->has('Blog'));
        self::assertTrue(module_registry()->isEnabled('Blog'));
    }

    public function test_module_make_rejects_a_hostile_name(): void
    {
        $this->artisan('module:make', ['name' => '../../app'])->assertExitCode(1);

        self::assertSame([], module_registry()->all());
    }

    public function test_module_make_rejects_reserved_names_in_any_case(): void
    {
        $this->artisan('module:make', ['name' => 'STEWARD'])->assertExitCode(1);
    }

    public function test_module_disable_and_enable(): void
    {
        $this->artisan('module:make', ['name' => 'Blog'])->assertExitCode(0);

        $this->artisan('module:disable', ['name' => 'Blog'])->assertExitCode(0);
        self::assertFalse(module_registry()->isEnabled('Blog'));

        $this->artisan('module:enable', ['name' => 'Blog'])->assertExitCode(0);
        self::assertTrue(module_registry()->isEnabled('Blog'));
    }

    public function test_module_delete_removes_the_module(): void
    {
        $this->artisan('module:make', ['name' => 'Blog'])->assertExitCode(0);

        $this->artisan('module:delete', ['name' => ['Blog'], '--all' => true,'--no-rollback' => true,])->assertExitCode(0);

        self::assertDirectoryDoesNotExist(module_path('Blog'));
        self::assertFalse(module_registry()->has('Blog'));
    }

    public function test_module_delete_removes_several_modules_without_resurrecting_any(): void
    {
        $this->artisan('module:make', ['name' => 'Blog'])->assertExitCode(0);
        $this->artisan('module:make', ['name' => 'Page'])->assertExitCode(0);

        $this->artisan('module:delete', ['name' => ['Blog', 'Page'], '--all' => true ,'--no-rollback' => true,])->assertExitCode(0);

        self::assertSame([], module_registry()->all());
        self::assertSame([], (require module_bootstrap_path()));
    }

    public function test_module_delete_never_leaves_the_modules_directory(): void
    {
        $sentinel = base_path('storage/framework/testing/sentinel_'.bin2hex(random_bytes(4)));
        File::ensureDirectoryExists($sentinel);

        $relative = '../../../../'.substr($sentinel, strlen(base_path()) + 1);

        $this->artisan('module:delete', ['name' => [$relative], '--all' => true ,'--no-rollback' => true,])->assertExitCode(1);

        self::assertDirectoryExists($sentinel);

        File::deleteDirectory($sentinel);
    }

    public function test_module_delete_refuses_a_module_that_another_module_requires(): void
    {
        $this->artisan('module:make', ['name' => 'Blog'])->assertExitCode(0);
        $this->artisan('module:make', ['name' => 'Page'])->assertExitCode(0);

        $this->writeInfo('Page', ['requires' => ['Blog']]);

        $this->artisan('module:delete', ['name' => ['Blog'], '--all' => true ,'--no-rollback' => true,])->assertExitCode(1);

        self::assertDirectoryExists(module_path('Blog'));
        self::assertTrue(module_registry()->has('Blog'));
    }

    public function test_module_scan_registers_a_provider_without_executing_it(): void
    {
        $directory = module_path('Ghost', 'app/Providers');
        File::ensureDirectoryExists($directory);

        File::put($directory.'/GhostServiceProvider.php', <<<'PHP'
<?php

namespace Lareon\Modules\Ghost\App\Providers;

use Teksite\Module\Providers\Support\SelfModuleServiceProvider;

file_put_contents(__DIR__.'/executed.txt', 'x');

class GhostServiceProvider extends SelfModuleServiceProvider
{
}
PHP);

        $this->artisan('module:scan')->assertExitCode(0);

        self::assertFileDoesNotExist($directory.'/executed.txt');
        self::assertTrue(module_registry()->has('Ghost'));
        self::assertSame('self', module_registry()->find('Ghost')?->type->value);
    }

    public function test_module_cache_and_clear(): void
    {
        $this->artisan('module:make', ['name' => 'Blog'])->assertExitCode(0);

        $this->artisan('module:cache')->assertExitCode(0);
        self::assertFileExists(module_manifest_cache_path());

        $this->artisan('module:clear')->assertExitCode(0);
        self::assertFileDoesNotExist(module_manifest_cache_path());
    }

    public function test_module_cache_fails_on_a_circular_dependency(): void
    {
        $this->artisan('module:make', ['name' => 'Alpha'])->assertExitCode(0);
        $this->artisan('module:make', ['name' => 'Beta'])->assertExitCode(0);

        $this->writeInfo('Alpha', ['requires' => ['Beta']]);
        $this->writeInfo('Beta', ['requires' => ['Alpha']]);

        $this->artisan('module:cache')->assertExitCode(1);
        self::assertFileDoesNotExist(module_manifest_cache_path());
    }
}
