<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\Enum;

/**
 * The calls of the library that an application can record.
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
 * use KaririCode\AI\Knowledge\Enum\KnowledgeOperation;
 *
 * // A counter for each of them.
 * $counters = array_map(static fn(KnowledgeOperation $operation): string => "knowledge.{$operation->name}", KnowledgeOperation::cases());
 * assert(in_array('knowledge.Search', $counters, true));
 * ```
 *
 * References: KC-AI-012-R02; ADR-004.
 *
 * @experimental
 */
enum KnowledgeOperation
{
    case Search;
    case Materialize;
    case Ingest;
    case Withdraw;
    case Published;
    case Allow;
    case Revoke;
}
