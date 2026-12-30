<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\Integration\Database;

use KaririCode\AI\Knowledge\Contract\ScopedRetrieval;
use KaririCode\AI\Knowledge\Core\Caller;
use KaririCode\AI\Knowledge\Core\Name;
use KaririCode\AI\Knowledge\Enum\AccessObstacle;
use KaririCode\AI\Knowledge\Enum\CorpusPermission;
use KaririCode\AI\Knowledge\Enum\KnowledgeOperation;
use KaririCode\AI\Knowledge\Enum\MaterializationRefusal;
use KaririCode\AI\Knowledge\Enum\RetrievalRefusal;
use KaririCode\AI\Knowledge\Exception\CorruptStorageException;
use KaririCode\AI\Knowledge\Exception\KnowledgeStorageException;
use KaririCode\AI\Knowledge\ValueObject\Chunk;
use KaririCode\AI\Knowledge\ValueObject\ChunkLineage;
use KaririCode\AI\Knowledge\ValueObject\ChunkReference;
use KaririCode\AI\Knowledge\ValueObject\Corpus;
use KaririCode\AI\Knowledge\ValueObject\EmbeddingSpace;
use KaririCode\AI\Knowledge\ValueObject\EmbeddingVector;
use KaririCode\AI\Knowledge\ValueObject\Evidence;
use KaririCode\AI\Knowledge\ValueObject\RetrievalHit;
use KaririCode\AI\Knowledge\ValueObject\SearchBudget;
use KaririCode\AI\Knowledge\ValueObject\SourceDocument;
use KaririCode\Contract\Context\ContextStorage;
use KaririCode\Database\Contract\Connection;

/**
 * Exact search and guarded reading on PostgreSQL with pgvector.
 *
 * A search compares the question with every chunk of the corpus revision that the caller may read, and no index
 * shortens that. Reading a text locks the grant and the document until its transaction ends. A revocation or a
 * withdrawal is therefore either finished before, and seen, or waits until the text was read.
 *
 * Preconditions: resources/database/knowledge.sql was run, the login role of the connection was granted
 * `kc_ai_knowledge_reader`, and no transaction is open on the connection (docs/how-to/postgresql.md).
 *
 * Thread-safety: holds no state of a request. Share it like its connection, and give it a context that belongs to the
 * request.
 *
 * Side effects: one short transaction for each call. `materialize()` holds two shared advisory locks and two shared row locks
 * until its transaction ends.
 *
 * Example:
 *
 * ```php
 * // illustrative: needs PostgreSQL with pgvector and knowledge.sql
 * $retrieval = new PgVectorRetrieval($connection, $context);
 * $hits = $retrieval->search($corpus, $question, SearchBudget::of(hits: 5, rows: 20_000, milliseconds: 500));
 * if ($hits instanceof RetrievalRefusal) {
 *     return [];
 * }
 * $passages = array_map(static fn(RetrievalHit $hit) => $retrieval->materialize($hit->reference, $invocationId), $hits);
 *
 * return array_filter($passages, static fn($passage) => $passage instanceof Evidence);
 * ```
 *
 * References: KC-AI-012-R01, R02, R03, R04; ADR-001; ADR-003; ADR-004.
 *
 * @experimental
 */
final readonly class PgVectorRetrieval implements ScopedRetrieval
{
    /** The SQLSTATE of a statement that ran out of time, or that an administrator stopped. */
    private const string QUERY_CANCELED = '57014';

    private const string ACCESS = <<<'SQL'
        SELECT s.embedding_model, s.embedding_revision, s.embedding_dimensions
        FROM kc_ai_corpus_grant g
        LEFT JOIN kc_ai_corpus s
          ON s.tenant_id = g.tenant_id AND s.corpus_id = g.corpus_id AND s.corpus_revision = ?
        WHERE g.tenant_id = ? AND g.corpus_id = ? AND g.actor_id = ? AND g.permission = 'read'
        SQL;

    /**
     * Counts first: when there are more chunks than the budget allows, no distance is computed. The question is read back
     * as the bits that the database compares with.
     */
    private const string SEARCH = <<<'SQL'
        WITH question AS MATERIALIZED (SELECT CAST(? AS vector) AS embedding),
        candidates AS MATERIALIZED (
            SELECT c.document_id, c.chunk_id, c.provenance_hash, c.embedding
            FROM kc_ai_chunk c
            JOIN kc_ai_document d
              ON d.tenant_id = c.tenant_id AND d.corpus_id = c.corpus_id AND d.document_id = c.document_id
             AND d.corpus_revision = c.corpus_revision AND d.source_revision = c.source_revision
            WHERE c.tenant_id = ? AND c.corpus_id = ? AND c.corpus_revision = ? AND d.withdrawn_at IS NULL
            LIMIT ?
        ),
        size AS MATERIALIZED (SELECT count(*) AS scanned FROM candidates),
        distances AS MATERIALIZED (
            SELECT c.document_id, c.chunk_id, c.provenance_hash,
                   c.embedding <-> (SELECT embedding FROM question) AS distance
            FROM candidates c
            WHERE (SELECT scanned FROM size) <= ?
        ),
        hits AS (SELECT * FROM distances ORDER BY distance, document_id, chunk_id LIMIT ?)
        SELECT s.scanned,
               (SELECT count(*) FROM distances WHERE NOT distance < 'Infinity') AS unusable,
               encode(sha256(vector_send((SELECT embedding FROM question))), 'hex') AS question_digest,
               h.document_id, h.chunk_id, h.provenance_hash, h.distance
        FROM size s LEFT JOIN hits h ON true
        ORDER BY h.distance, h.document_id, h.chunk_id
        SQL;

    private const string LOCK = <<<'SQL'
        SELECT d.source_ref, d.source_revision, s.embedding_model, s.embedding_revision, s.embedding_dimensions
        FROM kc_ai_corpus_grant g
        JOIN kc_ai_document d ON d.tenant_id = g.tenant_id AND d.corpus_id = g.corpus_id
        JOIN kc_ai_corpus s
          ON s.tenant_id = d.tenant_id AND s.corpus_id = d.corpus_id AND s.corpus_revision = d.corpus_revision
        WHERE g.tenant_id = ? AND g.corpus_id = ? AND g.actor_id = ? AND g.permission = 'read'
          AND d.document_id = ? AND d.corpus_revision = ? AND d.withdrawn_at IS NULL
        FOR SHARE OF g, d
        SQL;

    private const string TEXT = <<<'SQL'
        SELECT chunk_index, content, content_digest, provenance_hash
        FROM kc_ai_chunk
        WHERE tenant_id = ? AND corpus_id = ? AND document_id = ? AND chunk_id = ?
          AND corpus_revision = ? AND source_revision = ?
        SQL;

    private ScopedTransaction $transaction;

    private Observer $observer;

    /** @var \Closure(): \DateTimeImmutable */
    private \Closure $clock;

    /**
     * @param (\Closure(): \DateTimeImmutable)|null $clock    the time of an evidence record; the clock of the machine by default
     * @param (\Closure(object): void)|null         $listener gets a KnowledgeCallFinished after each call, for example your dispatcher
     */
    public function __construct(
        private Connection $connection,
        ContextStorage $context,
        ?\Closure $clock = null,
        ?\Closure $listener = null,
    ) {
        $this->transaction = new ScopedTransaction($connection);
        $this->observer = new Observer($context, $listener);
        $this->clock = $clock ?? static fn(): \DateTimeImmutable => new \DateTimeImmutable();
    }

    #[\Override]
    public function search(Corpus $corpus, EmbeddingVector $question, SearchBudget $budget): array|RetrievalRefusal
    {
        $result = $this->observer->run(
            operation: KnowledgeOperation::Search,
            names: [$corpus->id],
            work: fn(?Caller $caller): array|RetrievalRefusal|AccessObstacle => match (true) {
                null === $caller => AccessObstacle::NotSignedIn,
                !$question->space->equals($corpus->space) => RetrievalRefusal::IncompatibleSpace,
                default => $this->withinTime(caller: $caller, corpus: $corpus, question: $question, budget: $budget),
            },
        );

        return $result instanceof AccessObstacle ? RetrievalRefusal::Denied : $result;
    }

    #[\Override]
    public function materialize(ChunkReference $reference, string $invocationId): Evidence|MaterializationRefusal
    {
        $result = $this->observer->run(
            operation: KnowledgeOperation::Materialize,
            names: [$reference->corpusId, $reference->documentId, $invocationId],
            work: fn(?Caller $caller): Evidence|MaterializationRefusal|AccessObstacle => match (true) {
                !Name::isValid($invocationId) => MaterializationRefusal::InvalidInvocation,
                null === $caller => AccessObstacle::NotSignedIn,
                !self::couldExist($reference) => AccessObstacle::NotThere,
                default => $this->transaction->run(
                    role: KnowledgeRole::Reader,
                    caller: $caller,
                    work: fn(): Evidence|MaterializationRefusal|AccessObstacle => $this->read(caller: $caller, reference: $reference, invocationId: $invocationId),
                ),
            },
        );

        return $result instanceof AccessObstacle ? MaterializationRefusal::Unavailable : $result;
    }

    /** @return list<RetrievalHit>|RetrievalRefusal|AccessObstacle */
    private function withinTime(Caller $caller, Corpus $corpus, EmbeddingVector $question, SearchBudget $budget): array|RetrievalRefusal|AccessObstacle
    {
        try {
            return $this->transaction->run(
                role: KnowledgeRole::Reader,
                caller: $caller,
                work: fn(): array|RetrievalRefusal|AccessObstacle => $this->refusal($caller, $corpus)
                    ?? $this->nearest(caller: $caller, corpus: $corpus, question: $question, budget: $budget),
                milliseconds: $budget->milliseconds,
            );
        } catch (KnowledgeStorageException $failure) {
            return self::QUERY_CANCELED === $failure->sqlState ? RetrievalRefusal::TimeLimitReached : throw $failure;
        }
    }

    /** A reference can come from anywhere. PostgreSQL would answer some texts with an error instead of no row. */
    private static function couldExist(ChunkReference $reference): bool
    {
        return Name::areValid(
            $reference->corpusId,
            $reference->corpusRevision,
            $reference->documentId,
            $reference->chunkId,
            $reference->provenanceHash,
        );
    }

    /** Asks for the grant and the space before anything is compared. */
    private function refusal(Caller $caller, Corpus $corpus): RetrievalRefusal|AccessObstacle|null
    {
        $row = $this->one(self::ACCESS, [$corpus->revision, $caller->tenantId, $corpus->id, $caller->actorId]);

        return match (true) {
            null === $row => AccessObstacle::NotPermitted,
            $row->isNull('embedding_model') => RetrievalRefusal::UnknownCorpus,
            true !== self::space($row)?->equals($corpus->space) => RetrievalRefusal::IncompatibleSpace,
            default => null,
        };
    }

    /** @return list<RetrievalHit>|RetrievalRefusal */
    private function nearest(Caller $caller, Corpus $corpus, EmbeddingVector $question, SearchBudget $budget): array|RetrievalRefusal
    {
        $rows = $this->connection->executeQuery(self::SEARCH, [
            StoredVector::text($question),
            $caller->tenantId, $corpus->id, $corpus->revision,
            $budget->rows + 1, $budget->rows, $budget->hits,
        ])->fetchAllAssociative();

        // Every row repeats the three columns about the whole search, and there is always one.
        $search = new Row($rows[0] ?? []);
        if ($search->text('question_digest') !== StoredVector::digest($question)) {
            throw CorruptStorageException::changedVector();
        }
        if ($search->integer('scanned') > $budget->rows) {
            return RetrievalRefusal::RowLimitReached;
        }
        if (0 !== $search->integer('unusable')) {
            throw CorruptStorageException::unusableDistance();
        }

        $hits = [];
        foreach ($search->isNull('chunk_id') ? [] : $rows as $columns) {
            $hits[] = self::hit($corpus, new Row($columns));
        }

        return $hits;
    }

    /** The grant and the document are locked first. Nothing that a later statement reads can change after that. */
    private function read(Caller $caller, ChunkReference $reference, string $invocationId): Evidence|MaterializationRefusal|AccessObstacle
    {
        $this->transaction->queueReader(['grant', $caller->tenantId, $reference->corpusId, $caller->actorId, CorpusPermission::Read->value]);
        if (null === $this->one(self::ACCESS, [$reference->corpusRevision, $caller->tenantId, $reference->corpusId, $caller->actorId])) {
            // Nobody waits for a document without the right to read it: the time would tell that it is there.
            return AccessObstacle::NotPermitted;
        }
        $this->transaction->queueReader(['document', $caller->tenantId, $reference->corpusId, $reference->documentId]);
        $source = $this->one(self::LOCK, [
            $caller->tenantId, $reference->corpusId, $caller->actorId, $reference->documentId, $reference->corpusRevision,
        ]);
        $text = null === $source ? null : $this->one(self::TEXT, [
            $caller->tenantId, $reference->corpusId, $reference->documentId, $reference->chunkId,
            $reference->corpusRevision, $source->text('source_revision'),
        ]);
        if (null === $source || null === $text) {
            return AccessObstacle::NotThere;
        }

        $lineage = self::lineage(caller: $caller, reference: $reference, source: $source, text: $text);
        if (null === $lineage || !self::isAsStored($lineage, $text)) {
            return MaterializationRefusal::IntegrityMismatch;
        }
        if ($lineage->provenanceHash !== $reference->provenanceHash) {
            return AccessObstacle::NotThere;
        }

        return Evidence::of(lineage: $lineage, content: $text->text('content'), invocationId: $invocationId, capturedAt: ($this->clock)())
            ?? MaterializationRefusal::IntegrityMismatch;
    }

    /** The lineage of the stored values, computed again; null when one of them is not a value that could be stored. */
    private static function lineage(Caller $caller, ChunkReference $reference, Row $source, Row $text): ?ChunkLineage
    {
        $space = self::space($source);
        $corpus = null === $space ? null : Corpus::of(id: $reference->corpusId, revision: $reference->corpusRevision, space: $space);
        $document = SourceDocument::of(
            id: $reference->documentId,
            reference: $source->text('source_ref'),
            revision: $source->text('source_revision'),
        );
        $chunk = Chunk::of(id: $reference->chunkId, index: $text->integer('chunk_index'), content: $text->text('content'));

        return null === $corpus || null === $document || null === $chunk
            ? null
            : ChunkLineage::for(caller: $caller, corpus: $corpus, document: $document, chunk: $chunk);
    }

    private static function isAsStored(ChunkLineage $lineage, Row $text): bool
    {
        return $lineage->contentDigest === $text->text('content_digest') && $lineage->provenanceHash === $text->text('provenance_hash');
    }

    private static function space(Row $row): ?EmbeddingSpace
    {
        return EmbeddingSpace::l2(
            model: $row->text('embedding_model'),
            revision: $row->text('embedding_revision'),
            dimensions: $row->integer('embedding_dimensions'),
        );
    }

    private static function hit(Corpus $corpus, Row $row): RetrievalHit
    {
        return new RetrievalHit(
            reference: new ChunkReference(
                corpusId: $corpus->id,
                corpusRevision: $corpus->revision,
                documentId: $row->text('document_id'),
                chunkId: $row->text('chunk_id'),
                provenanceHash: $row->text('provenance_hash'),
            ),
            distance: $row->distance('distance'),
        );
    }

    /** @param list<string|int> $parameters */
    private function one(string $sql, array $parameters): ?Row
    {
        $columns = $this->connection->executeQuery($sql, $parameters)->fetchAssociative();

        return false === $columns ? null : new Row($columns);
    }
}
