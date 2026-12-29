<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\ValueObject;

/**
 * A chunk with the vector of its text, ready to be stored.
 *
 * Preconditions: the vector was computed from the content of this chunk. The library cannot check that: a wrong pair is
 * found by the wrong questions.
 *
 * Thread-safety: immutable, so safe to share.
 *
 * Side effects: none.
 *
 * Example: `new EmbeddedChunk($chunk, EmbeddingVector::fromJson($modelAnswer, $space))`
 *
 * References: KC-AI-012-R01, R03.
 *
 * @experimental
 */
final readonly class EmbeddedChunk
{
    public function __construct(
        public Chunk $chunk,
        public EmbeddingVector $vector,
    ) {}
}
