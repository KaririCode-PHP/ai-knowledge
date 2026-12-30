<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\Integration\Database;

use KaririCode\AI\Knowledge\ValueObject\EmbeddingVector;
use KaririCode\Serializer\Core\CanonicalJson;

/**
 * A vector in the two forms in which pgvector takes it and gives it back.
 *
 * @internal
 */
final readonly class StoredVector
{
    private function __construct() {}

    /** The shortest text that gives exactly these 32-bit coordinates back. */
    public static function text(EmbeddingVector $vector): string
    {
        return CanonicalJson::of($vector->coordinates);
    }

    /**
     * SHA-256 of what `vector_send` gives: two 16-bit numbers, the dimensions and a zero, then each coordinate, all with
     * the high byte first. The database computes the same over what it holds.
     */
    public static function digest(EmbeddingVector $vector): string
    {
        return hash('sha256', pack('n2G*', $vector->space->dimensions, 0, ...$vector->coordinates));
    }
}
