<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\ValueObject;

use KaririCode\AI\Knowledge\Core\Caller;
use KaririCode\AI\Knowledge\Core\LineageFields;
use KaririCode\AI\Knowledge\Core\Name;
use KaririCode\Serializer\Core\CanonicalJson;

/**
 * Where a chunk comes from: the twelve fields of ADR-002, and one hash over them.
 *
 * The hash is computed here from the values themselves, over their canonical JSON (RFC 8785). It shows that a field or
 * the text changed. It does not show that the text is true, that the source is genuine or that anybody may read it.
 *
 * Preconditions: `of()` returns null unless the tenant has 1 to 128 characters without control characters.
 *
 * Thread-safety: immutable, so safe to share.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\AI\Knowledge\ValueObject\Chunk;
 * use KaririCode\AI\Knowledge\ValueObject\ChunkLineage;
 * use KaririCode\AI\Knowledge\ValueObject\Corpus;
 * use KaririCode\AI\Knowledge\ValueObject\EmbeddingSpace;
 * use KaririCode\AI\Knowledge\ValueObject\SourceDocument;
 *
 * $space = EmbeddingSpace::l2(model: 'bge-m3', revision: '2024-07', dimensions: 1024) ?? throw new LogicException();
 * $corpus = Corpus::of(id: 'invoices', revision: '1', space: $space) ?? throw new LogicException();
 * $invoice = SourceDocument::of(id: 'invoice-42', reference: 'erp://invoices/42', revision: '7') ?? throw new LogicException();
 * $hash = static fn(string $text): ?string => ChunkLineage::of(
 *     tenantId: 'acme',
 *     corpus: $corpus,
 *     document: $invoice,
 *     chunk: Chunk::of(id: 'body', index: 0, content: $text) ?? throw new LogicException(),
 * )?->provenanceHash;
 *
 * assert($hash('Invoice 42 was paid.') === $hash('Invoice 42 was paid.'));
 * assert($hash('Invoice 42 was paid.') !== $hash('Invoice 42 was not paid.'));
 * ```
 *
 * References: KC-AI-012-R01; ADR-002; RFC 8785.
 *
 * @experimental
 */
final readonly class ChunkLineage
{
    /** `sha256:` and the SHA-256 of the canonical JSON, in lower-case hexadecimal. */
    public string $provenanceHash;

    private function __construct(
        public string $tenantId,
        public Corpus $corpus,
        public SourceDocument $document,
        public string $chunkId,
        public int $chunkIndex,
        public string $contentDigest,
    ) {
        $this->provenanceHash = 'sha256:' . hash('sha256', CanonicalJson::of(LineageFields::of($this)));
    }

    public static function of(string $tenantId, Corpus $corpus, SourceDocument $document, Chunk $chunk): ?self
    {
        return Name::isValid($tenantId) ? self::in(tenantId: $tenantId, corpus: $corpus, document: $document, chunk: $chunk) : null;
    }

    /** @internal The tenant of a caller was checked when the caller was read. */
    public static function for(Caller $caller, Corpus $corpus, SourceDocument $document, Chunk $chunk): self
    {
        return self::in(tenantId: $caller->tenantId, corpus: $corpus, document: $document, chunk: $chunk);
    }

    private static function in(string $tenantId, Corpus $corpus, SourceDocument $document, Chunk $chunk): self
    {
        return new self(
            tenantId: $tenantId,
            corpus: $corpus,
            document: $document,
            chunkId: $chunk->id,
            chunkIndex: $chunk->index,
            contentDigest: $chunk->contentDigest,
        );
    }
}
