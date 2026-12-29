<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\ValueObject;

/** @internal K1 admits only L2 spaces selected by the host (ADR-003). */
final readonly class EmbeddingSpace
{
    private function __construct(
        public string $model,
        public string $revision,
        public int $dimensions,
    ) {
    }

    public static function l2(string $model, string $revision, int $dimensions): ?self
    {
        if ($dimensions < 1 || $dimensions > EmbeddingVector::MAX_DIMENSIONS
            || 1 !== preg_match('/\A.{1,128}\z/us', $model)
            || 1 !== preg_match('/\A.{1,128}\z/us', $revision)) {
            return null;
        }

        return new self(model: $model, revision: $revision, dimensions: $dimensions);
    }
}
