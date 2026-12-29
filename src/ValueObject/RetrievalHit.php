<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\ValueObject;

/**
 * One result of a search: a chunk and its distance from the question.
 *
 * The distance is Euclidean (L2), 0 or more, and smaller is nearer. It orders the hits of one search. It is not a
 * probability, and a near text may say the opposite of what the question assumes.
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable, so safe to share.
 *
 * Side effects: none.
 *
 * Example: `foreach ($hits as $hit) { echo $hit->reference->documentId, ' ', $hit->distance; }`
 *
 * References: KC-AI-012-R03.
 *
 * @experimental
 */
final readonly class RetrievalHit
{
    public function __construct(
        public ChunkReference $reference,
        public float $distance,
    ) {}
}
