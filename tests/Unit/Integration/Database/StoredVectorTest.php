<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\Tests\Unit\Integration\Database;

use KaririCode\AI\Knowledge\Integration\Database\StoredVector;
use KaririCode\AI\Knowledge\Tests\Support\Samples;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class StoredVectorTest extends TestCase
{
    #[Test]
    public function theTextGivesTheSame32BitsBack(): void
    {
        $vector = Samples::vector([1.0, -0.0, 0.1]);

        self::assertSame('[1,0,0.10000000149011612]', StoredVector::text($vector));
        self::assertSame($vector->coordinates, array_map(floatval(...), (array) json_decode(StoredVector::text($vector))));
    }

    #[Test]
    public function theDigestIsThatOfWhatTheDatabaseSends(): void
    {
        // vector_send of pgvector: the dimensions, two unused bytes, 1.0, -2.0 and 0.5.
        self::assertSame(
            hash('sha256', "\x00\x03\x00\x00\x3F\x80\x00\x00\xC0\x00\x00\x00\x3F\x00\x00\x00"),
            StoredVector::digest(Samples::vector([1, -2, 0.5])),
        );
    }
}
