<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\Tests\Support;

use KaririCode\AI\Knowledge\ValueObject\Chunk;
use KaririCode\AI\Knowledge\ValueObject\Corpus;
use KaririCode\AI\Knowledge\ValueObject\EmbeddedChunk;
use KaririCode\AI\Knowledge\ValueObject\EmbeddingSpace;
use KaririCode\AI\Knowledge\ValueObject\EmbeddingVector;
use KaririCode\AI\Knowledge\ValueObject\SearchBudget;
use KaririCode\AI\Knowledge\ValueObject\SourceDocument;
use Random\Engine\Mt19937;
use Random\Randomizer;

/** Valid values for the tests: three dimensions, the corpus `invoices` and the invoice 42. */
final readonly class Samples
{
    public static function space(string $revision = '1', int $dimensions = 3): EmbeddingSpace
    {
        return EmbeddingSpace::l2(model: 'synthetic', revision: $revision, dimensions: $dimensions) ?? throw new \LogicException();
    }

    public static function corpus(string $id = 'invoices', string $revision = '1', ?EmbeddingSpace $space = null): Corpus
    {
        return Corpus::of(id: $id, revision: $revision, space: $space ?? self::space()) ?? throw new \LogicException();
    }

    public static function document(string $id = 'invoice-42', string $revision = 'r1'): SourceDocument
    {
        return SourceDocument::of(id: $id, reference: 'erp://invoices/' . $id, revision: $revision) ?? throw new \LogicException();
    }

    public static function chunk(string $id = 'body', int $index = 0, string $content = 'Invoice 42 is paid.'): Chunk
    {
        return Chunk::of(id: $id, index: $index, content: $content) ?? throw new \LogicException();
    }

    /** @param list<int|float> $coordinates */
    public static function vector(array $coordinates, ?EmbeddingSpace $space = null): EmbeddingVector
    {
        $vector = EmbeddingVector::fromJson(json_encode($coordinates, \JSON_THROW_ON_ERROR), $space ?? self::space());

        return $vector instanceof EmbeddingVector ? $vector : throw new \LogicException($vector->name);
    }

    /** @return list<EmbeddedChunk> one chunk, at the origin unless told otherwise */
    public static function text(string $content = 'Invoice 42 is paid.', ?EmbeddingVector $vector = null): array
    {
        return [new EmbeddedChunk(chunk: self::chunk(content: $content), vector: $vector ?? self::vector([0, 0, 0]))];
    }

    public static function budget(int $hits = 10, int $rows = 1_000, int $milliseconds = 10_000): SearchBudget
    {
        return SearchBudget::of(hits: $hits, rows: $rows, milliseconds: $milliseconds) ?? throw new \LogicException();
    }

    /**
     * 3,000 decimal numbers at the exact middle between two neighbours of 32 bits, or a very little beside it, and the bits
     * that ADR-003 asks for. Rounding to 64 bits first loses the very little, so all of them go to the neighbour with an even
     * last bit. The expected bits come from integers alone.
     *
     * @return array{list<string>, list<int>}
     */
    public static function middles(): array
    {
        $random = new Randomizer(new Mt19937(5900));
        $numbers = $bits = [];
        for ($count = 0; $count < 500; ++$count) {
            $fraction = $random->getInt(0, 2 ** 23 - 2);
            $exponent = $random->getInt(0, 20);
            // Between 2^-20 and 2. The decimal expansion ends with a 5 after this many digits.
            $middle = \sprintf('%.' . (24 + $exponent) . 'F', (1 + (2 * $fraction + 1) / 2 ** 24) / 2 ** $exponent);
            $even = ((127 - $exponent) << 23) + $fraction + $fraction % 2;
            foreach ([$middle, substr($middle, 0, -1) . '4' . str_repeat('9', 20), $middle . str_repeat('0', 20) . '1'] as $number) {
                array_push($numbers, $number, '-' . $number);
                array_push($bits, $even, $even | 0x8000_0000);
            }
        }

        return [$numbers, $bits];
    }
}
