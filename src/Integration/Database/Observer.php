<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\Integration\Database;

use KaririCode\AI\Knowledge\Core\Caller;
use KaririCode\AI\Knowledge\Core\Name;
use KaririCode\AI\Knowledge\Enum\AccessObstacle;
use KaririCode\AI\Knowledge\Enum\KnowledgeOperation;
use KaririCode\AI\Knowledge\Event\KnowledgeCallFinished;
use KaririCode\Contract\Context\ContextStorage;
use KaririCode\Contract\Security\Identity;

/**
 * Finds out who is calling, and tells the listener of the application how each call ended.
 *
 * @internal
 */
final readonly class Observer
{
    /** @param (\Closure(object): void)|null $listener */
    public function __construct(
        private ContextStorage $context,
        private ?\Closure $listener,
    ) {}

    /**
     * @template T
     *
     * @param list<string>         $names the corpus, then the document and the invocation when the call has them
     * @param \Closure(?Caller): T $work  gets null when nobody is signed in
     *
     * @return T
     */
    public function run(KnowledgeOperation $operation, array $names, \Closure $work): mixed
    {
        $caller = Caller::of($this->context->find(Identity::class));
        $start = hrtime(true);

        try {
            $result = $work($caller);
        } catch (\Throwable $failure) {
            $this->tell(self::event(operation: $operation, names: $names, caller: $caller, end: $failure), $start);

            throw $failure;
        }
        $this->tell(self::event(operation: $operation, names: $names, caller: $caller, end: $result), $start);

        return $result;
    }

    /**
     * @param list<string> $names
     *
     * @return \Closure(int): KnowledgeCallFinished
     */
    private static function event(KnowledgeOperation $operation, array $names, ?Caller $caller, mixed $end): \Closure
    {
        [$corpusId, $documentId, $invocationId] = array_map(
            static fn(?string $name): ?string => null !== $name && Name::isValid($name) ? $name : null,
            array_pad($names, 3, null),
        );

        return static fn(int $nanoseconds): KnowledgeCallFinished => new KnowledgeCallFinished(
            operation: $operation,
            outcome: self::outcome($end),
            obstacle: $end instanceof AccessObstacle ? $end : null,
            tenantId: $caller?->tenantId,
            actorId: $caller?->actorId,
            corpusId: $corpusId,
            documentId: $documentId,
            invocationId: $invocationId,
            nanoseconds: $nanoseconds,
            failureClass: $end instanceof \Throwable ? $end::class : null,
        );
    }

    private static function outcome(mixed $end): string
    {
        return match (true) {
            $end instanceof \Throwable => 'Failed',
            $end instanceof AccessObstacle => 'Refused',
            $end instanceof \UnitEnum => $end->name,
            null === $end => 'None',
            default => 'Done',
        };
    }

    /** @param \Closure(int): KnowledgeCallFinished $event */
    private function tell(\Closure $event, int $start): void
    {
        if (null === $this->listener) {
            return;
        }

        $finished = $event(hrtime(true) - $start);
        try {
            ($this->listener)($finished);
        } catch (\Throwable) {
            // The call has ended already. A log that cannot be written must not turn a stored document into a failure.
        }
    }
}
