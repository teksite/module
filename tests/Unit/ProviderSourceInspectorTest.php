<?php

namespace Teksite\Module\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Teksite\Module\Support\ProviderSourceInspector;

final class ProviderSourceInspectorTest extends TestCase
{
    public function test_it_reads_namespace_class_and_imported_parent(): void
    {
        $info = (new ProviderSourceInspector())->inspect(<<<'PHP'
<?php

namespace Lareon\Modules\Blog\App\Providers;

use Teksite\Module\Providers\Support\StewardMangedModuleServiceProvider;

class BlogServiceProvider extends StewardMangedModuleServiceProvider
{
}
PHP);

        self::assertSame('Lareon\Modules\Blog\App\Providers', $info['namespace']);
        self::assertSame('BlogServiceProvider', $info['class']);
        self::assertSame('Teksite\Module\Providers\Support\StewardMangedModuleServiceProvider', $info['parent']);
        self::assertNull($info['type']);
    }

    public function test_it_resolves_aliased_and_fully_qualified_parents(): void
    {
        $aliased = (new ProviderSourceInspector())->inspect(<<<'PHP'
<?php

namespace A;

use Teksite\Module\Providers\Support\SelfModuleServiceProvider as Base;

class P extends Base {}
PHP);

        $qualified = (new ProviderSourceInspector())->inspect(<<<'PHP'
<?php

namespace A;

class P extends \Teksite\Module\Providers\Support\BaseModuleServiceProvider {}
PHP);

        self::assertSame('Teksite\Module\Providers\Support\SelfModuleServiceProvider', $aliased['parent']);
        self::assertSame('Teksite\Module\Providers\Support\BaseModuleServiceProvider', $qualified['parent']);
    }

    public function test_it_reads_an_explicit_type_property(): void
    {
        $info = (new ProviderSourceInspector())->inspect(<<<'PHP'
<?php

namespace A;

class P extends Q
{
    protected string $type = "steward";
}
PHP);

        self::assertSame('steward', $info['type']);
    }

    public function test_a_local_assignment_is_not_mistaken_for_the_type_property(): void
    {
        $info = (new ProviderSourceInspector())->inspect(<<<'PHP'
<?php

namespace A;

class P extends Q
{
    public function boot(): void
    {
        $type = 'steward';
    }
}
PHP);

        self::assertNull($info['type']);
    }

    public function test_class_constants_and_anonymous_classes_are_not_the_declared_class(): void
    {
        $info = (new ProviderSourceInspector())->inspect(<<<'PHP'
<?php

namespace A;

#[Attr(Other::class)]
class P extends Q
{
    public function make(): object
    {
        return new class {};
    }
}
PHP);

        self::assertSame('P', $info['class']);
    }

    public function test_source_that_declares_no_class_yields_nulls(): void
    {
        $info = (new ProviderSourceInspector())->inspect("<?php\n\necho 'hello';\n");

        self::assertNull($info['class']);
        self::assertNull($info['parent']);
        self::assertNull($info['type']);
    }
}
