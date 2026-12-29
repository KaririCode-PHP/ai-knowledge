<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\Tests\Integration\Database;

use KaririCode\AI\Knowledge\Core\CitationJson;
use KaririCode\AI\Knowledge\Core\EvidenceJson;
use KaririCode\AI\Knowledge\Enum\CorpusPermission;
use KaririCode\AI\Knowledge\Enum\MaterializationRefusal;
use KaririCode\AI\Knowledge\Tests\Support\DatabaseTestCase;
use KaririCode\AI\Knowledge\Tests\Support\RequestContext;
use KaririCode\AI\Knowledge\Tests\Support\Samples;
use KaririCode\AI\Knowledge\Tests\Support\Staff;
use KaririCode\AI\Knowledge\ValueObject\ChunkLineage;
use KaririCode\AI\Knowledge\ValueObject\ChunkReference;
use KaririCode\AI\Knowledge\ValueObject\Citation;
use KaririCode\AI\Knowledge\ValueObject\EmbeddedChunk;
use KaririCode\AI\Knowledge\ValueObject\Evidence;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

final class MaterializationTest extends DatabaseTestCase
{
    #[Test]
    public function aHitGivesItsTextWithTheLineageThatWasStored(): void
    {
        $chunk = Samples::chunk(id: 'note', index: 7, content: "Fatura 42: não paga.\n'; DROP TABLE kc_ai_chunk; --");
        $this->store(chunks: [new EmbeddedChunk(chunk: $chunk, vector: Samples::vector([0, 0, 0]))]);

        $evidence = $this->retrieval(clock: static fn(): \DateTimeImmutable => new \DateTimeImmutable('2026-12-29T12:00:00Z'))
            ->materialize($this->hits()[0]->reference, 'question-1');

        self::assertInstanceOf(Evidence::class, $evidence);
        self::assertSame($chunk->content, $evidence->content);
        self::assertEquals(
            ChunkLineage::of(tenantId: 'acme', corpus: Samples::corpus(), document: Samples::document(), chunk: $chunk),
            $evidence->lineage,
        );
        self::assertSame('question-1', $evidence->invocationId);
        self::assertSame('2026-12-29T12:00:00Z', $evidence->capturedAt->format('Y-m-d\TH:i:s\Z'));
    }

    #[Test]
    public function theRecordsOfAnAnswerAreCheckedWithoutTheDatabase(): void
    {
        $this->store();
        $evidence = $this->evidence();
        $record = EvidenceJson::write($evidence);
        $citation = CitationJson::write(Citation::of($evidence));

        $read = EvidenceJson::read(json: $record, content: $evidence->content, reader: new Staff('eva', ['tenant_id' => 'acme']));

        self::assertNotNull($read);
        self::assertNotNull(CitationJson::read($citation, $read));
        self::assertNull(EvidenceJson::read(json: $record, content: $evidence->content, reader: new Staff('ana', ['tenant_id' => 'globex'])));
    }

    #[Test]
    public function theClockIsThatOfTheMachineByDefault(): void
    {
        $this->store();
        $before = time();
        $capturedAt = $this->evidence()->capturedAt->getTimestamp();

        self::assertGreaterThanOrEqual($before, $capturedAt);
        self::assertLessThanOrEqual(time(), $capturedAt);
    }

    #[Test]
    #[Group('fail-closed')]
    public function theAccessIsCheckedAgain(): void
    {
        $this->store();
        $hit = $this->hits()[0];
        $evidence = $this->evidence();
        self::assertSame('Invoice 42 is paid.', $this->read($hit));

        self::assertTrue($this->grants()->revoke('invoices', 'ana', CorpusPermission::Read));

        self::assertSame('Unavailable', $this->read($hit));
        self::assertSame(MaterializationRefusal::Unavailable, $this->retrieval()->materialize($evidence->reference(), 'question-1'));
    }

    /** @return iterable<string, array{RequestContext}> */
    public static function strangers(): iterable
    {
        yield 'nobody' => [RequestContext::signedOut()];
        yield 'an actor without a grant' => [RequestContext::of('eva', 'acme')];
        yield 'an actor who may write only' => [RequestContext::of('ivo', 'acme')];
        yield 'the same actor in another tenant, with a grant there' => [RequestContext::of('ana', 'globex')];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('strangers')]
    public function aReferenceIsNoRight(RequestContext $context): void
    {
        $this->store();

        self::assertSame('Unavailable', $this->read($this->hits()[0], $context));
    }

    /** @return iterable<string, array{array<string, string>}> */
    public static function otherReferences(): iterable
    {
        yield 'another corpus' => [['corpusId' => 'contracts']];
        yield 'another corpus revision' => [['corpusRevision' => '2']];
        yield 'another document' => [['documentId' => 'invoice-43']];
        yield 'another chunk' => [['chunkId' => 'note']];
        yield 'another text' => [['provenanceHash' => 'sha256:' . str_repeat('0', 64)]];
        yield 'an empty name' => [['chunkId' => '']];
        yield 'a NUL, which PostgreSQL would answer with an error' => [['documentId' => "invoice-42\0"]];
        yield 'bytes that are no text' => [['corpusId' => "\xFF"]];
    }

    /** @param array<string, string> $change */
    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('otherReferences')]
    public function aReferenceThatNoSearchReturnedGivesNothing(array $change): void
    {
        $this->store();
        $hit = $this->hits()[0]->reference;
        $reference = new ChunkReference(
            corpusId: $change['corpusId'] ?? $hit->corpusId,
            corpusRevision: $change['corpusRevision'] ?? $hit->corpusRevision,
            documentId: $change['documentId'] ?? $hit->documentId,
            chunkId: $change['chunkId'] ?? $hit->chunkId,
            provenanceHash: $change['provenanceHash'] ?? $hit->provenanceHash,
        );

        self::assertSame(MaterializationRefusal::Unavailable, $this->retrieval()->materialize($reference, 'question-1'));
    }

    #[Test]
    #[Group('fail-closed')]
    public function theInvocationNeedsAnId(): void
    {
        $this->store();

        foreach (['', "a\nb", str_repeat('a', 129)] as $invocationId) {
            self::assertSame(
                MaterializationRefusal::InvalidInvocation,
                $this->retrieval()->materialize($this->hits()[0]->reference, $invocationId),
            );
        }
    }

    /** @return iterable<string, array{string}> */
    public static function changesOfAnAdministrator(): iterable
    {
        yield 'the text' => ["UPDATE kc_ai_chunk SET content = 'Invoice 42 is not paid.'"];
        yield 'the text and its digest' => [
            "UPDATE kc_ai_chunk SET content = 'No.', content_digest = encode(sha256(convert_to('No.', 'UTF8')), 'hex')",
        ];
        yield 'the digest' => ["UPDATE kc_ai_chunk SET content_digest = repeat('0', 64)"];
        yield 'the provenance hash' => ["UPDATE kc_ai_chunk SET provenance_hash = 'sha256:' || repeat('0', 64)"];
        yield 'the index' => ['UPDATE kc_ai_chunk SET chunk_index = 1'];
        yield 'the reference' => ["UPDATE kc_ai_document SET source_ref = 'erp://invoices/43'"];
        yield 'the model' => ["UPDATE kc_ai_corpus SET embedding_revision = '2'"];
        yield 'a reference that this library would not store' => ["UPDATE kc_ai_document SET source_ref = E'erp://\\n'"];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('changesOfAnAdministrator')]
    public function aRowThatSomebodyChangedIsNotHandedOut(string $change): void
    {
        $this->store();
        $hit = $this->hits()[0];

        self::$database->owner->exec($change);

        self::assertSame('IntegrityMismatch', $this->read($hit));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aHitOfTheOldTextDoesNotGiveTheNewOne(): void
    {
        $this->store();
        $hit = $this->hits()[0];

        $this->store(
            document: Samples::document(revision: 'r2'),
            chunks: Samples::text('Invoice 42 is open again.'),
            replaces: $this->ingestion()->published('invoices', 'invoice-42'),
        );

        self::assertSame('Unavailable', $this->read($hit));
        self::assertSame('Invoice 42 is open again.', $this->read($this->hits()[0]));
    }

    private function evidence(): Evidence
    {
        $evidence = $this->retrieval()->materialize($this->hits()[0]->reference, 'question-1');
        self::assertInstanceOf(Evidence::class, $evidence);

        return $evidence;
    }
}
