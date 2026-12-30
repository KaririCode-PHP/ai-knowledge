<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\Enum;

/**
 * What stood in the way of a call that was refused.
 *
 * It is for whoever runs the application, and only the event has it. The caller gets one answer for all of them, because the
 * difference would tell somebody without the right that a document exists.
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
 * use KaririCode\AI\Knowledge\Enum\AccessObstacle;
 *
 * // Two of them are refusals of a person. The third is often a link that is too old.
 * $isRefusedAccess = static fn(AccessObstacle $why): bool => $why !== AccessObstacle::NotThere;
 * assert($isRefusedAccess(AccessObstacle::NotPermitted) && !$isRefusedAccess(AccessObstacle::NotThere));
 * ```
 *
 * References: KC-AI-012-R02; ADR-004.
 *
 * @experimental
 */
enum AccessObstacle
{
    /** The context has no identity that can be used. */
    case NotSignedIn;

    /** The person does not have the right that the call needs in this corpus. */
    case NotPermitted;

    /** The person has the right. The text was withdrawn, replaced or never there, or a name cannot exist. */
    case NotThere;
}
