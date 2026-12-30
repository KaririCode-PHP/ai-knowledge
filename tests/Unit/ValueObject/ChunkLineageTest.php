<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\Tests\Unit\ValueObject;

use KaririCode\AI\Knowledge\ValueObject\Chunk;
use KaririCode\AI\Knowledge\ValueObject\ChunkLineage;
use KaririCode\AI\Knowledge\ValueObject\Corpus;
use KaririCode\AI\Knowledge\ValueObject\EmbeddingSpace;
use KaririCode\AI\Knowledge\ValueObject\SourceDocument;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ChunkLineageTest extends TestCase
{
    private const array FIELDS = [
        'tenant_id' => 'acme',
        'source_ref' => 'erp://invoices/42',
        'source_revision' => 'r1',
        'corpus_id' => 'invoices',
        'corpus_revision' => '1',
        'document_id' => 'invoice-42',
        'chunk_id' => 'body',
        'chunk_index' => 0,
        'content' => 'Invoice 42 is paid.',
        'embedding_model' => 'bge-m3',
        'embedding_revision' => '2024-07',
        'embedding_dimensions' => 3,
    ];

    #[Test]
    public function theHashCoversTheCanonicalJsonOfTheTwelveFields(): void
    {
        $lineage = $this->lineage();
        $digest = hash('sha256', 'Invoice 42 is paid.');

        self::assertSame($digest, $lineage->contentDigest);
        // Written by hand, in the order of RFC 8785.
        self::assertSame('sha256:' . hash('sha256', '{"chunk_id":"body","chunk_index":0,"content_digest":"' . $digest
            . '","corpus_id":"invoices","corpus_revision":"1","document_id":"invoice-42","embedding_dimensions":3,"embedding_model":"bge-m3"'
            . ',"embedding_revision":"2024-07","source_ref":"erp://invoices/42","source_revision":"r1","tenant_id":"acme"}'), $lineage->provenanceHash);
    }

    /** @return iterable<string, array{string, string|int}> */
    public static function changes(): iterable
    {
        foreach (self::FIELDS as $name => $value) {
            yield $name => [$name, \is_int($value) ? $value + 1 : $value . '!'];
        }
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('changes')]
    public function everyFieldChangesTheHash(string $name, string|int $value): void
    {
        self::assertNotSame($this->lineage()->provenanceHash, $this->lineage([$name => $value])->provenanceHash);
    }

    #[Test]
    #[Group('fail-closed')]
    public function thereIsNoLineageWithoutATenant(): void
    {
        $lineage = $this->lineage();
        $chunk = Chunk::of(id: 'body', index: 0, content: 'Invoice 42 is paid.');
        self::assertNotNull($chunk);

        foreach (['', "acme\n", str_repeat('a', 129)] as $tenantId) {
            self::assertNull(ChunkLineage::of(tenantId: $tenantId, corpus: $lineage->corpus, document: $lineage->document, chunk: $chunk));
        }
    }

    /** @param array<string, string|int> $changes */
    private function lineage(array $changes = []): ChunkLineage
    {
        $fields = array_replace(self::FIELDS, $changes);
        $space = EmbeddingSpace::l2(
            model: (string) $fields['embedding_model'],
            revision: (string) $fields['embedding_revision'],
            dimensions: (int) $fields['embedding_dimensions'],
        );
        self::assertNotNull($space);
        $corpus = Corpus::of(id: (string) $fields['corpus_id'], revision: (string) $fields['corpus_revision'], space: $space);
        $document = SourceDocument::of(
            id: (string) $fields['document_id'],
            reference: (string) $fields['source_ref'],
            revision: (string) $fields['source_revision'],
        );
        $chunk = Chunk::of(id: (string) $fields['chunk_id'], index: (int) $fields['chunk_index'], content: (string) $fields['content']);
        self::assertNotNull($corpus);
        self::assertNotNull($document);
        self::assertNotNull($chunk);
        $lineage = ChunkLineage::of(tenantId: (string) $fields['tenant_id'], corpus: $corpus, document: $document, chunk: $chunk);
        self::assertNotNull($lineage);

        return $lineage;
    }
}
