<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\Enum;

/**
 * Why a search has no hits to show, as opposed to having found none.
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
 * use KaririCode\AI\Knowledge\Enum\RetrievalRefusal;
 *
 * // What an application might tell the person who asked.
 * $message = static fn(RetrievalRefusal $why): string => match ($why) {
 *     RetrievalRefusal::RowLimitReached, RetrievalRefusal::TimeLimitReached => 'This search is too large. Narrow it.',
 *     RetrievalRefusal::Denied, RetrievalRefusal::UnknownCorpus => 'There is nothing to search.',
 *     RetrievalRefusal::IncompatibleSpace => 'The search is being updated. Try again later.',
 * };
 * assert($message(RetrievalRefusal::Denied) === $message(RetrievalRefusal::UnknownCorpus));
 * ```
 *
 * References: KC-AI-012-R02, R03; ADR-003; ADR-004.
 *
 * @experimental
 */
enum RetrievalRefusal
{
    /** The corpus revision has more chunks than the budget allows to compare. Nothing was compared. */
    case RowLimitReached;

    /** The database stopped the search because its time was over. */
    case TimeLimitReached;

    /** Nobody is signed in, the identity names no tenant, or this actor may not read the corpus. */
    case Denied;

    /** The actor may read the corpus, but no document was ever stored in this revision of it. */
    case UnknownCorpus;

    /** The question, the corpus as described and the corpus as stored are not all in one embedding space. */
    case IncompatibleSpace;
}
