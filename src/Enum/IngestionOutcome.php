<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\Enum;

/**
 * What a corpus holds of a document after an attempt to store or to withdraw it.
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
 * use KaririCode\AI\Knowledge\Enum\IngestionOutcome;
 *
 * // An indexing job is done in the first three cases. After a conflict it begins again with published(), and not with the source.
 * $next = static fn(IngestionOutcome $outcome): string => match ($outcome) {
 *     IngestionOutcome::Stored, IngestionOutcome::Replayed, IngestionOutcome::Withdrawn => 'done',
 *     IngestionOutcome::Conflict => 'ask published(), then read the source',
 *     IngestionOutcome::Denied, IngestionOutcome::IncompatibleSpace, IngestionOutcome::DuplicateChunk => 'tell an operator',
 * };
 * assert($next(IngestionOutcome::Replayed) === 'done');
 * ```
 *
 * References: KC-AI-012-R01, R02, R03, R04; ADR-004.
 *
 * @experimental
 */
enum IngestionOutcome
{
    /** This revision is the visible one now, and the one it replaced is gone. */
    case Stored;

    /** This revision, with the same text, was the visible one already. Nothing changed. */
    case Replayed;

    /** Another revision is visible than the one that this attempt wanted to replace, or this one with other chunks or another reference. Nothing changed. */
    case Conflict;

    /** The document is withdrawn, now or since earlier. Nothing can be stored under its id again. */
    case Withdrawn;

    /** Nobody is signed in, the identity names no tenant, or this actor may not write to the corpus. */
    case Denied;

    /** A vector or the corpus revision belongs to another embedding space. Nothing changed. */
    case IncompatibleSpace;

    /** Two chunks have the same id or the same index. Nothing changed. */
    case DuplicateChunk;
}
