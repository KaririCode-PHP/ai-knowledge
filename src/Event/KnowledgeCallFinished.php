<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\Event;

use KaririCode\AI\Knowledge\Enum\AccessObstacle;
use KaririCode\AI\Knowledge\Enum\KnowledgeOperation;

/**
 * One call of the library, after its end: who asked for what, how it ended and how long it took.
 *
 * It has names and no text: not the question, no passage, no vector and no message of an exception. The actor is the
 * subject of the identity, so a log of these events is a log about persons.
 *
 * - $outcome is the name of the answer (`Stored`, `TimeLimitReached`), `Done` for an answer without a name, `None` when there
 *   was nothing, `Refused` together with $obstacle, or `Failed` together with $failureClass: the call threw. After a lost
 *   connection its step may be done all the same.
 * - It has no time of day, and after `allow()` and `revoke()` not the actor whose right changed. The listener adds both.
 * - A name is null when the call has none, and when it was given in a form that no stored name can have.
 *
 * Preconditions: none. The library creates it.
 *
 * Thread-safety: immutable, so safe to share.
 *
 * Side effects: none. The answer of the call waits for the listener. One that throws an exception changes nothing.
 *
 * Example:
 *
 * ```php
 * use KaririCode\AI\Knowledge\Enum\AccessObstacle;
 * use KaririCode\AI\Knowledge\Enum\KnowledgeOperation;
 * use KaririCode\AI\Knowledge\Event\KnowledgeCallFinished;
 *
 * $lines = [];
 * $listener = static function (object $event) use (&$lines): void {   // the last argument of PgVectorRetrieval
 *     if ($event instanceof KnowledgeCallFinished && $event->obstacle !== null) {
 *         $lines[] = "{$event->operation->name} {$event->tenantId}/{$event->actorId} {$event->documentId}: {$event->obstacle->name}";
 *     }
 * };
 *
 * $listener(new KnowledgeCallFinished(
 *     operation: KnowledgeOperation::Materialize,
 *     outcome: 'Refused',
 *     obstacle: AccessObstacle::NotPermitted,
 *     tenantId: 'acme',
 *     actorId: 'ana',
 *     corpusId: 'invoices',
 *     documentId: 'invoice-42',
 *     invocationId: 'question-7',
 *     nanoseconds: 1_200_000,
 *     failureClass: null,
 * ));
 * assert($lines === ['Materialize acme/ana invoice-42: NotPermitted']);
 * ```
 *
 * References: KC-AI-012-R02; ADR-004; Specification §4 and §8.3.
 *
 * @experimental
 */
final readonly class KnowledgeCallFinished
{
    /** @param class-string<\Throwable>|null $failureClass */
    public function __construct(
        public KnowledgeOperation $operation,
        public string $outcome,
        public ?AccessObstacle $obstacle,
        public ?string $tenantId,
        public ?string $actorId,
        public ?string $corpusId,
        public ?string $documentId,
        public ?string $invocationId,
        public int $nanoseconds,
        public ?string $failureClass,
    ) {}
}
