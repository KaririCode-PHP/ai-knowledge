<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\ValueObject;

use KaririCode\AI\Knowledge\Core\Name;

/**
 * A named collection of documents of one tenant, in one embedding space.
 *
 * The tenant is not here: it comes from the person who asks. A revision has one embedding space, fixed by the first
 * document that is stored in it. A document is in one revision at a time, and storing it in a new one takes it out of the
 * old one, so a new model needs a new corpus.
 *
 * Preconditions: `of()` returns null unless the id and the revision have 1 to 128 characters without control characters.
 *
 * Thread-safety: immutable, so safe to share.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\AI\Knowledge\ValueObject\Corpus;
 * use KaririCode\AI\Knowledge\ValueObject\EmbeddingSpace;
 *
 * $space = EmbeddingSpace::l2(model: 'bge-m3', revision: '2024-07', dimensions: 1024) ?? throw new LogicException();
 * $invoices = Corpus::of(id: 'invoices', revision: '1', space: $space);
 *
 * assert($invoices?->space->model === 'bge-m3');
 * assert(Corpus::of(id: '', revision: '1', space: $space) === null);
 * ```
 *
 * References: KC-AI-012-R03; ADR-004.
 *
 * @experimental
 */
final readonly class Corpus
{
    private function __construct(
        public string $id,
        public string $revision,
        public EmbeddingSpace $space,
    ) {}

    public static function of(string $id, string $revision, EmbeddingSpace $space): ?self
    {
        return Name::areValid($id, $revision) ? new self(id: $id, revision: $revision, space: $space) : null;
    }
}
