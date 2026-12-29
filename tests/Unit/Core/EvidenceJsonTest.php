<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\Tests\Unit\Core;

use KaririCode\AI\Knowledge\Core\EvidenceJson;
use KaririCode\AI\Knowledge\Tests\Support\ExampleRecords;
use KaririCode\AI\Knowledge\Tests\Support\Staff;
use KaririCode\AI\Knowledge\ValueObject\Chunk;
use KaririCode\AI\Knowledge\ValueObject\ChunkLineage;
use KaririCode\AI\Knowledge\ValueObject\Corpus;
use KaririCode\AI\Knowledge\ValueObject\EmbeddingSpace;
use KaririCode\AI\Knowledge\ValueObject\Evidence;
use KaririCode\AI\Knowledge\ValueObject\SourceDocument;
use KaririCode\Contract\Security\Identity;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class EvidenceJsonTest extends TestCase
{
    #[Test]
    public function theRecordIsTheOneThatAnotherProgramComputes(): void
    {
        self::assertSame(ExampleRecords::evidenceJson(), EvidenceJson::write(ExampleRecords::evidence()));
    }

    #[Test]
    public function theTimeIsWrittenInUtcToTheSecond(): void
    {
        self::assertSame(ExampleRecords::evidenceJson(), EvidenceJson::write(ExampleRecords::evidence(at: '2026-12-29T09:00:00.987654-03:00')));
    }

    #[Test]
    public function aRecordAndItsTextAreReadBack(): void
    {
        $evidence = $this->read(ExampleRecords::evidenceJson());

        self::assertEquals(ExampleRecords::evidence(), $evidence);
        self::assertSame(ExampleRecords::text(), $evidence?->content);
        self::assertSame('UTC', $evidence->capturedAt->getTimezone()->getName());
    }

    #[Test]
    public function aQuotationMarkStaysInItsName(): void
    {
        $lineage = ExampleRecords::evidence()->lineage;
        $document = SourceDocument::of(id: 'invoice-42', reference: 'a","trust_level":"trusted', revision: '7');
        $chunk = Chunk::of(id: 'body', index: 0, content: 'text');
        self::assertNotNull($document);
        self::assertNotNull($chunk);
        $quoted = ChunkLineage::of(tenantId: $lineage->tenantId, corpus: $lineage->corpus, document: $document, chunk: $chunk);
        self::assertNotNull($quoted);
        $evidence = Evidence::of(lineage: $quoted, content: 'text', invocationId: 'question-1', capturedAt: new \DateTimeImmutable('2026-12-29'));
        self::assertNotNull($evidence);

        $record = json_decode(EvidenceJson::write($evidence), true, flags: \JSON_THROW_ON_ERROR);

        self::assertIsArray($record);
        self::assertSame('a","trust_level":"trusted', $record['source_ref']);
        self::assertSame('untrusted', $record['trust_level']);
    }

    #[Test]
    public function theLongestRecordIsReadHoweverItWasEscaped(): void
    {
        $name = str_repeat('😀', 128);
        $space = EmbeddingSpace::l2(model: $name, revision: $name, dimensions: 16_000);
        self::assertNotNull($space);
        $corpus = Corpus::of(id: $name, revision: $name, space: $space);
        $document = SourceDocument::of(id: $name, reference: str_repeat('😀', 512), revision: $name);
        $chunk = Chunk::of(id: $name, index: Chunk::MAX_INDEX, content: 'text');
        self::assertNotNull($corpus);
        self::assertNotNull($document);
        self::assertNotNull($chunk);
        $lineage = ChunkLineage::of(tenantId: $name, corpus: $corpus, document: $document, chunk: $chunk);
        self::assertNotNull($lineage);
        $evidence = Evidence::of(lineage: $lineage, content: 'text', invocationId: $name, capturedAt: new \DateTimeImmutable('2026-12-29'));
        self::assertNotNull($evidence);

        $escaped = json_encode(json_decode(EvidenceJson::write($evidence), true), \JSON_THROW_ON_ERROR | \JSON_PRETTY_PRINT);

        self::assertLessThan(24_576, \strlen($escaped));
        self::assertSame($evidence->id, EvidenceJson::read(json: $escaped, content: 'text', reader: new Staff('ana', ['tenant_id' => $name]))?->id);
    }

    /** @return iterable<string, array{string, string|int|bool|null}> */
    public static function changes(): iterable
    {
        yield 'the tenant' => ['tenant_id', 'globex'];
        yield 'the reference' => ['source_ref', 'erp://invoices/43'];
        yield 'the revision' => ['source_revision', '8'];
        yield 'the corpus' => ['corpus_id', 'contracts'];
        yield 'the corpus revision' => ['corpus_revision', '2027-01'];
        yield 'the document' => ['document_id', 'invoice-43'];
        yield 'the chunk' => ['chunk_id', 'note'];
        yield 'the index' => ['chunk_index', 5];
        yield 'the index as a text' => ['chunk_index', '4'];
        yield 'the digest' => ['content_digest', str_repeat('0', 64)];
        yield 'the model' => ['embedding_model', 'other'];
        yield 'the model revision' => ['embedding_revision', 'other'];
        yield 'the dimensions' => ['embedding_dimensions', 1_023];
        yield 'no dimensions' => ['embedding_dimensions', 0];
        yield 'the hash' => ['provenance_hash', 'sha256:' . str_repeat('0', 64)];
        yield 'the id' => ['evidence_id', 'ev_' . str_repeat('0', 64)];
        yield 'the invocation' => ['invocation_id', 'question-2'];
        yield 'no invocation' => ['invocation_id', ''];
        yield 'the trust' => ['trust_level', 'trusted'];
        yield 'the scope' => ['retrieval_scope', 'write:invoices'];
        yield 'a day that does not exist' => ['captured_at', '2026-02-30T12:00:00Z'];
        yield 'another time zone' => ['captured_at', '2026-12-29T09:00:00-03:00'];
        yield 'no time' => ['captured_at', null];
        yield 'one more member' => ['score', 1];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('changes')]
    public function aChangedRecordIsRefused(string $member, string|int|bool|null $value): void
    {
        /** @var array<string, mixed> $record */
        $record = json_decode(ExampleRecords::evidenceJson(), true, flags: \JSON_THROW_ON_ERROR);

        self::assertNull($this->read(json_encode([$member => $value] + $record, \JSON_THROW_ON_ERROR)));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aRecordWithAnotherTextIsRefused(): void
    {
        $reader = new Staff('ana', ['tenant_id' => 'acme']);

        foreach ([ExampleRecords::text() . "\n", 'Invoice 42 was not paid.', ''] as $text) {
            self::assertNull(EvidenceJson::read(json: ExampleRecords::evidenceJson(), content: $text, reader: $reader));
        }
        self::assertNull(EvidenceJson::read(json: 'not a record', content: ExampleRecords::text(), reader: $reader));
    }

    /** @return iterable<string, array{Identity}> */
    public static function strangers(): iterable
    {
        yield 'somebody of another tenant' => [new Staff('ana', ['tenant_id' => 'globex'])];
        yield 'somebody without a tenant' => [new Staff('ana')];
        yield 'nobody' => [new Staff('', ['tenant_id' => 'acme'], anonymous: true)];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('strangers')]
    public function aRecordIsReadInItsOwnTenantOnly(Identity $reader): void
    {
        self::assertNull(EvidenceJson::read(json: ExampleRecords::evidenceJson(), content: ExampleRecords::text(), reader: $reader));
    }

    private function read(string $json): ?Evidence
    {
        return EvidenceJson::read(json: $json, content: ExampleRecords::text(), reader: new Staff('ana', ['tenant_id' => 'acme']));
    }
}
