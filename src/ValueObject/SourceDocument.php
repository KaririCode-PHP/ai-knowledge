<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\ValueObject;

use KaririCode\AI\Knowledge\Core\Name;

/**
 * One revision of a document in the system that it comes from.
 *
 * The id is stable: it stays the same from revision to revision, and in the corpus where it was withdrawn it stays closed
 * for ever. The reference says where a person finds the original. The revision names one text: if the text changes, the revision has to change.
 *
 * Preconditions: `of()` returns null unless the id and the revision have 1 to 128 characters and the reference 1 to 512,
 * all without control characters.
 *
 * Thread-safety: immutable, so safe to share.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\AI\Knowledge\ValueObject\SourceDocument;
 *
 * $invoice = SourceDocument::of(id: 'invoice-42', reference: 'erp://invoices/42', revision: '2026-12-01');
 *
 * assert($invoice?->reference === 'erp://invoices/42');
 * assert(SourceDocument::of(id: 'invoice-42', reference: 'erp://invoices/42', revision: '') === null);
 * ```
 *
 * References: KC-AI-012-R01, R04; ADR-002; ADR-004.
 *
 * @experimental
 */
final readonly class SourceDocument
{
    private function __construct(
        public string $id,
        public string $reference,
        public string $revision,
    ) {}

    public static function of(string $id, string $reference, string $revision): ?self
    {
        return Name::areValid($id, $revision) && Name::isValid($reference, Name::MAX_REFERENCE_LENGTH)
            ? new self(id: $id, reference: $reference, revision: $revision)
            : null;
    }
}
