<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\Tests\Conformance;

use KaririCode\Serializer\Core\CanonicalJson;
use KaririCode\Serializer\Core\StrictJsonReader;
use KaririCode\Serializer\Exception\MalformedPayloadException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[Group('fail-closed')]
final class ObservedNumberDependencyTest extends TestCase
{
    #[Test]
    public function exactSourceBoundIsCheckedBeforeBinary32Transfer(): void
    {
        $endpoint = StrictJsonReader::readObserved(json: '18014398509481984', maxInputBytes: 512, maxObservationWork: 1);
        $outside = StrictJsonReader::readObserved(json: '18014398509481985.0', maxInputBytes: 512, maxObservationWork: 1);
        self::assertCount(1, $endpoint->numbers);
        self::assertCount(1, $outside->numbers);
        self::assertSame(0, $endpoint->numbers[0]->compareToInteger(18_014_398_509_481_984));
        self::assertGreaterThan(0, $outside->numbers[0]->compareToInteger(18_014_398_509_481_984));
        self::assertSame('18014398509481985.0', $outside->numbers[0]->lexeme);
    }

    #[Test]
    public function stagedQuantizationPreservesTheObservedSourceLexeme(): void
    {
        $lexeme = '1.0000000596046447753906250000000001';
        $read = StrictJsonReader::readObserved(json: $lexeme, maxInputBytes: 512, maxObservationWork: 1);
        self::assertIsFloat($read->value);
        self::assertSame($lexeme, $read->numbers[0]->lexeme);
        $bits = pack('g', $read->value);
        self::assertSame('0000803f', bin2hex($bits));
        $coordinate = unpack('gcoordinate', $bits)['coordinate'] ?? null;
        self::assertIsFloat($coordinate);
        self::assertSame('1', CanonicalJson::of($coordinate));
    }

    #[Test]
    public function vectorCoordinatesAreBoundToTheirExactSourcePaths(): void
    {
        $json = '{"index":9007199254740991,"dimension":2,"vector":[-18014398509481984.0,18014398509481984.0]}';
        $read = StrictJsonReader::readObserved(json: $json, maxInputBytes: strlen($json), maxObservationWork: 10);
        self::assertCount(4, $read->numbers);
        self::assertSame(['index'], $read->numbers[0]->path);
        self::assertSame(0, $read->numbers[0]->compareToInteger(9_007_199_254_740_991));
        self::assertSame(['dimension'], $read->numbers[1]->path);
        self::assertSame(0, $read->numbers[1]->compareToInteger(2));
        self::assertSame(['vector', 0], $read->numbers[2]->path);
        self::assertSame(0, $read->numbers[2]->compareToInteger(-18_014_398_509_481_984));
        self::assertSame(['vector', 1], $read->numbers[3]->path);
        self::assertSame(0, $read->numbers[3]->compareToInteger(18_014_398_509_481_984));
    }

    #[Test]
    public function negativeCoordinateOutsideTheBoundStaysObservable(): void
    {
        $read = StrictJsonReader::readObserved(json: '[-18014398509481985.0]', maxInputBytes: 512, maxObservationWork: 2);
        self::assertCount(1, $read->numbers);
        self::assertSame([0], $read->numbers[0]->path);
        self::assertSame('-18014398509481985.0', $read->numbers[0]->lexeme);
        self::assertLessThan(0, $read->numbers[0]->compareToInteger(-18_014_398_509_481_984));
    }

    #[Test]
    public function vectorObservationBudgetRefusesAnIncompleteRead(): void
    {
        $json = '{"index":9007199254740991,"dimension":2,"vector":[-18014398509481984.0,18014398509481984.0]}';
        $this->expectException(MalformedPayloadException::class);
        StrictJsonReader::readObserved(json: $json, maxInputBytes: strlen($json), maxObservationWork: 9);
    }
}
