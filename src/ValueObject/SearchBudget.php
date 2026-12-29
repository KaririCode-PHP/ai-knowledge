<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\ValueObject;

/**
 * What one search may cost: how many hits it returns, how many chunks it compares and how long the database may take for
 * a statement. For this search the time replaces the statement_timeout of the session, also a lower one.
 *
 * Every search compares the question with each chunk of the corpus revision, so the rows are the size of the corpus that
 * the application is ready to pay for. A corpus with more is not searched in part: the search is refused.
 *
 * Preconditions: `of()` returns null unless all three are at least 1 and at most 2^31 - 1, and there are not more hits
 * than rows.
 *
 * Thread-safety: immutable, so safe to share.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\AI\Knowledge\ValueObject\SearchBudget;
 *
 * assert(SearchBudget::of(hits: 5, rows: 20_000, milliseconds: 500)?->rows === 20_000);
 * assert(SearchBudget::of(hits: 5, rows: 20_000, milliseconds: 0) === null);   // no search without a limit
 * ```
 *
 * References: KC-AI-012-R03; ADR-001; ADR-003.
 *
 * @experimental
 */
final readonly class SearchBudget
{
    private const int MAX = 2_147_483_647;

    private function __construct(
        public int $hits,
        public int $rows,
        public int $milliseconds,
    ) {}

    public static function of(int $hits, int $rows, int $milliseconds): ?self
    {
        return $hits >= 1 && $hits <= $rows && $rows <= self::MAX && $milliseconds >= 1 && $milliseconds <= self::MAX
            ? new self(hits: $hits, rows: $rows, milliseconds: $milliseconds)
            : null;
    }
}
