<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\Tests\Unit\ValueObject;

use KaririCode\AI\Knowledge\ValueObject\Chunk;
use KaririCode\AI\Knowledge\ValueObject\SourceDocument;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ChunkTest extends TestCase
{
    #[Test]
    public function theDigestCoversTheBytesOfTheText(): void
    {
        self::assertSame(hash('sha256', "a\n"), Chunk::of(id: 'body', index: 0, content: "a\n")?->contentDigest);
        self::assertNotSame(
            Chunk::of(id: 'body', index: 0, content: "caf\u{E9}")?->contentDigest,
            Chunk::of(id: 'body', index: 0, content: "cafe\u{301}")?->contentDigest,
        );
    }

    #[Test]
    public function theLimitsAreInside(): void
    {
        $chunk = Chunk::of(id: 'body', index: 9_007_199_254_740_991, content: str_repeat('é', 32_768));

        self::assertSame(9_007_199_254_740_991, $chunk?->index);
        self::assertSame(65_536, \strlen($chunk->content));
    }

    /** @return iterable<string, array{string, int, string}> */
    public static function notChunks(): iterable
    {
        yield 'no id' => ['', 0, 'text'];
        yield 'a negative index' => ['body', -1, 'text'];
        yield 'an index that JavaScript rounds' => ['body', 9_007_199_254_740_992, 'text'];
        yield 'no text' => ['body', 0, ''];
        yield 'a byte too many' => ['body', 0, str_repeat('a', 65_537)];
        yield 'a NUL, which PostgreSQL cannot store' => ['body', 0, "a\0b"];
        yield 'not UTF-8' => ['body', 0, "caf\xE9"];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('notChunks')]
    public function nothingElseIsAChunk(string $id, int $index, string $content): void
    {
        self::assertNull(Chunk::of(id: $id, index: $index, content: $content));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aDocumentNeedsAnIdAReferenceAndARevision(): void
    {
        $document = SourceDocument::of(id: 'invoice-42', reference: str_repeat('é', 512), revision: 'r1');

        self::assertSame(['invoice-42', 'r1'], [$document?->id, $document?->revision]);
        self::assertNull(SourceDocument::of(id: '', reference: 'erp://42', revision: 'r1'));
        self::assertNull(SourceDocument::of(id: 'invoice-42', reference: '', revision: 'r1'));
        self::assertNull(SourceDocument::of(id: 'invoice-42', reference: str_repeat('é', 513), revision: 'r1'));
        self::assertNull(SourceDocument::of(id: 'invoice-42', reference: 'erp://42', revision: ''));
    }
}
