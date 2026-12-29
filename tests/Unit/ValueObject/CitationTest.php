<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\Tests\Unit\ValueObject;

use KaririCode\AI\Knowledge\Tests\Support\ExampleRecords;
use KaririCode\AI\Knowledge\ValueObject\Citation;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class CitationTest extends TestCase
{
    #[Test]
    public function anEvidenceIsCitedUnderOneId(): void
    {
        $evidence = ExampleRecords::evidence();
        $citation = Citation::of($evidence);

        self::assertSame($evidence, $citation->evidence);
        self::assertSame('cit_' . substr($evidence->id, 3), $citation->id);
        self::assertSame($citation->id, Citation::of(ExampleRecords::evidence())->id);
        self::assertNotSame($citation->id, Citation::of(ExampleRecords::evidence(invocationId: 'question-2'))->id);
    }
}
