<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\Exception;

use KaririCode\Exception\RuntimeException;

/**
 * The database did not answer a statement.
 *
 * With an SQLSTATE nothing was changed, and a later call may succeed. With null the connection is lost: open a new one, and
 * repeat the same call there, because the step may be done or not. The message of the driver is not kept, not even as the previous exception, because it can quote
 * an id, a vector or a text of the corpus. `$sqlState` tells an operator what happened.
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
 * use KaririCode\AI\Knowledge\Exception\KnowledgeStorageException;
 *
 * $failure = KnowledgeStorageException::statementFailed(sqlState: '55P03');
 *
 * // 55P03: another transaction held the row for longer than the adapter waits.
 * assert($failure->sqlState === '55P03');
 * ```
 *
 * References: KC-AI-012-R02; ADR-004.
 *
 * @see https://www.postgresql.org/docs/17/errcodes-appendix.html
 *
 * @experimental
 */
final class KnowledgeStorageException extends RuntimeException
{
    private function __construct(
        /** The SQLSTATE of the failure; null when the connection was lost before the database gave one. */
        public readonly ?string $sqlState,
    ) {
        parent::__construct(errorCode: KnowledgeCode::Storage, message: 'The database did not answer a statement of the knowledge storage.');
    }

    public static function statementFailed(?string $sqlState): self
    {
        return new self($sqlState);
    }
}
