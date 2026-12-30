<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\Core;

use KaririCode\AI\Knowledge\ValueObject\ChunkLineage;

/**
 * The twelve fields of ADR-002 by their names. The provenance hash covers them, and every record repeats them.
 *
 * @internal
 */
final readonly class LineageFields
{
    private function __construct() {}

    /** @return array<string, string|int> */
    public static function of(ChunkLineage $lineage): array
    {
        return [
            'tenant_id' => $lineage->tenantId,
            'source_ref' => $lineage->document->reference,
            'source_revision' => $lineage->document->revision,
            'corpus_id' => $lineage->corpus->id,
            'corpus_revision' => $lineage->corpus->revision,
            'document_id' => $lineage->document->id,
            'chunk_id' => $lineage->chunkId,
            'chunk_index' => $lineage->chunkIndex,
            'content_digest' => $lineage->contentDigest,
            'embedding_model' => $lineage->corpus->space->model,
            'embedding_revision' => $lineage->corpus->space->revision,
            'embedding_dimensions' => $lineage->corpus->space->dimensions,
        ];
    }
}
