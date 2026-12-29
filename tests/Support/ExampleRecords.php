<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\Tests\Support;

use KaririCode\AI\Knowledge\ValueObject\Chunk;
use KaririCode\AI\Knowledge\ValueObject\ChunkLineage;
use KaririCode\AI\Knowledge\ValueObject\Corpus;
use KaririCode\AI\Knowledge\ValueObject\EmbeddingSpace;
use KaririCode\AI\Knowledge\ValueObject\Evidence;
use KaririCode\AI\Knowledge\ValueObject\SourceDocument;

/** The records of tests/fixtures/. tests/validate_schemas.py computes the same bytes without this library. */
final readonly class ExampleRecords
{
    public static function text(): string
    {
        return self::file('source.txt');
    }

    public static function evidenceJson(): string
    {
        return rtrim(self::file('evidence.example.json'), "\n");
    }

    public static function citationJson(): string
    {
        return rtrim(self::file('citation.example.json'), "\n");
    }

    public static function lineage(): ChunkLineage
    {
        $space = EmbeddingSpace::l2(model: 'bge-m3', revision: '2024-07', dimensions: 1_024) ?? throw new \LogicException();

        return ChunkLineage::of(
            tenantId: 'acme',
            corpus: Corpus::of(id: 'invoices', revision: '2026-12', space: $space) ?? throw new \LogicException(),
            document: SourceDocument::of(id: 'invoice-42', reference: 'erp://invoices/42/cópia', revision: '7') ?? throw new \LogicException(),
            chunk: Chunk::of(id: 'body', index: 4, content: self::text()) ?? throw new \LogicException(),
        ) ?? throw new \LogicException();
    }

    public static function evidence(string $invocationId = 'question-1', string $at = '2026-12-29T12:00:00Z'): Evidence
    {
        return Evidence::of(
            lineage: self::lineage(),
            content: self::text(),
            invocationId: $invocationId,
            capturedAt: new \DateTimeImmutable($at),
        ) ?? throw new \LogicException();
    }

    private static function file(string $name): string
    {
        return (string) file_get_contents(\dirname(__DIR__) . '/fixtures/' . $name);
    }
}
