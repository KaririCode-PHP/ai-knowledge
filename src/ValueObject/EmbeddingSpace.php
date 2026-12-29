<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\ValueObject;

use KaririCode\AI\Knowledge\Core\Name;

/**
 * What two vectors must share to be comparable: the model, its revision and the number of dimensions.
 *
 * Distances are Euclidean (L2). The revision is the application's name for the exact weights. When the model server
 * changes them, the revision has to change too, or old and new vectors would be compared as if they meant the same.
 *
 * Preconditions: `l2()` returns null unless the model and the revision have 1 to 128 characters without control
 * characters, and the dimensions are between 1 and 16,000 (the limit of pgvector's `vector` type).
 *
 * Thread-safety: immutable, so safe to share.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\AI\Knowledge\ValueObject\EmbeddingSpace;
 *
 * $space = EmbeddingSpace::l2(model: 'bge-m3', revision: '2024-07', dimensions: 1024);
 * $later = EmbeddingSpace::l2(model: 'bge-m3', revision: '2025-01', dimensions: 1024);
 *
 * assert($space !== null && $later !== null);
 * assert(!$space->equals($later));
 * assert(EmbeddingSpace::l2(model: 'bge-m3', revision: '2024-07', dimensions: 0) === null);
 * ```
 *
 * References: KC-AI-012-R03; ADR-003.
 *
 * @experimental
 */
final readonly class EmbeddingSpace
{
    public const int MAX_DIMENSIONS = 16_000;

    private function __construct(
        public string $model,
        public string $revision,
        public int $dimensions,
    ) {}

    public static function l2(string $model, string $revision, int $dimensions): ?self
    {
        return $dimensions >= 1 && $dimensions <= self::MAX_DIMENSIONS && Name::areValid($model, $revision)
            ? new self(model: $model, revision: $revision, dimensions: $dimensions)
            : null;
    }

    public function equals(self $other): bool
    {
        return $this->model === $other->model
            && $this->revision === $other->revision
            && $this->dimensions === $other->dimensions;
    }
}
