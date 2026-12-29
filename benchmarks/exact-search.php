<?php

declare(strict_types=1);

// Measures the exact search on a PostgreSQL server that you can throw away. The results of one machine are in
// docs/quality/EXACT-SEARCH.md.
//
//   KNOWLEDGE_PG_HOST=127.0.0.1 KNOWLEDGE_PG_PASSWORD=owner php benchmarks/exact-search.php [number of chunks ...]
//
// It fills one corpus for each number, with 1,024 dimensions and about 600 bytes of text in a chunk, and asks 30 different
// questions. The first three are left out, because they read the table into memory. All vectors are random.

use KaririCode\AI\Knowledge\Enum\CorpusPermission;
use KaririCode\AI\Knowledge\Enum\IngestionOutcome;
use KaririCode\AI\Knowledge\Enum\RetrievalRefusal;
use KaririCode\AI\Knowledge\Integration\Database\CorpusGrants;
use KaririCode\AI\Knowledge\Integration\Database\PgVectorIngestion;
use KaririCode\AI\Knowledge\Integration\Database\PgVectorRetrieval;
use KaririCode\AI\Knowledge\Tests\Support\KnowledgeDatabase;
use KaririCode\AI\Knowledge\Tests\Support\RequestContext;
use KaririCode\AI\Knowledge\Tests\Support\Samples;
use KaririCode\AI\Knowledge\ValueObject\EmbeddedChunk;
use KaririCode\AI\Knowledge\ValueObject\Evidence;

require __DIR__ . '/../vendor/autoload.php';

const DIMENSIONS = 1_024;
const QUESTIONS = 30;
const LEFT_OUT = 3;

$sizes = array_map(intval(...), array_slice($argv, 1)) ?: [1_000, 10_000, 100_000];
$space = Samples::space(dimensions: DIMENSIONS);
$random = static fn(): array => array_map(static fn(): float => random_int(-1_000_000, 1_000_000) / 1_000_000, range(1, DIMENSIONS));

/** @return string the median and the slowest time of a call, in milliseconds */
$time = static function (callable $call): string {
    $times = [];
    for ($n = 0; $n < QUESTIONS; ++$n) {
        $start = hrtime(true);
        $call($n);
        $times[] = (hrtime(true) - $start) / 1e6;
    }
    $times = array_slice($times, LEFT_OUT);
    sort($times);

    return sprintf('%.1f (%.1f)', $times[intdiv(count($times), 2)], $times[count($times) - 1]);
};

$database = KnowledgeDatabase::create();
register_shutdown_function($database->drop(...));
$connection = $database->connect();
$context = RequestContext::of('ana', 'acme');
$retrieval = new PgVectorRetrieval($connection, $context);
$grants = new CorpusGrants($connection, $context);
$questions = array_map(static fn(): mixed => Samples::vector($random(), $space), range(1, QUESTIONS));

// The sum of two of 1,000 random vectors: up to a million different ones, without sending any of them.
$database->owner->exec(sprintf(<<<'SQL'
    CREATE UNLOGGED TABLE base AS
    SELECT n AS id, (SELECT array_agg(random() - 0.5) FROM generate_series(1, %d) WHERE n IS NOT NULL)::vector AS half
    FROM generate_series(0, 999) n
    SQL, DIMENSIONS));

printf("PHP %s, PostgreSQL %s, pgvector %s\n\n", PHP_VERSION, $database->value('SHOW server_version'), $database->value("SELECT extversion FROM pg_extension WHERE extname = 'vector'"));
echo "Milliseconds: median (slowest) of ", QUESTIONS - LEFT_OUT, " calls\n\n";
echo "| Chunks | Table | Search, 10 hits | Refused by the limit of chunks | Read one text |\n| ---: | ---: | ---: | ---: | ---: |\n";

foreach ($sizes as $size) {
    $name = "corpus-{$size}";
    $corpus = Samples::corpus(id: $name, space: $space);
    foreach (CorpusPermission::cases() as $permission) {
        $grants->allow($name, 'ana', $permission);
    }
    // One real document fixes the space of the corpus, and its text can be read. The others only have vectors to compare.
    $stored = (new PgVectorIngestion($connection, $context))->ingest(
        corpus: $corpus,
        document: Samples::document(),
        chunks: [new EmbeddedChunk(chunk: Samples::chunk(content: str_repeat('Invoice 42 is paid. ', 30)), vector: $questions[0])],
        replaces: null,
    );
    assert(IngestionOutcome::Stored === $stored);
    $before = $database->value("SELECT pg_total_relation_size('kc_ai_chunk')");
    $fill = $database->owner->prepare(<<<'SQL'
        INSERT INTO kc_ai_document (tenant_id, corpus_id, document_id, source_ref, corpus_revision, source_revision, content_manifest)
        SELECT 'acme', :corpus, 'd' || n, 'synthetic:' || n, '1', 'r1', repeat('0', 64) FROM generate_series(0, CAST(:size AS int) / 10) n
        SQL);
    $fill->execute(['corpus' => $name, 'size' => $size]);
    $fill = $database->owner->prepare(<<<'SQL'
        INSERT INTO kc_ai_chunk (tenant_id, corpus_id, document_id, chunk_id, corpus_revision, source_revision, chunk_index,
                                 content, content_digest, provenance_hash, vector_digest, embedding)
        SELECT 'acme', :corpus, 'd' || n / 10, 'c' || n % 10, '1', 'r1', n % 10,
               repeat('A passage of text. ', 32), repeat('0', 64), 'sha256:' || repeat('0', 64), repeat('0', 64), a.half + b.half
        FROM generate_series(1, CAST(:size AS int) - 1) n JOIN base a ON a.id = n % 1000 JOIN base b ON b.id = n / 1000
        SQL);
    $fill->execute(['corpus' => $name, 'size' => $size]);
    $database->owner->exec('VACUUM ANALYZE kc_ai_document, kc_ai_chunk');

    $all = Samples::budget(rows: $size, milliseconds: 60_000);
    $half = Samples::budget(rows: intdiv($size, 2), milliseconds: 60_000);
    $first = $retrieval->search($corpus, $questions[0], $all);
    assert(is_array($first) && 0.0 === $first[0]->distance);

    printf(
        "| %s | %d MB | %s | %s | %s |\n",
        number_format($size),
        intdiv((int) $database->value("SELECT pg_total_relation_size('kc_ai_chunk')") - (int) $before, 1_048_576),
        $time(static fn(int $n): bool => is_array($retrieval->search($corpus, $questions[$n], $all)) ?: throw new LogicException()),
        $time(static fn(int $n): bool => RetrievalRefusal::RowLimitReached === $retrieval->search($corpus, $questions[$n], $half) ?: throw new LogicException()),
        $time(static fn(int $n): bool => $retrieval->materialize($first[0]->reference, "question-{$n}") instanceof Evidence ?: throw new LogicException()),
    );
}
