<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\Tests\Unit\ValueObject;

use KaririCode\AI\Knowledge\Tests\Support\ExampleRecords;
use KaririCode\AI\Knowledge\ValueObject\Evidence;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class EvidenceTest extends TestCase
{
    #[Test]
    public function theSameTextInTheSameInvocationHasTheSameId(): void
    {
        $evidence = ExampleRecords::evidence();

        self::assertSame($evidence->id, ExampleRecords::evidence(at: '2027-01-01T00:00:00Z')->id);
        self::assertNotSame($evidence->id, ExampleRecords::evidence(invocationId: 'question-2')->id);
    }

    #[Test]
    public function itPointsAtTheTextItHolds(): void
    {
        $reference = ExampleRecords::evidence()->reference();

        self::assertSame(
            ['invoices', '2026-12', 'invoice-42', 'body', ExampleRecords::lineage()->provenanceHash],
            [$reference->corpusId, $reference->corpusRevision, $reference->documentId, $reference->chunkId, $reference->provenanceHash],
        );
    }

    #[Test]
    #[Group('fail-closed')]
    public function thereIsNoEvidenceWithAnotherTextOrWithoutAnInvocation(): void
    {
        foreach ([ExampleRecords::text() . "\n", 'Invoice 42 was not paid.', ''] as $text) {
            self::assertNull($this->evidence(content: $text));
        }
        foreach (['', "a\nb", str_repeat('a', 129)] as $invocationId) {
            self::assertNull($this->evidence(invocationId: $invocationId));
        }
        self::assertNotNull($this->evidence());
    }

    private function evidence(?string $content = null, string $invocationId = 'question-1'): ?Evidence
    {
        return Evidence::of(
            lineage: ExampleRecords::lineage(),
            content: $content ?? ExampleRecords::text(),
            invocationId: $invocationId,
            capturedAt: new \DateTimeImmutable(),
        );
    }
}
