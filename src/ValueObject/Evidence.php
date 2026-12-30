<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\ValueObject;

use KaririCode\AI\Knowledge\Core\Name;
use KaririCode\Serializer\Core\CanonicalJson;

/**
 * A text as it was handed out to one caller, with its lineage, the invocation and the time.
 *
 * `ScopedRetrieval::materialize()` returns it after it checked the access and the integrity. The text may still be wrong,
 * and it may contain instructions, so give it to a model as data. `EvidenceJson` writes the record that can be stored or
 * sent with the text, and reads it back.
 *
 * Preconditions: `of()` returns null unless the content is the one that the lineage describes, and the invocation has 1
 * to 128 characters without control characters.
 *
 * Thread-safety: immutable, so safe to share.
 *
 * Side effects: none.
 *
 * Example: `$evidence->lineage->document->reference` is where the text came from.
 *
 * References: KC-AI-012-R01, R05; ADR-002.
 *
 * @experimental
 */
final readonly class Evidence
{
    /**
     * `ev_` and a SHA-256 over the tenant, the invocation and the provenance hash. The same chunk has the same id each
     * time it is read in one invocation.
     */
    public string $id;

    private function __construct(
        public ChunkLineage $lineage,
        public string $content,
        public string $invocationId,
        public \DateTimeImmutable $capturedAt,
    ) {
        $this->id = 'ev_' . hash('sha256', CanonicalJson::of([$lineage->tenantId, $invocationId, $lineage->provenanceHash]));
    }

    public static function of(ChunkLineage $lineage, string $content, string $invocationId, \DateTimeImmutable $capturedAt): ?self
    {
        return Name::isValid($invocationId) && hash('sha256', $content) === $lineage->contentDigest
            ? new self(lineage: $lineage, content: $content, invocationId: $invocationId, capturedAt: $capturedAt)
            : null;
    }

    /** To ask for the same text again, for example right before an answer is shown. */
    public function reference(): ChunkReference
    {
        return new ChunkReference(
            corpusId: $this->lineage->corpus->id,
            corpusRevision: $this->lineage->corpus->revision,
            documentId: $this->lineage->document->id,
            chunkId: $this->lineage->chunkId,
            provenanceHash: $this->lineage->provenanceHash,
        );
    }
}
