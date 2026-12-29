<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\Integration\Database;

use KaririCode\AI\Knowledge\Exception\CorruptStorageException;

/**
 * The columns of one row, each read as the type that knowledge.sql gives it.
 *
 * @internal
 */
final readonly class Row
{
    /** @param array<string, mixed> $columns */
    public function __construct(private array $columns) {}

    public function text(string $name): string
    {
        /** @var mixed $value a column has any type until the next line (E-077). */
        $value = $this->columns[$name] ?? null;

        return \is_string($value) ? $value : throw CorruptStorageException::unexpectedValue();
    }

    public function integer(string $name): int
    {
        /** @var mixed $value a column has any type until the next line (E-077). */
        $value = $this->columns[$name] ?? null;

        return \is_int($value) ? $value : throw CorruptStorageException::unexpectedValue();
    }

    public function flag(string $name): bool
    {
        /** @var mixed $value a column has any type until the next line (E-077). */
        $value = $this->columns[$name] ?? null;

        return \is_bool($value) ? $value : throw CorruptStorageException::unexpectedValue();
    }

    /** A number that is finite. The driver gives a double precision column as a float or as its text. */
    public function distance(string $name): float
    {
        $distance = is_numeric($this->columns[$name] ?? null) ? (float) $this->columns[$name] : \NAN;

        return is_finite($distance) ? $distance : throw CorruptStorageException::unusableDistance();
    }

    public function isNull(string $name): bool
    {
        return !isset($this->columns[$name]);
    }
}
