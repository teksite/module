<?php

namespace Teksite\Module\Tests\Feature;

use Teksite\Module\Enums\ModuleType;
use Teksite\Module\Exception\InvalidManifestException;
use Teksite\Module\Exception\ModuleDependencyException;
use Teksite\Module\Registry\ModuleRegistry;
use Teksite\Module\Tests\TestCase;

final class ModuleRegistryTest extends TestCase
{
    private function registry(): ModuleRegistry
    {
        return $this->app->make(ModuleRegistry::class);
    }

    private function provider(string $module): string
    {
        return "Lareon\\Modules\\{$module}\\App\\Providers\\{$module}ServiceProvider";
    }

    public function test_a_module_can_be_registered_disabled_enabled_and_removed(): void
    {
        $registry = $this->registry();

        $registry->register('Blog', $this->provider('Blog'), ModuleType::Standalone);

        self::assertTrue($registry->has('Blog'));
        self::assertTrue($registry->isEnabled('Blog'));

        $registry->setActive('Blog', false);
        self::assertFalse($registry->isEnabled('Blog'));
        self::assertArrayNotHasKey('Blog', $registry->enabled());

        $registry->setActive('Blog', true);
        self::assertTrue($registry->isEnabled('Blog'));

        $registry->unregister('Blog');
        self::assertFalse($registry->has('Blog'));
        self::assertNull($registry->isEnabled('Blog'));
    }

    public function test_the_registry_file_keeps_its_legacy_shape(): void
    {
        $this->registry()->register('Blog', $this->provider('Blog'), ModuleType::StewardManaged, false);

        $data = require module_bootstrap_path();

        self::assertSame([
            'Blog' => [
                'provider' => $this->provider('Blog'),
                'active'   => false,
                'type'     => 'steward',
            ],
        ], $data);
    }

    public function test_dependencies_decide_the_load_order(): void
    {
        $this->writeInfo('Page', ['requires' => ['Blog']]);
        $this->writeInfo('Blog', ['requires' => []]);

        $registry = $this->registry();
        $registry->register('Page', $this->provider('Page'), ModuleType::Standalone);
        $registry->register('Blog', $this->provider('Blog'), ModuleType::Standalone);

        self::assertSame(['Blog', 'Page'], array_keys($registry->all()));
        self::assertSame(['Blog', 'Page'], array_keys(get_modules()));
    }

    public function test_a_required_module_cannot_be_disabled(): void
    {
        $this->writeInfo('Page', ['requires' => ['Blog']]);

        $registry = $this->registry();
        $registry->register('Blog', $this->provider('Blog'), ModuleType::Standalone);
        $registry->register('Page', $this->provider('Page'), ModuleType::Standalone);

        $this->expectException(ModuleDependencyException::class);

        $registry->setActive('Blog', false);
    }

    public function test_a_module_cannot_be_enabled_while_its_requirement_is_disabled(): void
    {
        $this->writeInfo('Page', ['requires' => ['Blog']]);

        $registry = $this->registry();
        $registry->register('Blog', $this->provider('Blog'), ModuleType::Standalone, false);
        $registry->register('Page', $this->provider('Page'), ModuleType::Standalone, false);

        $this->expectException(ModuleDependencyException::class);

        $registry->setActive('Page', true);
    }

    public function test_compiling_writes_a_manifest_that_is_read_back_and_invalidated_by_writes(): void
    {
        $registry = $this->registry();
        $registry->register('Blog', $this->provider('Blog'), ModuleType::Standalone);

        $manifest = $registry->compile();

        self::assertArrayHasKey('Blog', $manifest['modules']);
        self::assertFileExists(module_manifest_cache_path());

        $registry->flush();
        self::assertSame(['Blog'], array_keys($registry->all()));
        self::assertNotEmpty($registry->find('Blog')?->psr4);

        $registry->register('Page', $this->provider('Page'), ModuleType::Standalone);
        self::assertFileDoesNotExist(module_manifest_cache_path());
    }

    public function test_compiling_rejects_a_circular_dependency(): void
    {
        $this->writeInfo('Alpha', ['requires' => ['Beta']]);
        $this->writeInfo('Beta', ['requires' => ['Alpha']]);

        $registry = $this->registry();
        $registry->register('Alpha', $this->provider('Alpha'), ModuleType::Standalone);
        $registry->register('Beta', $this->provider('Beta'), ModuleType::Standalone);

        $this->expectException(ModuleDependencyException::class);

        $registry->compile();
    }

    public function test_compiling_rejects_an_unknown_type(): void
    {
        file_put_contents(module_bootstrap_path(), "<?php return ['Blog' => ['provider' => '".addslashes($this->provider('Blog'))."', 'active' => true, 'type' => 'lareon']];");

        $this->expectException(InvalidManifestException::class);

        $this->registry()->compile();
    }

    public function test_compiling_rejects_a_missing_dependency_of_an_enabled_module(): void
    {
        $this->writeInfo('Page', ['requires' => ['Ghost']]);

        $registry = $this->registry();
        $registry->register('Page', $this->provider('Page'), ModuleType::Standalone);

        $this->expectException(ModuleDependencyException::class);

        $registry->compile();
    }
}
