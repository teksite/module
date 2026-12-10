<?php

namespace Teksite\Module\Support;

use PhpToken;

/**
 * Reads facts about a module service provider from its source code WITHOUT
 * loading or executing it.
 *
 * module:scan used to require() every provider file it found, which runs
 * arbitrary PHP from any directory dropped into the modules' path.
 */
final class ProviderSourceInspector
{
    /**
     * @return array{namespace: ?string, class: ?string, parent: ?string, type: ?string}
     *                                                                                   "parent" is the fully qualified name of the extended class, "type" is the
     *                                                                                   literal default value of an explicitly declared $type property.
     */
    public function inspect(string $code): array
    {
        $tokens = array_values(array_filter(
            PhpToken::tokenize($code),
            static fn (PhpToken $token): bool => ! $token->isIgnorable(),
        ));

        $namespace = null;
        $imports = [];
        $class = null;
        $rawParent = null;
        $type = null;

        foreach ($tokens as $i => $iValue) {
            $token = $iValue;

            if ($namespace === null && $token->is(T_NAMESPACE)) {
                $next = $tokens[$i + 1] ?? null;

                if ($next !== null && $next->is([T_NAME_QUALIFIED, T_STRING])) {
                    $namespace = $next->text;
                }

                continue;
            }

            if ($class === null && $token->is(T_USE)) {
                $this->collectImport($tokens, $i, $imports);

                continue;
            }

            if ($class === null && $token->is(T_CLASS)) {
                $previous = $tokens[$i - 1] ?? null;
                $nameToken = $tokens[$i + 1] ?? null;

                if ($nameToken === null || ($previous !== null && $previous->is(T_DOUBLE_COLON)) || ! $nameToken->is(T_STRING)) {
                    continue;
                }

                $class = $nameToken->text;
                $extends = $tokens[$i + 2] ?? null;
                $parentToken = $tokens[$i + 3] ?? null;

                if ($parentToken !== null && $extends !== null && $extends->is(T_EXTENDS)
                    && $parentToken->is([T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_NAME_RELATIVE, T_STRING])) {
                    $rawParent = $parentToken->text;
                }

                continue;
            }

            if ($class !== null && $type === null && $token->text === '$type' && $token->is(T_VARIABLE)) {
                $equals = $tokens[$i + 1] ?? null;
                $value = $tokens[$i + 2] ?? null;

                if ($equals !== null && $equals->text === '='
                    && $value !== null && $value->is(T_CONSTANT_ENCAPSED_STRING)
                    && $this->hasVisibilityModifier($tokens, $i)) {
                    $type = substr($value->text, 1, -1);
                }
            }
        }

        return [
            'namespace' => $namespace,
            'class' => $class,
            'parent' => $rawParent === null ? null : $this->resolveName($rawParent, $namespace, $imports),
            'type' => $type,
        ];
    }

    /**
     * @param  list<PhpToken>  $tokens
     * @param  array<string, string>  $imports
     */
    private function collectImport(array $tokens, int $index, array &$imports): void
    {
        $name = $tokens[$index + 1] ?? null;
        $after = $tokens[$index + 2] ?? null;

        // "use function ..." / "use const ..." and group imports are not class aliases.
        if ($name === null || ! $name->is([T_NAME_QUALIFIED, T_STRING]) || ($after !== null && $after->is(T_NS_SEPARATOR))) {
            return;
        }

        $segments = explode('\\', $name->text);
        $alias = end($segments);

        if ($after !== null && $after->is(T_AS)) {
            $aliasToken = $tokens[$index + 3] ?? null;

            if ($aliasToken !== null && $aliasToken->is(T_STRING)) {
                $alias = $aliasToken->text;
            }
        }

        $imports[$alias] = $name->text;
    }

    /**
     * A property declaration is preceded by a visibility modifier and an
     * optional type; a plain "$type = ..." assignment inside a method is not.
     *
     * @param  list<PhpToken>  $tokens
     */
    private function hasVisibilityModifier(array $tokens, int $index): bool
    {
        for ($j = $index - 1; $j >= max(0, $index - 3); $j--) {
            if ($tokens[$j]->is([T_PUBLIC, T_PROTECTED, T_PRIVATE, T_VAR])) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, string>  $imports
     */
    private function resolveName(string $name, ?string $namespace, array $imports): string
    {
        if (str_starts_with($name, '\\')) {
            return ltrim($name, '\\');
        }

        if (str_starts_with($name, 'namespace\\')) {
            return ($namespace === null ? '' : $namespace.'\\').substr($name, strlen('namespace\\'));
        }

        $separator = strpos($name, '\\');
        $first = $separator === false ? $name : substr($name, 0, $separator);
        $rest = $separator === false ? '' : substr($name, $separator);

        if (isset($imports[$first])) {
            return $imports[$first].$rest;
        }

        return ($namespace === null ? '' : $namespace.'\\').$name;
    }
}
