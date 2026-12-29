<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\ValueObject;

use KaririCode\Serializer\Core\CanonicalJson;
use KaririCode\Serializer\Core\StrictJsonReader;
use KaririCode\Serializer\Exception\MalformedPayloadException;
use KaririCode\Serializer\ValueObject\JsonObject;
use KaririCode\Serializer\ValueObject\ObservedJson;

/**
 * @internal ADR-002 lineage only. Neither authorization nor semantic support.
 * The caller supplies the authenticated tenant, configured space and source bytes.
 */
final readonly class ChunkLineage
{
    private const array IDENTIFIERS = ['tenant_id', 'source_revision', 'corpus_id', 'corpus_revision', 'document_id', 'chunk_id'];

    private function __construct(
        public string $canonicalJson,
        public string $provenanceHash,
        public EmbeddingSpace $space,
    ) {
    }

    public static function verify(
        string $json,
        string $authenticatedTenant,
        EmbeddingSpace $space,
        string $sourceBytes,
    ): ?self {
        try {
            // Twelve bounded fields and the claimed digest, two numeric leaves at depth one.
            $read = StrictJsonReader::readObserved(json: $json, maxInputBytes: 32_768, maxObservationWork: 4, depth: 1);
        } catch (MalformedPayloadException) {
            return null;
        }

        if (! $read->value instanceof JsonObject || ! self::validNumbers($read, $space)) {
            return null;
        }
        $fields = $read->value->members;
        if (! self::matchesSource($fields, $authenticatedTenant, $space, $sourceBytes)) {
            return null;
        }
        unset($fields['provenance_hash']);
        $canonical = CanonicalJson::of(new JsonObject($fields));
        $digest = 'sha256:' . hash('sha256', $canonical);

        return $digest === ($read->value->members['provenance_hash'] ?? null)
            ? new self(canonicalJson: $canonical, provenanceHash: $digest, space: $space)
            : null;
    }

    /** @param array<array-key, mixed> $fields */
    private static function matchesSource(array $fields, string $tenant, EmbeddingSpace $space, string $source): bool
    {
        return self::validIdentifiers($fields)
            && ($fields['tenant_id'] ?? null) === $tenant
            && ($fields['embedding_model'] ?? null) === $space->model
            && ($fields['embedding_revision'] ?? null) === $space->revision
            && ($fields['content_digest'] ?? null) === hash('sha256', $source);
    }

    /** @param non-empty-string $pattern */
    private static function validText(mixed $value, string $pattern): bool
    {
        return \is_string($value) && 1 === preg_match($pattern, $value);
    }

    /** @param array<array-key, mixed> $fields */
    private static function validIdentifiers(array $fields): bool
    {
        if (13 !== \count($fields) || ! self::validText($fields['source_ref'] ?? null, '/\A.{1,512}\z/us')) {
            return false;
        }
        foreach (self::IDENTIFIERS as $key) {
            if (! self::validText($fields[$key] ?? null, '/\A.{1,128}\z/us')) {
                return false;
            }
        }

        return true;
    }

    private static function validNumbers(ObservedJson $read, EmbeddingSpace $space): bool
    {
        if (2 !== \count($read->numbers)) {
            return false;
        }
        foreach ($read->numbers as $number) {
            if (! $number->isInteger()) {
                return false;
            }
            $valid = match ($number->path) {
                ['chunk_index'] => $number->compareToInteger(0) >= 0 && $number->compareToInteger(9_007_199_254_740_991) <= 0,
                ['embedding_dimensions'] => 0 === $number->compareToInteger($space->dimensions),
                default => false,
            };
            if (! $valid) {
                return false;
            }
        }

        return true;
    }
}
