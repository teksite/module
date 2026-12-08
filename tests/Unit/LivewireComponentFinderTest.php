<?php

namespace Teksite\Module\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Teksite\Module\Support\LivewireComponentFinder;

final class LivewireComponentFinderTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'livewire_finder_'.bin2hex(random_bytes(6));
        mkdir($this->directory.'/Post', 0755, true);
        mkdir($this->directory.'/Forms', 0755, true);
    }

    protected function tearDown(): void
    {
        foreach (['/Post', '/Forms', ''] as $suffix) {
            foreach (glob($this->directory.$suffix.'/*.php') ?: [] as $file) {
                @unlink($file);
            }

            @rmdir($this->directory.$suffix);
        }
    }

    public function test_it_finds_concrete_components_and_builds_kebab_case_names(): void
    {
        file_put_contents($this->directory.'/Counter.php', "<?php\nnamespace A;\nclass Counter extends \\Livewire\\Component {}\n");
        file_put_contents($this->directory.'/Post/CreatePost.php', "<?php\nnamespace A\\Post;\nfinal class CreatePost extends \\Livewire\\Component {}\n");

        $components = LivewireComponentFinder::find($this->directory, 'Lareon\\Modules\\Blog\\App\\Livewire');

        self::assertSame([
            'counter'          => 'Lareon\\Modules\\Blog\\App\\Livewire\\Counter',
            'post.create-post' => 'Lareon\\Modules\\Blog\\App\\Livewire\\Post\\CreatePost',
        ], $components);
    }

    public function test_it_skips_abstract_classes_traits_and_excluded_directories(): void
    {
        file_put_contents($this->directory.'/BaseComponent.php', "<?php\nabstract class BaseComponent {}\n");
        file_put_contents($this->directory.'/Sortable.php', "<?php\ntrait Sortable {}\n");
        file_put_contents($this->directory.'/Forms/PostForm.php', "<?php\nclass PostForm {}\n");
        file_put_contents($this->directory.'/Real.php', "<?php\nclass Real {}\n");

        $components = LivewireComponentFinder::find($this->directory, 'N', ['Forms']);

        self::assertSame(['real' => 'N\\Real'], $components);
    }

    public function test_a_file_whose_class_name_differs_is_not_a_component(): void
    {
        file_put_contents($this->directory.'/Counter.php', "<?php\nclass SomethingElse {}\n");

        self::assertSame([], LivewireComponentFinder::find($this->directory, 'N'));
    }

    public function test_a_missing_directory_yields_nothing(): void
    {
        self::assertSame([], LivewireComponentFinder::find($this->directory.'/missing', 'N'));
    }
}
