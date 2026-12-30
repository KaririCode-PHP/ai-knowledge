<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\ValueObject;

/**
 * Points at one chunk of one document revision, without its text.
 *
 * A search returns it. It grants nothing: `ScopedRetrieval::materialize()` checks the access of the caller again, and
 * the hash makes sure that the text is still the one that was found.
 *
 * Preconditions: none. A reference that no search returned is refused like one to a document that is gone.
 *
 * Thread-safety: immutable, so safe to share.
 *
 * Side effects: none.
 *
 * Example: `$evidence = $retrieval->materialize($hit->reference, $invocationId);`
 *
 * References: KC-AI-012-R01, R02, R04.
 *
 * @experimental
 */
final readonly class ChunkReference
{
    public function __construct(
        public string $corpusId,
        public string $corpusRevision,
        public string $documentId,
        public string $chunkId,
        public string $provenanceHash,
    ) {}
}
