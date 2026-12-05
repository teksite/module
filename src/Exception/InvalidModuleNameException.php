<?php

namespace Teksite\Module\Exception;

use InvalidArgumentException;

final class InvalidModuleNameException extends InvalidArgumentException
{
    public static function invalidCharacters(string $input): self
    {
        return new self(sprintf('The module name "%s" is invalid: use letters (a-z, A-Z) only.', self::printable($input),));
    }

    public static function tooLong(int $maxLength): self
    {
        return new self(sprintf('The module name is too long: the maximum length is %d characters.', $maxLength));
    }

    public static function reserved(string $name): self
    {
        return new self(sprintf('The module name "%s" is reserved and cannot be used.', self::printable($name)));
    }

    /**
     * Strip control and non-ASCII characters so a hostile argument cannot
     * garble or spoof the terminal output.
     */
    private static function printable(string $value): string
    {
        return mb_substr(preg_replace('/[^\x20-\x7E]/', '?', $value), 0, 64);
    }
}
