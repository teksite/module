<?php

namespace Teksite\Module\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Teksite\Module\Exception\ModuleDependencyException;
use Teksite\Module\Registry\DependencyResolver;

final class DependencyResolverTest extends TestCase
{
    public function test_independent_modules_keep_their_order(): void
    {
        $order = (new DependencyResolver())->sort(['B' => [], 'A' => [], 'C' => []]);

        self::assertSame(['B', 'A', 'C'], $order);
    }

    public function test_dependencies_come_first(): void
    {
        $order = (new DependencyResolver())->sort(['Page' => ['Blog'], 'Blog' => ['Core'], 'Core' => []]);

        self::assertSame(['Core', 'Blog', 'Page'], $order);
    }

    public function test_unknown_dependencies_are_ignored(): void
    {
        $order = (new DependencyResolver())->sort(['Page' => ['Missing']]);

        self::assertSame(['Page'], $order);
    }

    public function test_a_cycle_is_reported_with_its_path(): void
    {
        $this->expectException(ModuleDependencyException::class);
        $this->expectExceptionMessage('A -> B -> A');

        (new DependencyResolver())->sort(['A' => ['B'], 'B' => ['A']]);
    }

    public function test_a_module_requiring_itself_is_a_cycle(): void
    {
        $this->expectException(ModuleDependencyException::class);

        (new DependencyResolver())->sort(['A' => ['A']]);
    }
}
