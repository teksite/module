<?php

namespace Teksite\Module\Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Process;
use ParseError;
use Teksite\Module\Console\GeneratorModuleCommand;
use Teksite\Module\Tests\TestCase;
use Throwable;

/**
 * Runs every generator once with the minimum input. A generator may refuse
 * (a non-zero exit code is fine), but it must never throw, and whatever PHP it
 * writes must parse and contain no unreplaced stub placeholder.
 */
final class GeneratorSmokeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Process::fake();

        $this->artisan('module:make', ['name' => 'Blog'])->assertExitCode(0);
    }

    public function test_every_generator_fails_cleanly_or_writes_parseable_php(): void
    {
        $problems = [];
        $index = 0;
        $checked = 0;

        $seen = [];

        foreach (Artisan::all() as $command) {
            if (! $command instanceof GeneratorModuleCommand) {
                continue;
            }

            // Artisan::all() also lists every alias, which would run the same command twice.
            $commandName = $command->getName();

            if (isset($seen[$commandName])) {
                continue;
            }

            $seen[$commandName] = true;

            $index++;
            $before = $this->phpFiles();

            $arguments = ['module' => 'Blog', '--no-interaction' => true];

            if ($command->getDefinition()->hasArgument('name')) {
                $arguments['name'] = 'Smoke'.$index;
            }

            try {
                Artisan::call($commandName, $arguments);
            } catch (Throwable $exception) {
                $problems[] = "{$commandName} threw ".$exception::class.': '.$exception->getMessage();

                continue;
            }

            foreach (array_diff($this->phpFiles(), $before) as $relative) {
                $checked++;
                array_push($problems, ...$this->inspect($commandName, $relative));
            }
        }

        self::assertGreaterThan(10, $checked, 'Too few generated files were inspected; the generators were probably not discovered.');
        self::assertSame([], $problems, PHP_EOL.implode(PHP_EOL, $problems));
    }

    /**
     * @return list<string> module-relative paths of the plain PHP files of the module
     */
    private function phpFiles(): array
    {
        return array_values(array_filter(
            module_php_files(module_path('Blog')),
            static fn (string $file): bool => ! str_ends_with($file, '.blade.php'),
        ));
    }

    /**
     * @return list<string>
     */
    private function inspect(string $command, string $relative): array
    {
        $code = (string) file_get_contents(module_path('Blog', $relative));
        $problems = [];

        try {
            token_get_all($code, TOKEN_PARSE);
        } catch (ParseError $error) {
            $problems[] = "{$command}: {$relative} does not parse ({$error->getMessage()})";
        }

        if (preg_match('/\{\{\s*\w+\s*\}\}/', $code) === 1) {
            $problems[] = "{$command}: {$relative} still contains a stub placeholder";
        }

        return $problems;
    }
}
