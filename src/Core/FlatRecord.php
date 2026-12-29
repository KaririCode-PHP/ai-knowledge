<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\Core;

use KaririCode\Serializer\Core\StrictJsonReader;
use KaririCode\Serializer\Exception\MalformedPayloadException;
use KaririCode\Serializer\ValueObject\JsonObject;

/**
 * The members of a JSON object without nesting, read strictly: one value for each name, and no number made of a text.
 *
 * A record is not trusted because of what it says. The reader takes the values that the caller cannot compute, builds
 * the record again from them, and compares the two.
 *
 * @internal
 */
final readonly class FlatRecord
{
    /** The longest record of this library, with every character written as an escape, has less than 24 KiB. */
    private const int MAX_BYTES = 32_768;

    /** @param array<array-key, mixed> $members */
    private function __construct(private array $members) {}

    /** Null when the text is longer than 32 KiB or is not one flat JSON object. */
    public static function read(string $json): ?self
    {
        if (\strlen($json) > self::MAX_BYTES) {
            return null;
        }

        try {
            $value = StrictJsonReader::read($json, depth: 1);
        } catch (MalformedPayloadException) {
            return null;
        }

        return $value instanceof JsonObject ? new self($value->members) : null;
    }

    /** The text of a member, or an empty one, which no field of a record may have. */
    public function text(string $name): string
    {
        /** @var mixed $value a member has any type until the next line (E-077). */
        $value = $this->members[$name] ?? null;

        return \is_string($value) ? $value : '';
    }

    /** The integer of a member, or -1, which no field of a record may have. */
    public function integer(string $name): int
    {
        /** @var mixed $value a member has any type until the next line (E-077). */
        $value = $this->members[$name] ?? null;

        return \is_int($value) ? $value : -1;
    }

    /**
     * True when the record has these members and no others, each with this value and type, in any order.
     *
     * @param array<string, string|int|bool|null> $fields
     */
    public function equals(array $fields): bool
    {
        $members = $this->members;
        ksort($members);
        ksort($fields);

        return $members === $fields;
    }
}
