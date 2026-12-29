<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\Core;

use KaririCode\AI\Knowledge\ValueObject\Citation;
use KaririCode\AI\Knowledge\ValueObject\Evidence;
use KaririCode\Serializer\Core\CanonicalJson;

/**
 * The record of a citation, to store or to send with an answer.
 *
 * `write()` gives canonical JSON (schemas/citation.json). `read()` resolves a record to the evidence that it names. One
 * that names other evidence, or claims that somebody verified it, is refused.
 *
 * Preconditions: `read()` returns null unless the record is the citation of exactly this evidence.
 *
 * Thread-safety: holds no state.
 *
 * Side effects: none.
 *
 * Example: `$citation = CitationJson::read($record, $evidence);`
 *
 * References: KC-AI-012-R05; schemas/citation.json.
 *
 * @experimental
 */
final readonly class CitationJson
{
    private function __construct() {}

    public static function write(Citation $citation): string
    {
        return CanonicalJson::of(self::fields($citation));
    }

    public static function read(string $json, Evidence $evidence): ?Citation
    {
        $citation = Citation::of($evidence);

        return true === FlatRecord::read($json)?->equals(self::fields($citation)) ? $citation : null;
    }

    /** @return array<string, string|int|bool|null> */
    private static function fields(Citation $citation): array
    {
        return [
            ...LineageFields::of($citation->evidence->lineage),
            'citation_id' => $citation->id,
            'evidence_id' => $citation->evidence->id,
            'invocation_id' => $citation->evidence->invocationId,
            'support_status' => 'unverified',
            'verification_method' => 'none',
            'verification_ref' => null,
            'faithfulness_caveat' => true,
        ];
    }
}
