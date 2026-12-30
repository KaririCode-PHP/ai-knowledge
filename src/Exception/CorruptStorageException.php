<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\Exception;

use KaririCode\Exception\RuntimeException;

/**
 * The database gave back a value that this library never writes. Calling again does not help; somebody has to look.
 *
 * Preconditions: none.
 *
 * Thread-safety: belongs to the request that threw it.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\AI\Knowledge\Exception\CorruptStorageException;
 * use KaririCode\AI\Knowledge\Exception\KnowledgeCode;
 *
 * assert(CorruptStorageException::changedVector()->errorCode === KnowledgeCode::CorruptStorage);
 * ```
 *
 * References: KC-AI-012-R01, R03; ADR-003.
 *
 * @experimental
 */
final class CorruptStorageException extends RuntimeException
{
    private function __construct(string $message)
    {
        parent::__construct(errorCode: KnowledgeCode::CorruptStorage, message: $message);
    }

    /** The bits that the database holds are not the ones that it was given. */
    public static function changedVector(): self
    {
        return new self('The database does not hold the vector that it was given.');
    }

    /** A distance is infinite or not a number. No vector within the bounds of ADR-003 can cause that. */
    public static function unusableDistance(): self
    {
        return new self('A stored vector gives a distance that is not a finite number.');
    }

    /** A column holds a value of another type than knowledge.sql gives it. */
    public static function unexpectedValue(): self
    {
        return new self('A column of the knowledge storage holds a value of an unexpected type.');
    }
}
