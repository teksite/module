<?php

namespace Teksite\Module\Console\Make\traits;

trait ModuleValidationGeneratorTrait
{
    /**
     * Reserved names that cannot be used for generation.
     *
     * @var string[]
     */
    protected array $reservedNames = [
        '__halt_compiler',
        'abstract',
        'and',
        'array',
        'as',
        'break',
        'callable',
        'case',
        'catch',
        'class',
        'clone',
        'const',
        'continue',
        'declare',
        'default',
        'die',
        'do',
        'echo',
        'else',
        'elseif',
        'empty',
        'enddeclare',
        'endfor',
        'endforeach',
        'endif',
        'endswitch',
        'endwhile',
        'enum',
        'eval',
        'exit',
        'extends',
        'false',
        'final',
        'finally',
        'fn',
        'for',
        'foreach',
        'function',
        'global',
        'goto',
        'if',
        'implements',
        'include',
        'include_once',
        'instanceof',
        'insteadof',
        'interface',
        'isset',
        'list',
        'match',
        'namespace',
        'new',
        'or',
        'parent',
        'print',
        'private',
        'protected',
        'public',
        'readonly',
        'require',
        'require_once',
        'return',
        'self',
        'static',
        'switch',
        'throw',
        'trait',
        'true',
        'try',
        'unset',
        'use',
        'var',
        'while',
        'xor',
        'yield',
        '__CLASS__',
        '__DIR__',
        '__FILE__',
        '__FUNCTION__',
        '__LINE__',
        '__METHOD__',
        '__NAMESPACE__',
        '__TRAIT__',
    ];

    /**
     * Lower-cased lookup table of the reserved names, built once per command.
     *
     * @var array<string, true>|null
     */
    private ?array $reservedNamesLookup = null;

    /**
     * Checks whether the module exists (exactly, or by a case-insensitive match
     * the user confirms) and warns when it is not active.
     */
    protected function isModuleExist(string $module): bool
    {
        $modules = getAllModules();
        $modulesList = array_keys($modules);

        if (! $this->validationExactMatch($modulesList, $module)) {

            if ($this->validateSimilarMatches($modulesList, $module)) {
                return true;
            }

            return false;
        }

        if (($modules[$module]['active'] ?? false) !== true) {
            $this->line("<fg=yellow;options=bold>{$module} is not active</>");
        }

        return true;
    }

    /**
     * Checks whether the given name is reserved.
     *
     * A class name is also invalid when any namespace segment is a reserved word
     * (Admin\List), while file-like names (views, configs) are compared as a whole.
     */
    protected function isReservedName(string $name): bool
    {
        $candidates = $this->generatorType === 'class'
            ? (preg_split('#[\\\\/]+#', $name) ?: [$name])
            : [$name];

        foreach ($candidates as $candidate) {
            if (isset($this->reservedNamesLookup()[strtolower($candidate)])) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<string, true>
     */
    private function reservedNamesLookup(): array
    {
        return $this->reservedNamesLookup ??= array_fill_keys(
            array_map('strtolower', $this->reservedNames),
            true,
        );
    }

    /**
     * handling rewrite if the final file exit or not,
     */
    protected function checkForce(string $path): bool
    {
        if ($this->alreadyExists($path)) {
            if (! $this->hasOption('force') || ! $this->option('force')) {
                $this->components->error($this->type.' already exists in '.$path.'.');

                return false;
            }
        }

        return true;
    }

    /**
     * Check if the given name matches any module name exactly.
     */
    protected function validationExactMatch(array $modules, $module): bool
    {
        return in_array($module, $modules, true);
    }

    /**
     * Check for similar matches in different cases and, if confirmed by the
     * user, swap the module argument for the correctly-cased match.
     */
    protected function validateSimilarMatches(array $modules, string $module): bool
    {
        $similarModule = collect($modules)->first(function ($item) use ($module) {
            return strtolower($item) === strtolower($module);
        });

        if ($similarModule && $this->confirm("Did you mean '{$similarModule}'?")) {
            $this->input->setArgument('module', $similarModule);

            return true;
        }

        return false;
    }
}
