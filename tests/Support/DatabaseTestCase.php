<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\Tests\Support;

use KaririCode\AI\Knowledge\Enum\CorpusPermission;
use KaririCode\AI\Knowledge\Enum\IngestionOutcome;
use KaririCode\AI\Knowledge\Integration\Database\CorpusGrants;
use KaririCode\AI\Knowledge\Integration\Database\PgVectorIngestion;
use KaririCode\AI\Knowledge\Integration\Database\PgVectorRetrieval;
use KaririCode\AI\Knowledge\ValueObject\Corpus;
use KaririCode\AI\Knowledge\ValueObject\EmbeddedChunk;
use KaririCode\AI\Knowledge\ValueObject\Evidence;
use KaririCode\AI\Knowledge\ValueObject\PublishedRevision;
use KaririCode\AI\Knowledge\ValueObject\RetrievalHit;
use KaririCode\AI\Knowledge\ValueObject\SourceDocument;
use KaririCode\Contract\Context\ContextStorage;
use KaririCode\Database\Contract\Connection;
use PHPUnit\Framework\TestCase;

/** A test on a real PostgreSQL server. In both tenants ana may read the corpus `invoices` and ivo may write it. */
abstract class DatabaseTestCase extends TestCase
{
    protected static KnowledgeDatabase $database;

    protected Connection $connection;

    #[\Override]
    public static function setUpBeforeClass(): void
    {
        self::$database = KnowledgeDatabase::create();
    }

    #[\Override]
    public static function tearDownAfterClass(): void
    {
        self::$database->drop();
    }

    #[\Override]
    protected function setUp(): void
    {
        self::$database->empty();
        $this->connection = self::$database->connect();
        foreach (['acme', 'globex'] as $tenantId) {
            self::assertTrue($this->grants($tenantId)->allow('invoices', 'ana', CorpusPermission::Read));
            self::assertTrue($this->grants($tenantId)->allow('invoices', 'ivo', CorpusPermission::Write));
        }
    }

    /** A test that failed keeps its other session, and the locks of that session would let the next ones fail too. */
    #[\Override]
    protected function tearDown(): void
    {
        self::$database->owner->exec('SELECT pg_terminate_backend(pid) FROM pg_stat_activity WHERE datname = current_database() AND pid <> pg_backend_pid()');
    }

    protected function grants(string $tenantId = 'acme'): CorpusGrants
    {
        return new CorpusGrants($this->connection, RequestContext::of('root', $tenantId));
    }

    /** @param (\Closure(): \DateTimeImmutable)|null $clock */
    protected function retrieval(?ContextStorage $context = null, ?\Closure $clock = null): PgVectorRetrieval
    {
        return new PgVectorRetrieval($this->connection, $context ?? RequestContext::of('ana', 'acme'), $clock);
    }

    protected function ingestion(?ContextStorage $context = null): PgVectorIngestion
    {
        return new PgVectorIngestion($this->connection, $context ?? RequestContext::of('ivo', 'acme'));
    }

    /**
     * Stores the invoice 42 with one chunk at the origin, unless told otherwise.
     *
     * @param list<EmbeddedChunk>|null $chunks
     */
    protected function store(
        ?SourceDocument $document = null,
        ?array $chunks = null,
        ?Corpus $corpus = null,
        string $tenantId = 'acme',
        ?PublishedRevision $replaces = null,
    ): void {
        self::assertSame(IngestionOutcome::Stored, $this->ingestion(RequestContext::of('ivo', $tenantId))->ingest(
            corpus: $corpus ?? Samples::corpus(),
            document: $document ?? Samples::document(),
            chunks: $chunks ?? Samples::text(),
            replaces: $replaces,
        ));
    }

    /** @return list<RetrievalHit> the hits of a search from the origin */
    protected function hits(?ContextStorage $context = null, ?Corpus $corpus = null): array
    {
        $corpus ??= Samples::corpus();
        $hits = $this->retrieval($context)->search(
            $corpus,
            Samples::vector(array_fill(0, $corpus->space->dimensions, 0), $corpus->space),
            Samples::budget(),
        );
        self::assertIsArray($hits);

        return $hits;
    }

    /** @return list<string> the documents and chunks of a search from the origin, nearest first */
    protected function found(?ContextStorage $context = null, ?Corpus $corpus = null): array
    {
        return array_map(
            static fn(RetrievalHit $hit): string => $hit->reference->documentId . '/' . $hit->reference->chunkId,
            $this->hits($context, $corpus),
        );
    }

    /** What a hit gives now: the text, or the name of the refusal. */
    protected function read(RetrievalHit $hit, ?ContextStorage $context = null): string
    {
        $evidence = $this->retrieval($context)->materialize($hit->reference, 'question-1');

        return $evidence instanceof Evidence ? $evidence->content : $evidence->name;
    }
}
