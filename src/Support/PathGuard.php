<?php

namespace Teksite\Module\Support;

use Teksite\Module\Exception\UnsafePathException;

/**
 * Stateless filesystem safety checks used before any write or delete that is
 * derived from user input.
 */
final class PathGuard
{
    private const SEGMENT_PATTERN = '/^[A-Za-z0-9_][A-Za-z0-9_.\-]*$/';

    private const IDENTIFIER_PATTERN = '/^[A-Za-z_][A-Za-z0-9_]*$/';

    private function __construct() {}

    /**
     * Validate a user-supplied relative path (for example "Admin/UserController")
     * and return it normalized with DIRECTORY_SEPARATOR.
     *
     * @throws UnsafePathException
     */
    public static function assertSafeRelativePath(string $path): string
    {
        $segments = self::splitSegments($path);

        foreach ($segments as $segment) {
            if ($segment === '..') {
                throw UnsafePathException::traversal($path);
            }

            if (preg_match(self::SEGMENT_PATTERN, $segment) !== 1) {
                throw UnsafePathException::invalidSegment($path);
            }
        }

        return implode(DIRECTORY_SEPARATOR, $segments);
    }

    /**
     * Every segment ends up inside generated PHP source as part of a namespace
     * or class name, so it must be a valid PHP identifier.
     *
     * @throws UnsafePathException
     */
    public static function assertIdentifierSegments(string $path): void
    {
        foreach (self::splitSegments($path) as $segment) {
            if (preg_match(self::IDENTIFIER_PATTERN, $segment) !== 1) {
                throw UnsafePathException::invalidIdentifier($segment);
            }
        }
    }

    /**
     * Assert that $path is strictly inside $root.
     *
     * The location is compared lexically (".." segments are resolved without
     * touching the filesystem). Then every EXISTING component below the root is
     * checked one by one, and a symbolic link in there is refused, because it
     * could redirect a write outside the root. The root itself may be a link
     * (a linked project directory is a normal development setup), and no
     * realpath() comparison is made: it behaves differently for junctions,
     * mapped and substituted drives on Windows.
     *
     * @throws UnsafePathException
     */
    public static function assertInside(string $path, string $root): void
    {
        if (str_contains($path, "\0") || ! self::isStrictlyInside($path, $root)) {
            throw UnsafePathException::outsideRoot($path, $root);
        }

        $current = rtrim(self::lexicalNormalize($root), '/');
        $relative = substr(self::lexicalNormalize($path), strlen($current) + 1);

        foreach (explode('/', $relative) as $segment) {
            $current .= '/'.$segment;

            if (is_link($current)) {
                throw UnsafePathException::symlink($current);
            }

            if (! file_exists($current)) {
                return;
            }

        }
    }

    /**
     * Deleting a symlinked directory with File::deleteDirectory() empties the
     * link target, so destructive commands must refuse links.
     *
     * @throws UnsafePathException
     */
    public static function assertNotSymlink(string $path): void
    {
        if (is_link(rtrim($path, '\\/'))) {
            throw UnsafePathException::symlink($path);
        }
    }

    /**
     * @return list<string>
     *
     * @throws UnsafePathException
     */
    private static function splitSegments(string $path): array
    {
        if ($path === '' || str_contains($path, "\0")) {
            throw UnsafePathException::invalidSegment($path);
        }

        $segments = preg_split('#[\\\\/]+#', rtrim($path, '\\/'));

        return $segments === false ? [''] : $segments;

    }

    private static function isStrictlyInside(string $path, string $root): bool
    {
        $rootPrefix = rtrim(self::lexicalNormalize($root), '/').'/';
        $candidate = self::lexicalNormalize($path).'/';

        return strlen($candidate) > strlen($rootPrefix) && self::startsWith($candidate, $rootPrefix);
    }

    /**
     * Resolve "." and ".." without touching the filesystem.
     */
    private static function lexicalNormalize(string $path): string
    {
        $path = str_replace('\\', '/', $path);
        $prefix = '';

        if (preg_match('#^(?:[A-Za-z]:)?/#', $path, $matches) === 1) {
            $prefix = $matches[0];
            $path = substr($path, strlen($prefix));
        }

        $parts = [];

        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }

            if ($segment === '..') {
                array_pop($parts);

                continue;
            }

            $parts[] = $segment;
        }

        return $prefix.implode('/', $parts);
    }

    private static function startsWith(string $haystack, string $prefix): bool
    {
        return self::isWindows()
            ? strncasecmp($haystack, $prefix, strlen($prefix)) === 0
            : str_starts_with($haystack, $prefix);
    }

    private static function isWindows(): bool
    {
        return DIRECTORY_SEPARATOR === '\\';
    }
}
