<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\Tests\Support;

use KaririCode\Contract\Context\ContextStorage;
use KaririCode\Contract\Security\Identity;

/** The context of one request, as an application fills it after it authenticated somebody. */
final class RequestContext implements ContextStorage
{
    /** @var array<class-string, object> */
    private array $values = [];

    public static function signedOut(): self
    {
        return new self();
    }

    public static function of(string $actorId, string $tenantId): self
    {
        $context = new self();
        $context->signIn($actorId, $tenantId);

        return $context;
    }

    public function signIn(string $actorId, string $tenantId): void
    {
        $this->store(Identity::class, new Staff($actorId, ['tenant_id' => $tenantId]));
    }

    #[\Override]
    public function store(string $type, object $value): void
    {
        $this->values[$type] = $value;
    }

    #[\Override]
    public function find(string $type): ?object
    {
        $value = $this->values[$type] ?? null;

        return $value instanceof $type ? $value : null;
    }

    #[\Override]
    public function clear(): void
    {
        $this->values = [];
    }
}
