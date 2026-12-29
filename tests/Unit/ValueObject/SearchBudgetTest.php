<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\Tests\Unit\ValueObject;

use KaririCode\AI\Knowledge\ValueObject\SearchBudget;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SearchBudgetTest extends TestCase
{
    /** @return iterable<string, array{int, int, int}> */
    public static function budgets(): iterable
    {
        yield 'the smallest' => [1, 1, 1];
        yield 'the largest' => [2_147_483_647, 2_147_483_647, 2_147_483_647];
    }

    #[Test]
    #[DataProvider('budgets')]
    public function aBudgetLimitsHitsRowsAndTime(int $hits, int $rows, int $milliseconds): void
    {
        $budget = SearchBudget::of(hits: $hits, rows: $rows, milliseconds: $milliseconds);

        self::assertSame([$hits, $rows, $milliseconds], [$budget?->hits, $budget?->rows, $budget?->milliseconds]);
    }

    /** @return iterable<string, array{int, int, int}> */
    public static function notBudgets(): iterable
    {
        yield 'no hits' => [0, 1, 1];
        yield 'more hits than rows' => [2, 1, 1];
        yield 'too many rows' => [1, 2_147_483_648, 1];
        yield 'no time, which PostgreSQL takes for no limit' => [1, 1, 0];
        yield 'too much time' => [1, 1, 2_147_483_648];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('notBudgets')]
    public function thereIsNoSearchWithoutALimit(int $hits, int $rows, int $milliseconds): void
    {
        self::assertNull(SearchBudget::of(hits: $hits, rows: $rows, milliseconds: $milliseconds));
    }
}
