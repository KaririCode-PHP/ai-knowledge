<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\Integration\Database;

use KaririCode\AI\Knowledge\Core\Caller;
use KaririCode\AI\Knowledge\ValueObject\ChunkLineage;
use KaririCode\AI\Knowledge\ValueObject\Corpus;
use KaririCode\AI\Knowledge\ValueObject\EmbeddedChunk;
use KaririCode\AI\Knowledge\ValueObject\PublishedRevision;
use KaririCode\AI\Knowledge\ValueObject\SourceDocument;
use KaririCode\Serializer\Core\CanonicalJson;

/**
 * One document revision that a caller wants to store, with everything that is computed from it.
 *
 * @internal
 */
final readonly class IncomingRevision
{
    public PublishedRevision $revision;

    /** @var list<ChunkLineage> one for each chunk, in the same order */
    public array $lineages;

    /**
     * Two attempts with the same manifest store the same revision with the same texts from the same source. The vectors are
     * not part of it: a model may compute them again with other last digits.
     */
    public string $manifest;

    /** @param list<EmbeddedChunk> $chunks */
    public function __construct(
        public Caller $caller,
        public Corpus $corpus,
        public SourceDocument $document,
        public array $chunks,
    ) {
        $this->revision = new PublishedRevision(corpusRevision: $corpus->revision, sourceRevision: $document->revision);
        $this->lineages = array_map(static fn(EmbeddedChunk $embedded): ChunkLineage => ChunkLineage::for(
            caller: $caller,
            corpus: $corpus,
            document: $document,
            chunk: $embedded->chunk,
        ), $chunks);

        $hashes = array_map(static fn(ChunkLineage $lineage): string => $lineage->provenanceHash, $this->lineages);
        sort($hashes);
        $this->manifest = hash('sha256', CanonicalJson::of([$corpus->revision, $document->revision, $document->reference, $hashes]));
    }
}
