<?php

namespace Teksite\Module\Tests\Feature;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Teksite\Module\Tests\TestCase;

final class GeneratorHardeningTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Process::fake();

        $this->artisan('module:make', ['name' => 'Blog'])->assertExitCode(0);
    }

    public function test_a_hostile_psr4_prefix_in_composer_json_is_rejected(): void
    {
        File::put(module_path('Blog', 'composer.json'), json_encode([
            'autoload' => ['psr-4' => ["Evil;\nsystem('x');//\\" => 'app/']],
        ], JSON_THROW_ON_ERROR));

        $this->artisan('module:make-provider', ['name' => 'ExtraServiceProvider', 'module' => 'Blog'])
             ->assertExitCode(1);

        self::assertFileDoesNotExist(module_path('Blog', 'app/Providers/ExtraServiceProvider.php'));
    }

    public function test_a_psr4_entry_that_leaves_no_namespace_is_rejected(): void
    {
        File::put(module_path('Blog', 'composer.json'), json_encode([
            'autoload' => ['psr-4' => ['' => 'app/Providers/']],
        ], JSON_THROW_ON_ERROR));

        $this->artisan('module:make-provider', ['name' => 'ExtraServiceProvider', 'module' => 'Blog'])
             ->assertExitCode(1);

        self::assertFileDoesNotExist(module_path('Blog', 'app/Providers/ExtraServiceProvider.php'));
    }

    public function test_a_missing_composer_json_fails_cleanly(): void
    {
        File::delete(module_path('Blog', 'composer.json'));

        $this->artisan('module:make-provider', ['name' => 'ExtraServiceProvider', 'module' => 'Blog'])
             ->assertExitCode(1);
    }

    public function test_an_invalid_view_extension_fails_cleanly(): void
    {
        $this->artisan('module:make-view', ['name' => 'home', 'module' => 'Blog', '--extension' => '../x'])
             ->assertExitCode(1);
    }

    public function test_a_reserved_word_is_rejected_as_a_livewire_class_name(): void
    {
        $this->artisan('module:livewire', ['name' => 'list', 'module' => 'Blog', '--class' => true])
             ->assertExitCode(1);
    }

    public function test_the_php_suffix_does_not_leak_into_the_factory_reference_of_a_model(): void
    {
        $this->artisan('module:make-model', ['name' => 'Post.php', 'module' => 'Blog', '--factory' => true])
             ->assertExitCode(0);

        $model = (string)file_get_contents(module_path('Blog', 'app/Models/Post.php'));

        self::assertStringNotContainsString('.php', $model);
    }


    public function test_a_php_suffix_does_not_produce_a_misnamed_factory_file(): void
    {
        $this->artisan('module:make-model', ['name' => 'Post.php', 'module' => 'Blog', '--factory' => true])
             ->assertExitCode(0);

        self::assertFileExists(module_path('Blog', 'database/factories/PostFactory.php'));
        self::assertFileDoesNotExist(module_path('Blog', 'database/factories/Post.phpFactory.php'));
    }

    public function test_an_existing_mail_view_is_kept_without_force_and_replaced_with_it(): void
    {
        $this->artisan('module:make-mail', ['name' => 'Welcome', 'module' => 'Blog', '--markdown' => true])
             ->assertExitCode(0);

        $view = module_view_path('Blog', true).DIRECTORY_SEPARATOR.'mail'.DIRECTORY_SEPARATOR.'welcome.blade.php';

        self::assertFileExists($view);

        file_put_contents($view, 'custom content');
        unlink(module_path('Blog', 'app/Mail/Welcome.php'));

        $this->artisan('module:make-mail', ['name' => 'Welcome', 'module' => 'Blog', '--markdown' => true])
             ->assertExitCode(0);

        self::assertSame('custom content', file_get_contents($view));

        unlink(module_path('Blog', 'app/Mail/Welcome.php'));

        $this->artisan('module:make-mail', ['name' => 'Welcome', 'module' => 'Blog', '--markdown' => true, '--force' => true])
             ->assertExitCode(0);

        self::assertNotSame('custom content', file_get_contents($view));
    }

    public function test_a_mail_view_is_not_written_through_a_symlink_that_leaves_the_module(): void
    {
        $outside = sys_get_temp_dir().DIRECTORY_SEPARATOR.'teksite_outside_'.bin2hex(random_bytes(4));
        mkdir($outside, 0755, true);

        $views = module_view_path('Blog', true);

        File::deleteDirectory($views);
        File::ensureDirectoryExists(dirname($views));

        if (!@symlink($outside, $views)) {
            File::deleteDirectory($outside);
            self::markTestSkipped('Symlinks are not available in this environment.');
        }

        try {
            $this->artisan('module:make-mail', ['name' => 'Welcome', 'module' => 'Blog', '--markdown' => true])
                 ->assertExitCode(1);

            self::assertSame([], glob($outside.'/*') ?: []);
        } finally {
            @unlink($views);
            @rmdir($views);
            File::deleteDirectory($outside);
        }
    }

    public function test_a_component_view_is_written_where_the_component_class_looks_for_it(): void
    {
        $this->artisan('module:make-component', ['name' => 'Alert', 'module' => 'Blog'])
             ->assertExitCode(0);

        $class = (string)file_get_contents(module_path('Blog', 'app/View/Components/Alert.php'));

        self::assertStringContainsString('blog::components.alert', $class);
        self::assertFileExists(module_view_path('Blog', true).DIRECTORY_SEPARATOR.'components'.DIRECTORY_SEPARATOR.'alert.blade.php');
    }

    public function test_a_migration_table_with_a_quote_is_rejected(): void
    {
        $this->artisan('module:make-migration', [
            'name'     => 'create_posts_table',
            'module'   => 'Blog',
            '--create' => "posts'); evil(); //",
        ])->assertExitCode(1);
    }

    public function test_a_migration_name_with_unsafe_characters_is_rejected(): void
    {
        $this->artisan('module:make-migration', ['name' => 'create posts.table', 'module' => 'Blog'])
             ->assertExitCode(1);
    }

    public function test_the_config_make_alias_reaches_this_package(): void
    {
        $this->artisan('config:make', ['name' => 'extra', 'module' => 'Blog'])
             ->assertExitCode(0);

        self::assertFileExists(module_path('Blog', 'config/extra.php'));

    }
}
