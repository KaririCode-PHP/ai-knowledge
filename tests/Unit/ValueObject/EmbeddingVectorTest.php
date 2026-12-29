<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\Tests\Unit\ValueObject;

use KaririCode\AI\Knowledge\ValueObject\EmbeddingVector;
use KaririCode\AI\Knowledge\ValueObject\VectorInputFailure;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[Group('fail-closed')]
final class EmbeddingVectorTest extends TestCase
{
    #[Test]
    public function preservesSourceAndQuantizesInTwoStages(): void
    {
        $json = '[1.0000000596046447753906250000000001,-0.0,18014398509481984,-18014398509481984]';
        $vector = EmbeddingVector::fromJson(json: $json, dimensions: 4, maxInputBytes: 256, maxObservationWork: 8);
        self::assertInstanceOf(EmbeddingVector::class, $vector);
        self::assertSame($json, $vector->sourceJson);
        self::assertSame(hash('sha256', $json), $vector->sourceDigest());
        self::assertSame([1.0, 0.0, 18_014_398_509_481_984.0, -18_014_398_509_481_984.0], $vector->coordinates);
        self::assertSame('00000000', bin2hex(pack('g', $vector->coordinates[1])));
        self::assertSame('[1,0,18014398509481984,-18014398509481984]', $vector->storageJson());
    }

    #[Test]
    public function admitsTheMaximumDimension(): void
    {
        $json = '[' . implode(',', array_fill(0, 16_000, '1')) . ']';
        $vector = EmbeddingVector::fromJson(json: $json, dimensions: 16_000, maxInputBytes: strlen($json), maxObservationWork: 32_000);
        self::assertInstanceOf(EmbeddingVector::class, $vector);
        self::assertCount(16_000, $vector->coordinates);
        self::assertSame(1.0, $vector->coordinates[15_999]);
    }

    /** @return iterable<string, array{string, int, int, int, VectorInputFailure}> */
    public static function invalidVectors(): iterable
    {
        yield 'exact positive overflow' => ['[18014398509481985.0]', 1, 128, 2, VectorInputFailure::InvalidCoordinate];
        yield 'exact negative overflow' => ['[-18014398509481985.0]', 1, 128, 2, VectorInputFailure::InvalidCoordinate];
        yield 'not numeric' => ['["1"]', 1, 128, 2, VectorInputFailure::InvalidCoordinate];
        yield 'mixed nonnumber' => ['[true,1]', 2, 128, 4, VectorInputFailure::InvalidCoordinate];
        yield 'object not list' => ['{"0":1}', 1, 128, 2, VectorInputFailure::InvalidDimension];
        yield 'length mismatch' => ['[1,2]', 1, 128, 4, VectorInputFailure::InvalidDimension];
        yield 'zero dimension' => ['[]', 0, 128, 2, VectorInputFailure::InvalidDimension];
        yield 'too many dimensions' => ['[1]', 16_001, 128, 2, VectorInputFailure::InvalidDimension];
        yield 'one-byte positive limit' => ['[', 1, 1, 2, VectorInputFailure::MalformedInput];
        yield 'byte budget' => ['[1]', 1, 2, 2, VectorInputFailure::MalformedInput];
        yield 'observation budget' => ['[1]', 1, 3, 1, VectorInputFailure::MalformedInput];
        yield 'invalid limit' => ['[1]', 1, 0, 2, VectorInputFailure::InvalidLimits];
        yield 'invalid observation limit' => ['[1]', 1, 3, 0, VectorInputFailure::InvalidLimits];
        yield 'nested input' => ['[[1]]', 1, 128, 8, VectorInputFailure::MalformedInput];
        yield 'infinite number' => ['[1e400]', 1, 128, 2, VectorInputFailure::MalformedInput];
    }

    #[Test]
    #[DataProvider('invalidVectors')]
    public function refusesInvalidInputs(string $json, int $dimensions, int $bytes, int $work, VectorInputFailure $expected): void
    {
        self::assertSame($expected, EmbeddingVector::fromJson(
            json: $json,
            dimensions: $dimensions,
            maxInputBytes: $bytes,
            maxObservationWork: $work,
        ));
    }
}
