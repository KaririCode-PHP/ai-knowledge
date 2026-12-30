<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\Core;

/**
 * One rule for every name that is stored, hashed and compared: ids, revisions, models, tenants and actors.
 *
 * A name is valid UTF-8 with 1 to `$max` characters and no control character. The database could not store a NUL, and
 * a line break in a name would let it pretend to be two in a log. Other separators and marks of direction (U+2028, U+202E)
 * are allowed, so escape a name before you show it or log it.
 *
 * @internal
 */
final readonly class Name
{
    public const int MAX_LENGTH = 128;
    public const int MAX_REFERENCE_LENGTH = 512;

    private function __construct() {}

    /**
     * @param int<1, 512> $max
     *
     * @phpstan-assert-if-true non-empty-string $value
     * @psalm-assert-if-true non-empty-string $value
     */
    public static function isValid(mixed $value, int $max = self::MAX_LENGTH): bool
    {
        return \is_string($value) && 1 === preg_match('/\A[^\p{Cc}]{1,' . $max . '}\z/u', $value);
    }

    /** True when every one of them is a name. */
    public static function areValid(mixed ...$values): bool
    {
        return array_all($values, static fn(mixed $value): bool => self::isValid($value));
    }
}
