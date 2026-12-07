<?php

namespace Teksite\Module\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Teksite\Module\Support\StubLocator;

final class StubLocatorTest extends TestCase
{
    private string $package;

    private string $override;

    protected function setUp(): void
    {
        $id = bin2hex(random_bytes(6));
        $this->package = sys_get_temp_dir().DIRECTORY_SEPARATOR.'stubs_package_'.$id;
        $this->override = sys_get_temp_dir().DIRECTORY_SEPARATOR.'stubs_override_'.$id;

        mkdir($this->package.'/stubs', 0755, true);
        mkdir($this->override, 0755, true);

        file_put_contents($this->package.'/stubs/model.stub', 'package');
    }

    protected function tearDown(): void
    {
        @unlink($this->package.'/stubs/model.stub');
        @unlink($this->override.'/model.stub');
        @rmdir($this->package.'/stubs');
        @rmdir($this->package);
        @rmdir($this->override);
    }

    public function test_it_falls_back_to_the_package_stub(): void
    {
        self::assertSame(
            $this->package.'/stubs/model.stub',
            StubLocator::locate('stubs/model.stub', $this->package, $this->override),
        );
    }

    public function test_an_application_stub_wins(): void
    {
        file_put_contents($this->override.'/model.stub', 'override');

        self::assertSame(
            $this->override.'/model.stub',
            StubLocator::locate('stubs/model.stub', $this->package, $this->override),
        );
    }

    public function test_it_never_climbs_out_of_the_stub_directories(): void
    {
        self::assertNull(StubLocator::locate('stubs/../../etc/passwd', $this->package, $this->override));
        self::assertNull(StubLocator::locate("stubs/model.stub\0", $this->package, $this->override));
    }

    public function test_a_missing_stub_returns_null(): void
    {
        self::assertNull(StubLocator::locate('stubs/missing.stub', $this->package, $this->override));
    }
}
