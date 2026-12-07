<?php

namespace Teksite\Module\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Teksite\Module\Autoload\ModuleAutoloader;

final class ModuleAutoloaderTest extends TestCase
{
    private string $base;

    protected function setUp(): void
    {
        $this->base = sys_get_temp_dir().DIRECTORY_SEPARATOR.'autoloader_'.bin2hex(random_bytes(6));
        mkdir($this->base.'/mods/Demo/app', 0755, true);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->base.'/mods/Demo/app/*') ?: [] as $file) {
            @unlink($file);
        }

        @rmdir($this->base.'/mods/Demo/app');
        @rmdir($this->base.'/mods/Demo');
        @rmdir($this->base.'/mods');
        @rmdir($this->base);
    }

    public function test_it_loads_a_class_from_a_psr4_directory(): void
    {
        $namespace = 'AutoloaderFixture'.bin2hex(random_bytes(4));

        file_put_contents($this->base.'/mods/Demo/app/Widget.php', "<?php\nnamespace {$namespace}\\App;\nfinal class Widget {}\n");

        $loader = new ModuleAutoloader($this->base);
        $loader->addMap([$namespace.'\\App\\' => ['mods/Demo/app']]);
        $loader->register(false);

        self::assertTrue(class_exists($namespace.'\\App\\Widget'));
    }

    public function test_it_ignores_classes_outside_its_prefixes(): void
    {
        $loader = new ModuleAutoloader($this->base);
        $loader->addMap(['NotUsed\\Prefix\\' => ['mods/Demo/app']]);

        $loader->load('Other\\Namespace\\Thing');

        self::assertFalse(class_exists('Other\\Namespace\\Thing', false));
    }
}
