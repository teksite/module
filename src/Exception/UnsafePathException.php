<?php

namespace Teksite\Module\Exception;

use InvalidArgumentException;

final class UnsafePathException extends InvalidArgumentException
{
    public static function traversal(string $path): self
    {
        return new self(sprintf('The path "%s" is not allowed: parent directory segments ("..") are forbidden.', self::printable($path)));
    }

    public static function invalidSegment(string $path): self
    {
        return new self(sprintf(
            'The path "%s" is not allowed: it must be relative and each segment may only contain letters, digits, "_", "-" and "." (not at the start).',
            self::printable($path),
        ));
    }

    public static function invalidIdentifier(string $segment): self
    {
        return new self(sprintf('"%s" is not a valid PHP identifier and cannot be used as a class name.', self::printable($segment)));
    }

    public static function outsideRoot(string $path, ?string $root = null): self
    {
        return new self(sprintf(
            'Refusing to touch "%s": it is not located inside the allowed directory%s.',
            self::printable($path),
            $root === null ? '' : ' "'.self::printable($root).'"',
        ));
    }

    public static function symlink(string $path): self
    {
        return new self(sprintf('Refusing to operate on "%s": it is a symbolic link. Remove the link manually if you really want to.', self::printable($path)));
    }

    /**
     * Strip control characters so a hostile argument cannot garble or spoof
     * the terminal output.
     */
    private static function printable(string $value): string
    {
        return mb_substr((string) preg_replace('/[\x00-\x1F\x7F]/', '?', $value), 0, 200);
    }
}
