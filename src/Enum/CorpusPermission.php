<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\Enum;

/**
 * What an actor may do with one corpus of their tenant.
 *
 * One does not include the other: a job that fills a corpus cannot read its texts.
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable, so safe to share.
 *
 * Side effects: none.
 *
 * Example: `$grants->allow('invoices', 'ana', CorpusPermission::Read)`
 *
 * References: KC-AI-012-R02; ADR-004.
 *
 * @experimental
 */
enum CorpusPermission: string
{
    /** Search the corpus and read the passages found. */
    case Read = 'read';

    /** Store and withdraw documents. */
    case Write = 'write';
}
