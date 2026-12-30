<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\Tests\Integration\Database;

use KaririCode\AI\Knowledge\Enum\CorpusPermission;
use KaririCode\AI\Knowledge\Enum\IngestionOutcome;
use KaririCode\AI\Knowledge\Tests\Support\DatabaseTestCase;
use KaririCode\AI\Knowledge\Tests\Support\RequestContext;
use KaririCode\AI\Knowledge\Tests\Support\Samples;
use KaririCode\AI\Knowledge\ValueObject\EmbeddedChunk;
use KaririCode\AI\Knowledge\ValueObject\EmbeddingVector;
use KaririCode\AI\Knowledge\ValueObject\PublishedRevision;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

final class IngestionTest extends DatabaseTestCase
{
    #[Test]
    public function theWholeLineageIsStored(): void
    {
        $this->store();

        $row = self::$database->owner->query(<<<'SQL'
            SELECT c.*, d.source_ref, d.withdrawn_at, s.embedding_model, s.embedding_revision, s.embedding_dimensions
            FROM kc_ai_chunk c
            JOIN kc_ai_document d USING (tenant_id, corpus_id, document_id)
            JOIN kc_ai_corpus s ON (s.tenant_id, s.corpus_id, s.corpus_revision) = (c.tenant_id, c.corpus_id, c.corpus_revision)
            SQL);
        self::assertNotFalse($row);
        $row = $row->fetch();
        self::assertIsArray($row);
        self::assertSame([
            'tenant_id' => 'acme',
            'corpus_id' => 'invoices',
            'document_id' => 'invoice-42',
            'chunk_id' => 'body',
            'corpus_revision' => '1',
            'source_revision' => 'r1',
            'chunk_index' => 0,
            'content' => 'Invoice 42 is paid.',
            'content_digest' => hash('sha256', 'Invoice 42 is paid.'),
            'provenance_hash' => $this->hits()[0]->reference->provenanceHash,
            'vector_digest' => hash('sha256', '[0,0,0]'),
            'embedding' => '[0,0,0]',
            'source_ref' => 'erp://invoices/invoice-42',
            'withdrawn_at' => null,
            'embedding_model' => 'synthetic',
            'embedding_revision' => '1',
            'embedding_dimensions' => 3,
        ], $row);
    }

    #[Test]
    public function theDatabaseHoldsTheBitsThatTheLibraryComputed(): void
    {
        [$numbers, $bits] = Samples::middles();
        $space = Samples::space(dimensions: 3_000);
        $vector = EmbeddingVector::fromJson('[' . implode(',', $numbers) . ']', $space);
        self::assertInstanceOf(EmbeddingVector::class, $vector);

        $this->store(chunks: Samples::text(vector: $vector), corpus: Samples::corpus(space: $space));

        // vector_send: the dimensions, two unused bytes and the coordinates.
        self::assertSame(
            bin2hex(pack('n2N*', 3_000, 0, ...$bits)),
            self::$database->value("SELECT encode(vector_send(embedding), 'hex') FROM kc_ai_chunk"),
        );
    }

    #[Test]
    public function theSameAttemptAgainChangesNothing(): void
    {
        $this->store(chunks: $this->twoChunks());
        $before = self::$database->value("SELECT string_agg(ctid::text || xmin::text, ',' ORDER BY chunk_id) FROM kc_ai_chunk");

        $again = $this->ingestion()->ingest(Samples::corpus(), Samples::document(), array_reverse($this->twoChunks()));

        self::assertSame(IngestionOutcome::Replayed, $again);
        self::assertSame($before, self::$database->value("SELECT string_agg(ctid::text || xmin::text, ',' ORDER BY chunk_id) FROM kc_ai_chunk"));
    }

    #[Test]
    public function aNewRevisionReplacesTheWholeOldOne(): void
    {
        $this->store(chunks: $this->twoChunks());
        $published = $this->ingestion()->published('invoices', 'invoice-42');
        self::assertEquals(new PublishedRevision(corpusRevision: '1', sourceRevision: 'r1'), $published);

        $this->store(document: Samples::document(revision: 'r2'), chunks: Samples::text('Paid.'), replaces: $published);

        self::assertSame(['invoice-42/body'], $this->found());
        self::assertSame('Paid.', self::$database->value('SELECT string_agg(content, chr(10)) FROM kc_ai_chunk'));
        self::assertSame('r2', $this->ingestion()->published('invoices', 'invoice-42')?->sourceRevision);
    }

    #[Test]
    public function aDocumentMovesToAnotherRevisionOfTheCorpus(): void
    {
        $second = Samples::corpus(revision: '2', space: Samples::space(revision: '2'));
        $this->store();

        $this->store(
            chunks: Samples::text(vector: Samples::vector([0, 0, 0], $second->space)),
            corpus: $second,
            replaces: $this->ingestion()->published('invoices', 'invoice-42'),
        );

        self::assertSame([], $this->found());
        self::assertSame(['invoice-42/body'], $this->found(corpus: $second));
    }

    /** @return iterable<string, array{?PublishedRevision, string, string}> */
    public static function lateAttempts(): iterable
    {
        yield 'a new revision that names no old one' => [null, 'r2', 'Other.'];
        yield 'the same revision with another text' => [null, 'r1', 'Other.'];
        yield 'the same revision with another text, on purpose' => [new PublishedRevision('1', 'r1'), 'r1', 'Other.'];
        yield 'a new revision after another one that is not there' => [new PublishedRevision('1', 'r0'), 'r2', 'Other.'];
        yield 'a new revision after one of another corpus revision' => [new PublishedRevision('0', 'r1'), 'r2', 'Other.'];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('lateAttempts')]
    public function anAttemptThatReplacesAnotherRevisionThanTheVisibleOneChangesNothing(
        ?PublishedRevision $replaces,
        string $revision,
        string $content,
    ): void {
        $this->store();

        $outcome = $this->ingestion()->ingest(
            corpus: Samples::corpus(),
            document: Samples::document(revision: $revision),
            chunks: Samples::text($content),
            replaces: $replaces,
        );

        self::assertSame(IngestionOutcome::Conflict, $outcome);
        self::assertSame('Invoice 42 is paid.', $this->read($this->hits()[0]));
    }

    #[Test]
    #[Group('fail-closed')]
    public function nothingIsReplacedWhereNothingIs(): void
    {
        self::assertSame(IngestionOutcome::Conflict, $this->ingestion()->ingest(
            corpus: Samples::corpus(),
            document: Samples::document(),
            chunks: Samples::text(),
            replaces: new PublishedRevision('1', 'r0'),
        ));
        self::assertSame('0 0', self::$database->value("SELECT (SELECT count(*) FROM kc_ai_corpus) || ' ' || (SELECT count(*) FROM kc_ai_document)"));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aWithdrawnDocumentKeepsItsIdAndNothingElse(): void
    {
        $this->store(chunks: $this->twoChunks());
        $hit = $this->hits()[0];
        $ingestion = $this->ingestion();

        self::assertSame(IngestionOutcome::Withdrawn, $ingestion->withdraw('invoices', 'invoice-42'));

        self::assertSame([], $this->found());
        self::assertSame('Unavailable', $this->read($hit));
        self::assertNull($ingestion->published('invoices', 'invoice-42'));
        self::assertSame(0, self::$database->value('SELECT count(*) FROM kc_ai_chunk'));
        self::assertSame(
            '{"corpus_id": "invoices", "read_lock": false, "tenant_id": "acme", "document_id": "invoice-42"}',
            self::$database->value("SELECT jsonb_strip_nulls(to_jsonb(d) - 'withdrawn_at')::text FROM kc_ai_document d WHERE withdrawn_at IS NOT NULL"),
        );
    }

    /** @return iterable<string, array{?PublishedRevision, string}> */
    public static function attemptsAfterAWithdrawal(): iterable
    {
        yield 'the same revision' => [null, 'r1'];
        yield 'a new one' => [null, 'r2'];
        yield 'one after the withdrawn one' => [new PublishedRevision('1', 'r1'), 'r2'];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('attemptsAfterAWithdrawal')]
    public function aWithdrawnDocumentDoesNotComeBack(?PublishedRevision $replaces, string $revision): void
    {
        $this->store();
        $ingestion = $this->ingestion();
        self::assertSame(IngestionOutcome::Withdrawn, $ingestion->withdraw('invoices', 'invoice-42'));
        $withdrawnAt = self::$database->value('SELECT withdrawn_at::text FROM kc_ai_document');

        self::assertSame(IngestionOutcome::Withdrawn, $ingestion->ingest(
            corpus: Samples::corpus(),
            document: Samples::document(revision: $revision),
            chunks: Samples::text(),
            replaces: $replaces,
        ));
        self::assertSame(IngestionOutcome::Withdrawn, $ingestion->withdraw('invoices', 'invoice-42'));

        self::assertSame([], $this->found());
        self::assertSame($withdrawnAt, self::$database->value('SELECT withdrawn_at::text FROM kc_ai_document'));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aWithdrawalHoldsForADocumentThatIsStoredLater(): void
    {
        $ingestion = $this->ingestion();
        self::assertSame(IngestionOutcome::Withdrawn, $ingestion->withdraw('invoices', 'invoice-42'));

        self::assertSame(IngestionOutcome::Withdrawn, $ingestion->ingest(Samples::corpus(), Samples::document(), Samples::text()));
        self::assertSame(IngestionOutcome::Stored, $ingestion->ingest(Samples::corpus(), Samples::document(id: 'invoice-43'), Samples::text()));
    }

    /** @return iterable<string, array{RequestContext}> */
    public static function strangers(): iterable
    {
        yield 'nobody' => [RequestContext::signedOut()];
        yield 'an actor without a grant' => [RequestContext::of('eva', 'acme')];
        yield 'an actor who may read only' => [RequestContext::of('ana', 'acme')];
        yield 'the same actor in a tenant without the corpus' => [RequestContext::of('ivo', 'initech')];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('strangers')]
    public function whoeverMayNotWriteToTheCorpusChangesNothing(RequestContext $context): void
    {
        $this->store();
        $ingestion = $this->ingestion($context);
        $published = new PublishedRevision('1', 'r1');

        self::assertNull($ingestion->published('invoices', 'invoice-42'));
        self::assertSame(IngestionOutcome::Denied, $ingestion->withdraw('invoices', 'invoice-42'));
        self::assertSame(IngestionOutcome::Denied, $ingestion->ingest(Samples::corpus(), Samples::document(id: 'invoice-43'), Samples::text()));
        self::assertSame(IngestionOutcome::Denied, $ingestion->ingest(
            corpus: Samples::corpus(),
            document: Samples::document(revision: 'r2'),
            chunks: Samples::text('Other.'),
            replaces: $published,
        ));
        self::assertSame(1, self::$database->value('SELECT count(*) FROM kc_ai_document'));
        self::assertSame('Invoice 42 is paid.', $this->read($this->hits()[0]));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aRightToWriteThatWasTakenAwayIsGone(): void
    {
        self::assertTrue($this->grants()->revoke('invoices', 'ivo', CorpusPermission::Write));

        self::assertSame(IngestionOutcome::Denied, $this->ingestion()->ingest(Samples::corpus(), Samples::document(), Samples::text()));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aNameThatCannotExistIsRefused(): void
    {
        $ingestion = $this->ingestion();

        foreach (['', "invoices\0", "\xFF"] as $name) {
            self::assertSame(IngestionOutcome::Denied, $ingestion->withdraw($name, 'invoice-42'));
            self::assertSame(IngestionOutcome::Denied, $ingestion->withdraw('invoices', $name));
            self::assertNull($ingestion->published($name, 'invoice-42'));
            self::assertNull($ingestion->published('invoices', $name));
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function aCorpusRevisionKeepsTheSpaceOfItsFirstDocument(): void
    {
        $this->store();
        $other = Samples::space(revision: '2');
        $chunks = Samples::text(vector: Samples::vector([0, 0, 0], $other));
        $next = Samples::document(id: 'invoice-43');

        // The vector is not in the space of the corpus as it is described, and then not in that of the corpus as it is stored.
        self::assertSame(IngestionOutcome::IncompatibleSpace, $this->ingestion()->ingest(Samples::corpus(), $next, $chunks));
        self::assertSame(IngestionOutcome::IncompatibleSpace, $this->ingestion()->ingest(Samples::corpus(space: $other), $next, $chunks));
        // The space is the reason also where the document is there already: to read its revision again would not help.
        self::assertSame(IngestionOutcome::IncompatibleSpace, $this->ingestion()->ingest(Samples::corpus(space: $other), Samples::document(), $chunks));

        self::assertSame(['invoice-42/body'], $this->found());
    }

    #[Test]
    #[Group('fail-closed')]
    public function everyVectorHasToBeInTheSpaceOfTheCorpus(): void
    {
        $chunks = [
            ...Samples::text(),
            new EmbeddedChunk(chunk: Samples::chunk(id: 'note', index: 1), vector: Samples::vector([0, 0], Samples::space(dimensions: 2))),
        ];

        self::assertSame(IngestionOutcome::IncompatibleSpace, $this->ingestion()->ingest(Samples::corpus(), Samples::document(), $chunks));
        self::assertSame(0, self::$database->value('SELECT count(*) FROM kc_ai_corpus'));
    }

    #[Test]
    #[Group('fail-closed')]
    public function twoChunksNeedTwoIdsAndTwoPlaces(): void
    {
        $vector = Samples::vector([0, 0, 0]);
        $body = new EmbeddedChunk(chunk: Samples::chunk(id: 'body', index: 0), vector: $vector);

        foreach ([Samples::chunk(id: 'body', index: 1), Samples::chunk(id: 'note', index: 0)] as $chunk) {
            self::assertSame(IngestionOutcome::DuplicateChunk, $this->ingestion()->ingest(
                Samples::corpus(),
                Samples::document(),
                [$body, new EmbeddedChunk(chunk: $chunk, vector: $vector)],
            ));
        }
    }

    /** @return list<EmbeddedChunk> */
    private function twoChunks(): array
    {
        return [
            new EmbeddedChunk(chunk: Samples::chunk(id: 'body', index: 0), vector: Samples::vector([0, 0, 0])),
            new EmbeddedChunk(chunk: Samples::chunk(id: 'note', index: 1, content: 'Paid late.'), vector: Samples::vector([0, 0, 1])),
        ];
    }
}
