<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\Exception;

use KaririCode\Exception\CodeBlock;
use KaririCode\Exception\ErrorCode;

/**
 * The stable codes of this library: one for each failure, in the block 5900–5999.
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable, so safe to share.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\AI\Knowledge\Exception\KnowledgeCode;
 * use KaririCode\AI\Knowledge\Exception\KnowledgeStorageException;
 *
 * $failure = KnowledgeStorageException::statementFailed(sqlState: '55P03');
 *
 * assert($failure->errorCode === KnowledgeCode::Storage && $failure->getCode() === 5900);
 * assert(KnowledgeCode::prefix() === 'AIK');
 * ```
 *
 * References: KC-AI-012; ADR-004.
 *
 * @experimental
 */
enum KnowledgeCode: int implements ErrorCode
{
    case Storage = 5900;
    case CorruptStorage = 5901;
    case UnusableConnection = 5902;

    #[\Override]
    public static function prefix(): string
    {
        return 'AIK';
    }

    #[\Override]
    public static function block(): CodeBlock
    {
        return new CodeBlock(5900, 5999);
    }
}
