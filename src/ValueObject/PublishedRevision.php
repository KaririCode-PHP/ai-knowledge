<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\ValueObject;

/**
 * Which revision of a document a corpus shows now, and in which revision of the corpus.
 *
 * An indexing job reads it first. It can skip a document that did not change, and it says which revision it means to
 * replace, so that a job that took too long does not bring back an old text.
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable, so safe to share.
 *
 * Side effects: none.
 *
 * Example: `$published = $ingestion->published('invoices', 'invoice-42');`, before the source is read. After that
 * `$ingestion->ingest($corpus, $document, $chunks, replaces: $published);`
 *
 * References: KC-AI-012-R04; ADR-004.
 *
 * @experimental
 */
final readonly class PublishedRevision
{
    public function __construct(
        public string $corpusRevision,
        public string $sourceRevision,
    ) {}

    public function equals(self $other): bool
    {
        return $this->corpusRevision === $other->corpusRevision && $this->sourceRevision === $other->sourceRevision;
    }
}
