<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\Tests\Unit\ValueObject;

use KaririCode\AI\Knowledge\ValueObject\PublishedRevision;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class PublishedRevisionTest extends TestCase
{
    #[Test]
    public function bothRevisionsCount(): void
    {
        $revision = new PublishedRevision(corpusRevision: '1', sourceRevision: 'r1');

        self::assertTrue($revision->equals(new PublishedRevision(corpusRevision: '1', sourceRevision: 'r1')));
        self::assertFalse($revision->equals(new PublishedRevision(corpusRevision: '2', sourceRevision: 'r1')));
        self::assertFalse($revision->equals(new PublishedRevision(corpusRevision: '1', sourceRevision: 'r2')));
    }
}
