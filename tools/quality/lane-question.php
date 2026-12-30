<?php

declare(strict_types=1);

/*
 * The work whose instructions `composer perf-cachegrind` counts (Specification §13.4 and §13.5): a part of what this library
 * does in PHP for a question. One pass answers two questions. For each it reads the vector of 1,024 numbers that a model server
 * sent, and for ten passages it makes the origin, the evidence and the citation, writes both records and reads the citation
 * back. Not counted are the text and the digest of the vector for the database, about half as much again, and the calls to the
 * database. The search itself runs in PostgreSQL, and docs/quality/EXACT-SEARCH.md has its times.
 */

use KaririCode\AI\Knowledge\Core\CitationJson;
use KaririCode\AI\Knowledge\Core\EvidenceJson;
use KaririCode\AI\Knowledge\ValueObject\Chunk;
use KaririCode\AI\Knowledge\ValueObject\ChunkLineage;
use KaririCode\AI\Knowledge\ValueObject\Citation;
use KaririCode\AI\Knowledge\ValueObject\Corpus;
use KaririCode\AI\Knowledge\ValueObject\EmbeddingSpace;
use KaririCode\AI\Knowledge\ValueObject\EmbeddingVector;
use KaririCode\AI\Knowledge\ValueObject\Evidence;
use KaririCode\AI\Knowledge\ValueObject\SourceDocument;
use Random\Engine\Mt19937;
use Random\Randomizer;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

gc_disable();
const QUESTIONS = 2;
const PASSAGES = 10;
const DIMENSIONS = 1_024;

$passes = (int) ($argv[1] ?? 1);
$random = new Randomizer(new Mt19937(1_024));
$numbers = [];
for ($i = 0; $i < DIMENSIONS; ++$i) {
    $numbers[] = sprintf('%.8F', $random->getInt(-99_999_999, 99_999_999) / 100_000_000);
}
$question = '[' . implode(',', $numbers) . ']';
$space = EmbeddingSpace::l2(model: 'bge-m3', revision: '2024-07', dimensions: DIMENSIONS) ?? throw new LogicException();
$corpus = Corpus::of(id: 'invoices', revision: '1', space: $space) ?? throw new LogicException();
$document = SourceDocument::of(id: 'invoice-42', reference: 'erp://invoices/42', revision: '2026-12-01') ?? throw new LogicException();
$text = str_repeat('Invoice 42 is paid. It was sent to the customer in December. ', 16);
$capturedAt = new DateTimeImmutable('2026-12-30T12:00:00Z');

$right = 0;
for ($i = 0; $i < $passes * QUESTIONS; ++$i) {
    $vector = EmbeddingVector::fromJson($question, $space);
    $right += $vector instanceof EmbeddingVector && DIMENSIONS === count($vector->coordinates) ? 1 : 0;
    for ($index = 0; $index < PASSAGES; ++$index) {
        $chunk = Chunk::of(id: "part-{$index}", index: $index, content: $text) ?? throw new LogicException();
        $lineage = ChunkLineage::of(tenantId: 'acme', corpus: $corpus, document: $document, chunk: $chunk) ?? throw new LogicException();
        $evidence = Evidence::of(lineage: $lineage, content: $text, invocationId: 'question-1', capturedAt: $capturedAt) ?? throw new LogicException();
        $citation = Citation::of($evidence);
        $written = CitationJson::write($citation);
        $right += '' !== EvidenceJson::write($evidence) && CitationJson::read($written, $evidence) == $citation ? 1 : 0;
    }
}

if ($right !== $passes * QUESTIONS * (1 + PASSAGES)) {
    fwrite(STDERR, "A result is not the expected one.\n");
    exit(1);
}
