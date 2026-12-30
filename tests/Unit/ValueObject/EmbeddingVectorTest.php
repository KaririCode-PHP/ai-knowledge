<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\Tests\Unit\ValueObject;

use KaririCode\AI\Knowledge\Enum\VectorFailure;
use KaririCode\AI\Knowledge\Tests\Support\Samples;
use KaririCode\AI\Knowledge\ValueObject\EmbeddingVector;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class EmbeddingVectorTest extends TestCase
{
    private const string LARGEST = '18014398509481984';

    #[Test]
    public function aNumberIsRoundedTo64BitsAndThenTo32(): void
    {
        // Just above the middle between two 32-bit numbers. Rounded once, it would become 1.00000012.
        $vector = $this->read('[1.0000000596046447753906250000000001, 0.1]', dimensions: 2);

        self::assertInstanceOf(EmbeddingVector::class, $vector);
        self::assertSame([1.0, 0.10000000149011612], $vector->coordinates);
    }

    #[Test]
    public function everyMiddleGoesToTheNeighbourWithAnEvenLastBit(): void
    {
        [$numbers, $bits] = Samples::middles();
        $vector = $this->read('[' . implode(',', $numbers) . ']', dimensions: 3_000);

        self::assertInstanceOf(EmbeddingVector::class, $vector);
        self::assertSame(bin2hex(pack('N*', ...$bits)), bin2hex(pack('G*', ...$vector->coordinates)));
        // What the model server or a log would do with it: decoded and encoded again, it is the same vector.
        self::assertEquals($vector->coordinates, $this->coordinates((string) json_encode(json_decode('[' . implode(',', $numbers) . ']'))));
    }

    #[Test]
    public function aNegativeZeroBecomesAZero(): void
    {
        // The second one is too small for 32 bits.
        $vector = $this->read('[-0.0, -1e-60]', dimensions: 2);

        self::assertInstanceOf(EmbeddingVector::class, $vector);
        self::assertSame('0000000000000000', bin2hex(pack('g2', ...$vector->coordinates)));
    }

    #[Test]
    public function theLargestCoordinateIsTwoToThePowerOf54(): void
    {
        $vector = $this->read('[' . self::LARGEST . ',-' . self::LARGEST . '.0]', dimensions: 2);

        self::assertInstanceOf(EmbeddingVector::class, $vector);
        self::assertSame([18_014_398_509_481_984.0, -18_014_398_509_481_984.0], $vector->coordinates);
    }

    #[Test]
    public function theDigestCoversTheTextThatTheModelSent(): void
    {
        $json = ' [1.0, -2] ';
        $vector = $this->read($json, dimensions: 2);

        self::assertInstanceOf(EmbeddingVector::class, $vector);
        self::assertSame(hash('sha256', $json), $vector->sourceDigest);
    }

    #[Test]
    public function aVectorHasUpTo16000Dimensions(): void
    {
        $vector = $this->read('[' . implode(', ', array_fill(0, 16_000, '-1.2345678901234567e-10')) . ']', dimensions: 16_000);

        self::assertInstanceOf(EmbeddingVector::class, $vector);
        self::assertCount(16_000, $vector->coordinates);
        self::assertSame(16_000, $vector->space->dimensions);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aTextHasAtMost1MiBAnd16000Numbers(): void
    {
        self::assertInstanceOf(EmbeddingVector::class, $this->read(str_pad('[1,2]', 1_048_576), dimensions: 2));
        self::assertSame(VectorFailure::MalformedInput, $this->read(str_pad('[1,2]', 1_048_577), dimensions: 2));
        self::assertSame(VectorFailure::InvalidDimension, $this->read('[' . implode(',', array_fill(0, 16_000, 1)) . ']', dimensions: 2));
        self::assertSame(VectorFailure::MalformedInput, $this->read('[' . implode(',', array_fill(0, 16_001, 1)) . ']', dimensions: 2));
    }

    /** @return iterable<string, array{string, int, VectorFailure}> */
    public static function notVectors(): iterable
    {
        yield 'no JSON' => ['1,2', 2, VectorFailure::MalformedInput];
        yield 'an unfinished list' => ['[1', 1, VectorFailure::MalformedInput];
        yield 'a list in the list' => ['[[1]]', 1, VectorFailure::MalformedInput];
        yield 'not a number' => ['[NaN]', 1, VectorFailure::MalformedInput];
        yield 'too large for 64 bits' => ['[1e400]', 1, VectorFailure::MalformedInput];
        yield 'too small for 64 bits' => ['[1e-400]', 1, VectorFailure::MalformedInput];
        yield 'an object' => ['{"0":1}', 1, VectorFailure::InvalidDimension];
        yield 'one number' => ['1', 1, VectorFailure::InvalidDimension];
        yield 'an empty list' => ['[]', 1, VectorFailure::InvalidDimension];
        yield 'a number too few' => ['[1]', 2, VectorFailure::InvalidDimension];
        yield 'a number too many' => ['[1,2]', 1, VectorFailure::InvalidDimension];
        yield 'a text' => ['["1"]', 1, VectorFailure::InvalidCoordinate];
        yield 'true' => ['[true,1]', 2, VectorFailure::InvalidCoordinate];
        yield 'null' => ['[1,null]', 2, VectorFailure::InvalidCoordinate];
        // Both would be 2^54 after they were rounded to 64 bits.
        yield 'just above the largest' => ['[18014398509481985.0]', 1, VectorFailure::InvalidCoordinate];
        yield 'just below the smallest' => ['[1,-18014398509481985.0]', 2, VectorFailure::InvalidCoordinate];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('notVectors')]
    public function everythingElseIsRefusedWithItsReason(string $json, int $dimensions, VectorFailure $expected): void
    {
        self::assertSame($expected, $this->read($json, dimensions: $dimensions));
    }

    /** @return list<float> */
    private function coordinates(string $json): array
    {
        $vector = $this->read($json, dimensions: 3_000);
        self::assertInstanceOf(EmbeddingVector::class, $vector);

        return $vector->coordinates;
    }

    private function read(string $json, int $dimensions): EmbeddingVector|VectorFailure
    {
        return EmbeddingVector::fromJson($json, Samples::space(dimensions: $dimensions));
    }
}
