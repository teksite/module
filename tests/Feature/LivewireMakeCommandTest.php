<?php

namespace Teksite\Module\Tests\Feature;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Teksite\Module\Tests\TestCase;

final class LivewireMakeCommandTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Process::fake();

        $this->artisan('module:make', ['name' => 'Blog'])->assertExitCode(0);
    }

    public function test_it_creates_a_class_component_with_its_view(): void
    {
        $this->artisan('module:livewire', ['name' => 'post.create', 'module' => 'Blog', '--class' => true])->assertExitCode(0);

        $class = module_path('Blog', 'app/Livewire/Post/Create.php');

        self::assertFileExists($class);
        self::assertStringContainsString('namespace Lareon\\Modules\\Blog\\App\\Livewire\\Post;', File::get($class));
        self::assertStringContainsString("view('blog::livewire.post.create')", File::get($class));
        self::assertFileExists(module_path('Blog', 'resources/views/livewire/post/create.blade.php'));
    }

    public function test_an_inline_class_component_has_no_view_file(): void
    {
        $this->artisan('module:livewire', ['name' => 'counter', 'module' => 'Blog', '--class' => true, '--inline' => true])->assertExitCode(0);

        self::assertFileExists(module_path('Blog', 'app/Livewire/Counter.php'));
        self::assertFileDoesNotExist(module_path('Blog', 'resources/views/livewire/counter.blade.php'));
    }

    public function test_it_creates_a_single_file_component(): void
    {
        $this->artisan('module:livewire', ['name' => 'counter', 'module' => 'Blog', '--sfc' => true])->assertExitCode(0);

        $file = module_path('Blog', 'resources/views/livewire/counter.blade.php');

        self::assertFileExists($file);
        self::assertStringContainsString('new class extends Component', File::get($file));
    }

    public function test_the_emoji_prefix_is_optional(): void
    {
        $this->artisan('module:livewire', ['name' => 'counter', 'module' => 'Blog', '--sfc' => true, '--emoji' => 'true'])->assertExitCode(0);

        self::assertFileExists(module_path('Blog', 'resources/views/livewire/⚡counter.blade.php'));
    }

    public function test_it_creates_a_multi_file_component_with_its_extra_files(): void
    {
        $this->artisan('module:livewire', [
            'name' => 'post.card', 'module' => 'Blog', '--mfc' => true, '--css' => true, '--js' => true, '--test' => true,
        ])->assertExitCode(0);

        $directory = 'resources/views/livewire/post/card';

        foreach (['card.php', 'card.blade.php', 'card.css', 'card.js', 'card.test.php'] as $file) {
            self::assertFileExists(module_path('Blog', "{$directory}/{$file}"));
        }

        self::assertStringContainsString("'blog::post.card'", File::get(module_path('Blog', "{$directory}/card.test.php")));
    }

    public function test_the_page_option_uses_the_pages_directory(): void
    {
        $this->artisan('module:livewire', ['name' => 'dashboard', 'module' => 'Blog', '--class' => true, '--page' => true])->assertExitCode(0);

        self::assertFileExists(module_path('Blog', 'app/Livewire/Pages/Dashboard.php'));
    }

    public function test_it_creates_a_phpunit_test_for_a_class_component(): void
    {
        $this->artisan('module:livewire', ['name' => 'counter', 'module' => 'Blog', '--class' => true, '--test' => true, '--phpunit' => true])->assertExitCode(0);

        $test = module_path('Blog', 'tests/Feature/Livewire/CounterTest.php');

        self::assertFileExists($test);
        self::assertStringContainsString('Livewire::test(\\Lareon\\Modules\\Blog\\App\\Livewire\\Counter::class)', File::get($test));
    }

    public function test_it_refuses_conflicting_formats_and_hostile_names(): void
    {
        $this->artisan('module:livewire', ['name' => 'counter', 'module' => 'Blog', '--sfc' => true, '--mfc' => true])->assertExitCode(1);
        $this->artisan('module:livewire', ['name' => '../../evil', 'module' => 'Blog', '--class' => true])->assertExitCode(1);
        $this->artisan('module:livewire', ['name' => 'counter', 'module' => 'Blog', '--sfc' => true, '--inline' => true])->assertExitCode(1);
    }

    public function test_it_does_not_overwrite_without_force(): void
    {
        $this->artisan('module:livewire', ['name' => 'counter', 'module' => 'Blog', '--class' => true])->assertExitCode(0);
        $this->artisan('module:livewire', ['name' => 'counter', 'module' => 'Blog', '--class' => true])->assertExitCode(1);
    }

    public function test_it_creates_forms_attributes_and_layouts(): void
    {
        $this->artisan('module:livewire-form', ['name' => 'PostForm', 'module' => 'Blog'])->assertExitCode(0);
        $this->artisan('module:livewire-attribute', ['name' => 'Tracked', 'module' => 'Blog'])->assertExitCode(0);
        $this->artisan('module:livewire-layout', ['name' => 'app', 'module' => 'Blog'])->assertExitCode(0);

        self::assertStringContainsString('namespace Lareon\\Modules\\Blog\\App\\Livewire\\Forms;', File::get(module_path('Blog', 'app/Livewire/Forms/PostForm.php')));
        self::assertFileExists(module_path('Blog', 'app/Livewire/Attributes/Tracked.php'));
        self::assertFileExists(module_path('Blog', 'resources/views/components/layouts/app.blade.php'));
    }
}
