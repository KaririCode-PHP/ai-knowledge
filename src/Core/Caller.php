<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\Core;

use KaririCode\Contract\Security\Identity;

/**
 * Who asks: the tenant and the actor of an authenticated identity.
 *
 * The only place that reads them. No public method that searches, reads or stores takes a tenant, so a value from a request, a
 * model or a document cannot become one (KC-AI-012-R02).
 *
 * @internal
 */
final readonly class Caller
{
    /** The claim that names the tenant. */
    private const string TENANT_CLAIM = 'tenant_id';

    private function __construct(
        public string $tenantId,
        public string $actorId,
    ) {}

    /** Null without an identity, for an anonymous one, and for one that names no tenant. */
    public static function of(?Identity $identity): ?self
    {
        if (null === $identity || $identity->isAnonymous()) {
            return null;
        }

        /** @var mixed $tenantId a claim has any type until the next check (E-077). */
        $tenantId = $identity->claim(self::TENANT_CLAIM);
        $actorId = $identity->subject;

        return Name::isValid($tenantId) && Name::isValid($actorId) ? new self(tenantId: $tenantId, actorId: $actorId) : null;
    }
}
