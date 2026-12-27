<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\Tests\Conformance;

use KaririCode\Serializer\Core\CanonicalJson;
use KaririCode\Serializer\Core\StrictJsonReader;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('fail-closed')]
final class ObservedNumberDependencyTest extends TestCase
{
    public function testExactSourceBoundIsCheckedBeforeBinary32Transfer(): void
    {
        $endpoint = StrictJsonReader::readObserved(json: '18014398509481984', maxInputBytes: 512, maxObservationWork: 1);
        $outside = StrictJsonReader::readObserved(json: '18014398509481985.0', maxInputBytes: 512, maxObservationWork: 1);
        self::assertCount(1, $endpoint->numbers);
        self::assertCount(1, $outside->numbers);
        self::assertSame(0, $endpoint->numbers[0]->compareToInteger(18_014_398_509_481_984));
        self::assertGreaterThan(0, $outside->numbers[0]->compareToInteger(18_014_398_509_481_984));
        self::assertSame('18014398509481985.0', $outside->numbers[0]->lexeme);
    }

    public function testStagedQuantizationPreservesTheObservedSourceLexeme(): void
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
}
