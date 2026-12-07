<?php

namespace Teksite\Module\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Teksite\Module\Exception\InvalidModuleNameException;
use Teksite\Module\Support\ModuleName;

final class ModuleNameTest extends TestCase
{
    public function test_it_normalises_valid_input_to_studly_case(): void
    {
        self::assertSame('MyBlog', ModuleName::fromInput('my-blog')->value);
        self::assertSame('Blog', ModuleName::fromInput('  blog ')->value);
    }

    #[DataProvider('invalidInputs')]
    public function test_it_rejects_invalid_input(string $input): void
    {
        $this->expectException(InvalidModuleNameException::class);

        ModuleName::fromInput($input);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidInputs(): array
    {
        return [
            'empty'               => [''],
            'path traversal'      => ['../../app'],
            'separator'           => ['Foo/Bar'],
            'digits'              => ['Blog1'],
            'reserved'            => ['steward'],
            'reserved upper case' => ['STEWARD'],
            'reserved mixed case' => ['sTeWaRd'],
            'reserved vendor'     => ['Lareon'],
            'too long'            => [str_repeat('a', 65)],
        ];
    }

    public function test_reserved_check_is_case_insensitive(): void
    {
        self::assertTrue(ModuleName::isReserved('Steward'));
        self::assertTrue(ModuleName::isReserved('LAREON'));
        self::assertFalse(ModuleName::isReserved('Blog'));
    }
}
