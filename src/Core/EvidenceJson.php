<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\Core;

use KaririCode\AI\Knowledge\ValueObject\Chunk;
use KaririCode\AI\Knowledge\ValueObject\ChunkLineage;
use KaririCode\AI\Knowledge\ValueObject\Corpus;
use KaririCode\AI\Knowledge\ValueObject\EmbeddingSpace;
use KaririCode\AI\Knowledge\ValueObject\Evidence;
use KaririCode\AI\Knowledge\ValueObject\SourceDocument;
use KaririCode\Contract\Security\Identity;
use KaririCode\Serializer\Core\CanonicalJson;

/**
 * The record of an evidence, to store or to send beside its text.
 *
 * `write()` gives canonical JSON (schemas/evidence.json) without the text, with the time in UTC to the second. `read()`
 * computes the digest, the hash and the id again from the text and from the fields, and refuses the record when one of them
 * differs. None of them covers the time, and none is a signature: whoever can write the record can compute them too. Before
 * you rely on a record from outside, ask `materialize()` with the `reference()` of the evidence, which looks into the database.
 * A record is always marked `untrusted`.
 *
 * Preconditions: `read()` returns null unless the reader is signed in to the tenant of the record, and the record is the
 * one that belongs to the text.
 *
 * Thread-safety: holds no state.
 *
 * Side effects: none.
 *
 * Example: `$evidence = EvidenceJson::read(json: $record, content: $text, reader: $identity);`
 *
 * References: KC-AI-012-R01, R02, R05; ADR-002; schemas/evidence.json.
 *
 * @experimental
 */
final readonly class EvidenceJson
{
    private function __construct() {}

    public static function write(Evidence $evidence): string
    {
        return CanonicalJson::of(self::fields($evidence));
    }

    public static function read(string $json, string $content, Identity $reader): ?Evidence
    {
        $record = FlatRecord::read($json);
        $caller = Caller::of($reader);
        if (null === $record || null === $caller) {
            return null;
        }

        $lineage = self::lineage(record: $record, content: $content, caller: $caller);
        $capturedAt = \DateTimeImmutable::createFromFormat(
            format: '!Y-m-d\TH:i:s\Z',
            datetime: $record->text('captured_at'),
            timezone: new \DateTimeZone('UTC'),
        );
        if (null === $lineage || false === $capturedAt) {
            return null;
        }

        $evidence = Evidence::of(
            lineage: $lineage,
            content: $content,
            invocationId: $record->text('invocation_id'),
            capturedAt: $capturedAt,
        );

        return null !== $evidence && $record->equals(self::fields($evidence)) ? $evidence : null;
    }

    private static function lineage(FlatRecord $record, string $content, Caller $caller): ?ChunkLineage
    {
        $space = EmbeddingSpace::l2(
            model: $record->text('embedding_model'),
            revision: $record->text('embedding_revision'),
            dimensions: $record->integer('embedding_dimensions'),
        );
        $corpus = null === $space ? null : Corpus::of(
            id: $record->text('corpus_id'),
            revision: $record->text('corpus_revision'),
            space: $space,
        );
        $document = SourceDocument::of(
            id: $record->text('document_id'),
            reference: $record->text('source_ref'),
            revision: $record->text('source_revision'),
        );
        $chunk = Chunk::of(id: $record->text('chunk_id'), index: $record->integer('chunk_index'), content: $content);

        return null === $corpus || null === $document || null === $chunk
            ? null
            : ChunkLineage::for(caller: $caller, corpus: $corpus, document: $document, chunk: $chunk);
    }

    /** @return array<string, string|int> */
    private static function fields(Evidence $evidence): array
    {
        return [
            ...LineageFields::of($evidence->lineage),
            'evidence_id' => $evidence->id,
            'invocation_id' => $evidence->invocationId,
            'provenance_hash' => $evidence->lineage->provenanceHash,
            'trust_level' => 'untrusted',
            'retrieval_scope' => 'read:' . $evidence->lineage->corpus->id,
            'captured_at' => gmdate('Y-m-d\TH:i:s\Z', $evidence->capturedAt->getTimestamp()),
        ];
    }
}
