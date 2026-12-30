<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\Integration\Database;

use KaririCode\AI\Knowledge\Core\Caller;
use KaririCode\AI\Knowledge\Core\Name;
use KaririCode\AI\Knowledge\Enum\AccessObstacle;
use KaririCode\AI\Knowledge\Enum\CorpusPermission;
use KaririCode\AI\Knowledge\Enum\KnowledgeOperation;
use KaririCode\AI\Knowledge\Enum\IngestionOutcome;
use KaririCode\AI\Knowledge\Exception\CorruptStorageException;
use KaririCode\AI\Knowledge\Exception\KnowledgeStorageException;
use KaririCode\AI\Knowledge\Exception\UnusableConnectionException;
use KaririCode\AI\Knowledge\ValueObject\Corpus;
use KaririCode\AI\Knowledge\ValueObject\EmbeddedChunk;
use KaririCode\AI\Knowledge\ValueObject\EmbeddingSpace;
use KaririCode\AI\Knowledge\ValueObject\PublishedRevision;
use KaririCode\AI\Knowledge\ValueObject\SourceDocument;
use KaririCode\Contract\Context\ContextStorage;
use KaririCode\Database\Contract\Connection;

/**
 * Stores and withdraws documents in a corpus on PostgreSQL with pgvector.
 *
 * A corpus shows one revision of a document. Storing another one names the revision that it replaces, and swaps them in
 * one transaction: a search sees the old chunks or the new ones, never both and never a part. If somebody else stored a
 * revision in the meantime, nothing changes and the outcome is a conflict. A withdrawal deletes the texts and holds for
 * ever.
 *
 * Preconditions: resources/database/knowledge.sql was run, the login role of the connection was granted
 * `kc_ai_knowledge_writer`, and no transaction is open on the connection (docs/how-to/postgresql.md). Cut the text and
 * compute the vectors before the call: it holds a transaction open.
 *
 * Thread-safety: holds no state of a request. Share it like its connection, and give it a context that belongs to the
 * request or the job.
 *
 * Side effects: one transaction for each call, with a lock on the document.
 *
 * Example:
 *
 * ```php
 * // illustrative: needs PostgreSQL with pgvector and knowledge.sql
 * $ingestion = new PgVectorIngestion($connection, $context);
 * $published = $ingestion->published('invoices', 'invoice-42');
 * $document = $readSource('invoice-42');   // after published(), or a slow job brings back an old text
 * if ($published?->sourceRevision === $document->revision && $published->corpusRevision === $corpus->revision) {
 *     return;   // nothing new, so no vector has to be computed
 * }
 * $outcome = $ingestion->ingest($corpus, $document, $embed($document), replaces: $published);
 * ```
 *
 * References: KC-AI-012-R01, R02, R03, R04; ADR-003; ADR-004.
 *
 * @experimental
 */
final readonly class PgVectorIngestion
{
    private const string LOCK_GRANT = <<<'SQL'
        SELECT 1 AS granted FROM kc_ai_corpus_grant
        WHERE tenant_id = ? AND corpus_id = ? AND actor_id = ? AND permission = 'write'
        FOR SHARE
        SQL;

    private const string SPACE = <<<'SQL'
        SELECT embedding_model, embedding_revision, embedding_dimensions FROM kc_ai_corpus
        WHERE tenant_id = ? AND corpus_id = ? AND corpus_revision = ?
        SQL;

    private const string NEW_CORPUS = <<<'SQL'
        INSERT INTO kc_ai_corpus
            (tenant_id, corpus_id, corpus_revision, embedding_model, embedding_revision, embedding_dimensions)
        VALUES (?, ?, ?, ?, ?, ?)
        ON CONFLICT DO NOTHING
        SQL;

    private const string DOCUMENT = <<<'SQL'
        SELECT corpus_revision, source_revision, content_manifest, withdrawn_at IS NOT NULL AS withdrawn
        FROM kc_ai_document
        WHERE tenant_id = ? AND corpus_id = ? AND document_id = ?
        SQL;

    private const string LOCK_DOCUMENT = self::DOCUMENT . ' FOR UPDATE';

    private const string BEFORE_WRITE = 'SAVEPOINT kc_ai_before_write';
    private const string UNDO_WRITE = 'ROLLBACK TO SAVEPOINT kc_ai_before_write';

    private const string NEW_DOCUMENT = <<<'SQL'
        INSERT INTO kc_ai_document
            (tenant_id, corpus_id, document_id, source_ref, corpus_revision, source_revision, content_manifest)
        VALUES (?, ?, ?, ?, ?, ?, ?)
        ON CONFLICT DO NOTHING
        SQL;

    private const string REPLACE_DOCUMENT = <<<'SQL'
        UPDATE kc_ai_document
        SET source_ref = ?, corpus_revision = ?, source_revision = ?, content_manifest = ?
        WHERE tenant_id = ? AND corpus_id = ? AND document_id = ?
        SQL;

    private const string WITHDRAW_DOCUMENT = <<<'SQL'
        UPDATE kc_ai_document
        SET source_ref = NULL, corpus_revision = NULL, source_revision = NULL, content_manifest = NULL, withdrawn_at = now()
        WHERE tenant_id = ? AND corpus_id = ? AND document_id = ? AND withdrawn_at IS NULL
        SQL;

    /** For a document that was never stored: a job that is on its way cannot store it afterwards. */
    private const string NEW_WITHDRAWN_DOCUMENT = <<<'SQL'
        INSERT INTO kc_ai_document (tenant_id, corpus_id, document_id, withdrawn_at) VALUES (?, ?, ?, now())
        ON CONFLICT DO NOTHING
        SQL;

    private const string DELETE_CHUNKS = 'DELETE FROM kc_ai_chunk WHERE tenant_id = ? AND corpus_id = ? AND document_id = ?';

    private const string NEW_CHUNK = <<<'SQL'
        INSERT INTO kc_ai_chunk
            (tenant_id, corpus_id, document_id, chunk_id, corpus_revision, source_revision, chunk_index,
             content, content_digest, provenance_hash, vector_digest, embedding)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, CAST(? AS vector))
        RETURNING encode(sha256(vector_send(embedding)), 'hex') AS stored_digest
        SQL;

    private ScopedTransaction $transaction;

    private Observer $observer;

    /** @param (\Closure(object): void)|null $listener gets a KnowledgeCallFinished after each call, for example your dispatcher */
    public function __construct(
        private Connection $connection,
        ContextStorage $context,
        ?\Closure $listener = null,
    ) {
        $this->transaction = new ScopedTransaction($connection);
        $this->observer = new Observer($context, $listener);
    }

    /**
     * Makes this revision the visible one, with exactly these chunks.
     *
     * @param list<EmbeddedChunk>    $chunks   may be empty: a revision without text is found by no search
     * @param PublishedRevision|null $replaces the revision that is visible now, as `published()` returned it; null when none is
     *
     * @throws KnowledgeStorageException   when the database did not answer; repeat the call when it has no SQLSTATE
     * @throws CorruptStorageException     when it did not keep the bits of a vector; nothing was stored
     * @throws UnusableConnectionException when its set-up does not enforce the access rules
     */
    public function ingest(Corpus $corpus, SourceDocument $document, array $chunks, ?PublishedRevision $replaces = null): IngestionOutcome
    {
        $result = $this->observer->run(
            operation: KnowledgeOperation::Ingest,
            names: [$corpus->id, $document->id],
            work: fn(?Caller $caller): IngestionOutcome|AccessObstacle => null === $caller
                ? AccessObstacle::NotSignedIn
                : self::flaw($corpus, $chunks) ?? $this->storeAs(
                    new IncomingRevision(caller: $caller, corpus: $corpus, document: $document, chunks: $chunks),
                    $replaces,
                ),
        );

        return $result instanceof AccessObstacle ? IngestionOutcome::Denied : $result;
    }

    /**
     * Deletes the texts of a document and keeps its id, so that nothing can be stored under it in this corpus again.
     *
     * `Withdrawn` means that no search finds it from now on. An id that cannot exist is `Denied`.
     *
     * @throws KnowledgeStorageException   when the database did not answer; the text may still be there, so repeat the call
     * @throws UnusableConnectionException when its set-up does not enforce the access rules
     */
    public function withdraw(string $corpusId, string $documentId): IngestionOutcome
    {
        $result = $this->observer->run(
            operation: KnowledgeOperation::Withdraw,
            names: [$corpusId, $documentId],
            work: fn(?Caller $caller): IngestionOutcome|AccessObstacle => match (true) {
                null === $caller => AccessObstacle::NotSignedIn,
                !Name::areValid($corpusId, $documentId) => AccessObstacle::NotThere,
                default => $this->transaction->run(
                    role: KnowledgeRole::Writer,
                    caller: $caller,
                    work: fn(): IngestionOutcome|AccessObstacle => $this->mayWrite($caller, $corpusId)
                        ? $this->markWithdrawn([$caller->tenantId, $corpusId, $documentId])
                        : AccessObstacle::NotPermitted,
                ),
            },
        );

        return $result instanceof AccessObstacle ? IngestionOutcome::Denied : $result;
    }

    /**
     * The revision that searches see now; null when there is none, when it was withdrawn, or when the caller may not write
     * to the corpus.
     *
     * @throws KnowledgeStorageException   when the database did not answer
     * @throws UnusableConnectionException when its set-up does not enforce the access rules
     */
    public function published(string $corpusId, string $documentId): ?PublishedRevision
    {
        $result = $this->observer->run(
            operation: KnowledgeOperation::Published,
            names: [$corpusId, $documentId],
            work: fn(?Caller $caller): PublishedRevision|AccessObstacle|null => match (true) {
                null === $caller => AccessObstacle::NotSignedIn,
                !Name::areValid($corpusId, $documentId) => AccessObstacle::NotThere,
                default => $this->transaction->run(
                    role: KnowledgeRole::Writer,
                    caller: $caller,
                    work: fn(): PublishedRevision|AccessObstacle|null => $this->mayWrite($caller, $corpusId)
                        ? self::revision($this->one(self::DOCUMENT, [$caller->tenantId, $corpusId, $documentId]))
                        : AccessObstacle::NotPermitted,
                ),
            },
        );

        return $result instanceof AccessObstacle ? null : $result;
    }

    private function storeAs(IncomingRevision $incoming, ?PublishedRevision $replaces): IngestionOutcome|AccessObstacle
    {
        return $this->transaction->run(
            role: KnowledgeRole::Writer,
            caller: $incoming->caller,
            work: fn(): IngestionOutcome|AccessObstacle => $this->mayWrite($incoming->caller, $incoming->corpus->id)
                ? $this->publish($incoming, $replaces)
                : AccessObstacle::NotPermitted,
        );
    }

    /** @param list<EmbeddedChunk> $chunks */
    private static function flaw(Corpus $corpus, array $chunks): ?IngestionOutcome
    {
        if (array_any($chunks, static fn(EmbeddedChunk $embedded): bool => !$embedded->vector->space->equals($corpus->space))) {
            return IngestionOutcome::IncompatibleSpace;
        }

        $ids = array_map(static fn(EmbeddedChunk $embedded): string => $embedded->chunk->id, $chunks);
        $indexes = array_map(static fn(EmbeddedChunk $embedded): int => $embedded->chunk->index, $chunks);

        return \count(array_flip($ids)) === \count($chunks) && \count(array_flip($indexes)) === \count($chunks)
            ? null
            : IngestionOutcome::DuplicateChunk;
    }

    private function mayWrite(Caller $caller, string $corpusId): bool
    {
        $this->transaction->queueReader(['grant', $caller->tenantId, $corpusId, $caller->actorId, CorpusPermission::Write->value]);

        return null !== $this->one(self::LOCK_GRANT, [$caller->tenantId, $corpusId, $caller->actorId]);
    }

    /** Writes only if what is visible now is what the caller wants to replace. A refusal leaves everything as it was. */
    private function publish(IncomingRevision $incoming, ?PublishedRevision $replaces): IngestionOutcome
    {
        if (!$this->isInSpace($incoming)) {
            return IngestionOutcome::IncompatibleSpace;
        }

        $this->transaction->queueChange(['document', ...self::key($incoming)]);
        $visible = self::revision($this->one(self::LOCK_DOCUMENT, self::key($incoming)));
        if (null === $visible) {
            // Not there, withdrawn, or stored by somebody else since the statement above.
            return null === $replaces && null === $this->one(self::DOCUMENT, self::key($incoming))
                ? $this->storeNew($incoming)
                : $this->standing($incoming);
        }

        return true === $replaces?->equals($visible) && !$visible->equals($incoming->revision)
            ? $this->storeInstead($incoming)
            : $this->standing($incoming);
    }

    private function storeNew(IncomingRevision $incoming): IngestionOutcome
    {
        $this->connection->executeStatement(self::BEFORE_WRITE);
        if (!$this->fixSpace($incoming)) {
            return IngestionOutcome::IncompatibleSpace;
        }
        if (0 === $this->connection->executeStatement(self::NEW_DOCUMENT, [...self::key($incoming), ...self::source($incoming)])) {
            // Somebody else was faster. A corpus revision that was made for this document goes again.
            $this->connection->executeStatement(self::UNDO_WRITE);

            return $this->standing($incoming);
        }
        $this->storeChunks($incoming);

        return IngestionOutcome::Stored;
    }

    /** The row of the document is locked. */
    private function storeInstead(IncomingRevision $incoming): IngestionOutcome
    {
        if (!$this->fixSpace($incoming)) {
            return IngestionOutcome::IncompatibleSpace;
        }
        $this->connection->executeStatement(self::DELETE_CHUNKS, self::key($incoming));
        $this->connection->executeStatement(self::REPLACE_DOCUMENT, [...self::source($incoming), ...self::key($incoming)]);
        $this->storeChunks($incoming);

        return IngestionOutcome::Stored;
    }

    /** The first document of a corpus revision fixes its space. False when somebody fixed another one in the meantime. */
    private function fixSpace(IncomingRevision $incoming): bool
    {
        $space = $incoming->corpus->space;
        $this->connection->executeStatement(self::NEW_CORPUS, [
            $incoming->caller->tenantId, $incoming->corpus->id, $incoming->corpus->revision,
            $space->model, $space->revision, $space->dimensions,
        ]);

        return $this->isInSpace($incoming);
    }

    private function storeChunks(IncomingRevision $incoming): void
    {
        foreach ($incoming->chunks as $position => $embedded) {
            $stored = $this->one(self::NEW_CHUNK, [
                ...self::key($incoming), $embedded->chunk->id,
                $incoming->corpus->revision, $incoming->document->revision, $embedded->chunk->index,
                $embedded->chunk->content, $embedded->chunk->contentDigest, $incoming->lineages[$position]->provenanceHash,
                $embedded->vector->sourceDigest, StoredVector::text($embedded->vector),
            ]);
            if ($stored?->text('stored_digest') !== StoredVector::digest($embedded->vector)) {
                throw CorruptStorageException::changedVector();
            }
        }
    }

    /** @param array{string, string, string} $document the tenant, the corpus and the document */
    private function markWithdrawn(array $document): IngestionOutcome
    {
        $this->transaction->queueChange(['document', ...$document]);
        if (0 === $this->connection->executeStatement(self::WITHDRAW_DOCUMENT, $document)
            && 0 === $this->connection->executeStatement(self::NEW_WITHDRAWN_DOCUMENT, $document)) {
            // It is withdrawn already, or somebody stored it between the two statements.
            $this->connection->executeStatement(self::WITHDRAW_DOCUMENT, $document);
        }
        $this->connection->executeStatement(self::DELETE_CHUNKS, $document);

        return IngestionOutcome::Withdrawn;
    }

    /** True also when the corpus revision does not exist yet. */
    private function isInSpace(IncomingRevision $incoming): bool
    {
        $row = $this->one(self::SPACE, [$incoming->caller->tenantId, $incoming->corpus->id, $incoming->corpus->revision]);

        return null === $row || true === EmbeddingSpace::l2(
            model: $row->text('embedding_model'),
            revision: $row->text('embedding_revision'),
            dimensions: $row->integer('embedding_dimensions'),
        )?->equals($incoming->corpus->space);
    }

    /** What the corpus holds instead, or already. */
    private function standing(IncomingRevision $incoming): IngestionOutcome
    {
        $document = $this->one(self::DOCUMENT, self::key($incoming));

        return match (true) {
            null === $document => IngestionOutcome::Conflict,
            $document->flag('withdrawn') => IngestionOutcome::Withdrawn,
            $document->text('content_manifest') === $incoming->manifest => IngestionOutcome::Replayed,
            default => IngestionOutcome::Conflict,
        };
    }

    private static function revision(?Row $document): ?PublishedRevision
    {
        return null === $document || $document->flag('withdrawn') ? null : new PublishedRevision(
            corpusRevision: $document->text('corpus_revision'),
            sourceRevision: $document->text('source_revision'),
        );
    }

    /** @return array{string, string, string} the tenant, the corpus and the document */
    private static function key(IncomingRevision $incoming): array
    {
        return [$incoming->caller->tenantId, $incoming->corpus->id, $incoming->document->id];
    }

    /** @return array{string, string, string, string} the reference, the two revisions and the manifest */
    private static function source(IncomingRevision $incoming): array
    {
        return [$incoming->document->reference, $incoming->corpus->revision, $incoming->document->revision, $incoming->manifest];
    }

    /** @param list<string|int> $parameters */
    private function one(string $sql, array $parameters): ?Row
    {
        $columns = $this->connection->executeQuery($sql, $parameters)->fetchAssociative();

        return false === $columns ? null : new Row($columns);
    }
}
