<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\Enum;

/**
 * Why a text is not a vector of the embedding space.
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable, so safe to share.
 *
 * Side effects: none.
 *
 * Example: `EmbeddingVector::fromJson('[1, 2]', $threeDimensions) === VectorFailure::InvalidDimension`
 *
 * References: KC-AI-012-R03; ADR-003.
 *
 * @experimental
 */
enum VectorFailure
{
    /** Not strict JSON, nested, longer than 1 MiB or 16,000 numbers, or with a number that 64 bits cannot hold. */
    case MalformedInput;

    /** Not a list, or one with more or fewer values than the space has dimensions: often another model. */
    case InvalidDimension;

    /** One value is not a number, or lies beyond 2^54 in either direction. */
    case InvalidCoordinate;
}
