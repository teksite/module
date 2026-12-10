<?php

namespace Teksite\Module\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Teksite\Module\Exception\UnsafePathException;
use Teksite\Module\Support\PathGuard;

final class PathGuardTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'pathguard_'.bin2hex(random_bytes(6));
        mkdir($this->root, 0755, true);
    }

    protected function tearDown(): void
    {
        $this->removeTree($this->root);
    }

    public function test_it_normalises_safe_relative_paths(): void
    {
        $expected = 'Admin'.DIRECTORY_SEPARATOR.'UserController';

        self::assertSame($expected, PathGuard::assertSafeRelativePath('Admin/UserController'));
        self::assertSame($expected, PathGuard::assertSafeRelativePath('Admin\\UserController'));
        self::assertSame($expected, PathGuard::assertSafeRelativePath('Admin//UserController/'));
        self::assertSame('user-profile', PathGuard::assertSafeRelativePath('user-profile'));
        self::assertSame('app.settings', PathGuard::assertSafeRelativePath('app.settings'));
    }

    #[DataProvider('unsafePaths')]
    public function test_it_rejects_unsafe_relative_paths(string $path): void
    {
        $this->expectException(UnsafePathException::class);

        PathGuard::assertSafeRelativePath($path);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function unsafePaths(): array
    {
        return [
            'parent segment'  => ['../x'],
            'inner parent'    => ['a/../b'],
            'absolute unix'   => ['/etc/passwd'],
            'absolute win'    => ['C:\\Windows'],
            'hidden segment'  => ['.hidden'],
            'null byte'       => ["a\0b"],
            'empty'           => [''],
            'only separators' => ['/'],
        ];
    }

    public function test_identifier_segments(): void
    {
        PathGuard::assertIdentifierSegments('Admin/UserController');

        $this->expectException(UnsafePathException::class);

        PathGuard::assertIdentifierSegments('Foo {} system(1); class Bar');
    }

    public function test_assert_inside_accepts_children_and_rejects_everything_else(): void
    {
        PathGuard::assertInside($this->root.'/Blog/app', $this->root);

        $this->expectException(UnsafePathException::class);

        PathGuard::assertInside($this->root.'/Blog/../../outside', $this->root);
    }

    public function test_assert_inside_accepts_windows_style_paths_with_either_separator(): void
    {
        $this->expectNotToPerformAssertions();

        PathGuard::assertInside('E:\\projects\\site\\lareon\\modules\\Post', 'E:\\projects\\site\\lareon\\modules');
        PathGuard::assertInside('E:/projects/site/lareon/modules/Post/app', 'E:\\projects\\site\\lareon\\modules');
    }

    public function test_assert_inside_ignores_letter_case_only_on_windows(): void
    {
        $path = 'e:/projects/site/lareon/modules/Post/app';
        $root = 'E:\\projects\\site\\lareon\\modules';

        if (DIRECTORY_SEPARATOR === '\\') {
            $this->expectNotToPerformAssertions();

            PathGuard::assertInside($path, $root);

            return;
        }

        // A case-sensitive filesystem treats a different case as a different directory.
        $this->expectException(UnsafePathException::class);

        PathGuard::assertInside($path, $root);
    }

    public function test_assert_inside_rejects_the_root_itself(): void
    {
        $this->expectException(UnsafePathException::class);

        PathGuard::assertInside($this->root, $this->root);
    }

    public function test_assert_inside_rejects_a_sibling_with_a_common_prefix(): void
    {
        $this->expectException(UnsafePathException::class);

        PathGuard::assertInside($this->root.'-evil/file', $this->root);
    }

    public function test_assert_inside_rejects_a_symlink_that_escapes_the_root(): void
    {
        $outside = $this->root.'-outside';
        mkdir($outside, 0755, true);

        try {
            if (!@symlink($outside, $this->root.'/link')) {
                self::markTestSkipped('Symlinks are not available in this environment.');
            }

            $this->expectException(UnsafePathException::class);

            PathGuard::assertInside($this->root.'/link/file.php', $this->root);
        } finally {
            $this->removeTree($outside);
        }
    }

    public function test_assert_not_symlink(): void
    {
        $target = $this->root.'/target';
        mkdir($target);

        PathGuard::assertNotSymlink($target);

        if (!@symlink($target, $this->root.'/link')) {
            self::markTestSkipped('Symlinks are not available in this environment.');
        }

        $this->expectException(UnsafePathException::class);

        PathGuard::assertNotSymlink($this->root.'/link');
    }

    private function removeTree(string $path): void
    {
        if (is_link($path) || is_file($path)) {
            @unlink($path);

            return;
        }

        if (!is_dir($path)) {
            return;
        }

        foreach (scandir($path) ?: [] as $entry) {
            if ($entry !== '.' && $entry !== '..') {
                $this->removeTree($path.DIRECTORY_SEPARATOR.$entry);
            }
        }

        @rmdir($path);
    }
}
