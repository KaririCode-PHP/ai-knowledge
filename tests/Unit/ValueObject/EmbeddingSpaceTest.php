<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\Tests\Unit\ValueObject;

use KaririCode\AI\Knowledge\Tests\Support\Samples;
use KaririCode\AI\Knowledge\ValueObject\Corpus;
use KaririCode\AI\Knowledge\ValueObject\EmbeddingSpace;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class EmbeddingSpaceTest extends TestCase
{
    #[Test]
    public function modelRevisionAndDimensionsMakeASpace(): void
    {
        $space = EmbeddingSpace::l2(model: 'bge-m3', revision: '2024-07', dimensions: 1_024);

        self::assertNotNull($space);
        self::assertSame(['bge-m3', '2024-07', 1_024], [$space->model, $space->revision, $space->dimensions]);
        self::assertTrue($space->equals(clone $space));
        foreach ([['other', '2024-07', 1_024], ['bge-m3', 'other', 1_024], ['bge-m3', '2024-07', 1_023]] as [$model, $revision, $dimensions]) {
            $other = EmbeddingSpace::l2(model: $model, revision: $revision, dimensions: $dimensions);
            self::assertNotNull($other);
            self::assertFalse($space->equals($other));
        }
    }

    #[Test]
    public function aSpaceHasOneTo16000Dimensions(): void
    {
        self::assertSame(1, EmbeddingSpace::l2(model: 'm', revision: 'r', dimensions: 1)?->dimensions);
        self::assertSame(16_000, EmbeddingSpace::l2(model: 'm', revision: 'r', dimensions: 16_000)?->dimensions);
    }

    /** @return iterable<string, array{string, string, int}> */
    public static function notSpaces(): iterable
    {
        yield 'no model' => ['', 'r', 3];
        yield 'no revision' => ['m', '', 3];
        yield 'a long revision' => ['m', str_repeat('r', 129), 3];
        yield 'no dimension' => ['m', 'r', 0];
        yield 'one dimension too many' => ['m', 'r', 16_001];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('notSpaces')]
    public function nothingElseIsASpace(string $model, string $revision, int $dimensions): void
    {
        self::assertNull(EmbeddingSpace::l2(model: $model, revision: $revision, dimensions: $dimensions));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aCorpusNeedsAnIdAndARevision(): void
    {
        $space = Samples::space();

        self::assertSame($space, Corpus::of(id: 'invoices', revision: '1', space: $space)?->space);
        self::assertNull(Corpus::of(id: '', revision: '1', space: $space));
        self::assertNull(Corpus::of(id: 'invoices', revision: "1\n", space: $space));
    }
}
