<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\Enum;

/**
 * Why the text behind a hit is not handed out.
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable, so safe to share.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\AI\Knowledge\Enum\MaterializationRefusal;
 *
 * // Leave the passage out in every case; wake somebody up in one of them.
 * $alerts = static fn(MaterializationRefusal $why): bool => $why === MaterializationRefusal::IntegrityMismatch;
 * assert($alerts(MaterializationRefusal::IntegrityMismatch) && !$alerts(MaterializationRefusal::Unavailable));
 * ```
 *
 * References: KC-AI-012-R01, R02, R04; ADR-004.
 *
 * @experimental
 */
enum MaterializationRefusal
{
    /**
     * The caller may not read it now, or it was withdrawn, replaced or never there. Which of them is not said, because
     * the answer would tell a caller without the right that the document exists.
     */
    case Unavailable;

    /** The stored text or its lineage is not the one that was stored. Somebody changed the row. */
    case IntegrityMismatch;

    /** The id of the invocation is empty, longer than 128 characters, or has a control character. */
    case InvalidInvocation;
}
