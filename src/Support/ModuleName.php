<?php

namespace Teksite\Module\Support;

use Illuminate\Support\Str;
use Stringable;
use Teksite\Module\Exception\InvalidModuleNameException;

/**
 * A validated module name.
 *
 * Every command that turns user input into a path or a class name must go
 * through this class, so the rules live in exactly one place.
 */
final readonly class ModuleName implements Stringable
{
    private const MAX_LENGTH = 64;

    /** Compared case-insensitively: "STEWARD" would collide on case-insensitive filesystems. */
    private const RESERVED = ['steward', 'lareon'];

    private function __construct(public string $value) {}

    /**
     * @throws InvalidModuleNameException
     */
    public static function fromInput(string $input): self
    {
        $name = Str::studly(trim($input));

        if ($name === '' || preg_match('/^[A-Za-z]+$/', $name) !== 1) {
            throw InvalidModuleNameException::invalidCharacters($input);
        }

        if (strlen($name) > self::MAX_LENGTH) {
            throw InvalidModuleNameException::tooLong(self::MAX_LENGTH);
        }

        if (self::isReserved($name)) {
            throw InvalidModuleNameException::reserved($name);
        }

        return new self($name);
    }

    public static function isReserved(string $name): bool
    {
        return in_array(strtolower($name), self::RESERVED, true);
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
