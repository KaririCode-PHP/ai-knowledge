<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\Tests\Unit\Core;

use KaririCode\AI\Knowledge\Core\Caller;
use KaririCode\AI\Knowledge\Tests\Support\Staff;
use KaririCode\Contract\Security\Identity;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class CallerTest extends TestCase
{
    #[Test]
    public function theTenantIsAClaimAndTheActorIsTheSubject(): void
    {
        $caller = Caller::of(new Staff('ana', ['tenant_id' => 'acme', 'tenant' => 'globex']));

        self::assertSame(['acme', 'ana'], [$caller?->tenantId, $caller?->actorId]);
    }

    /** @return iterable<string, array{?Identity}> */
    public static function nobody(): iterable
    {
        yield 'no identity' => [null];
        yield 'an anonymous one, whatever it claims' => [new Staff('ana', ['tenant_id' => 'acme'], anonymous: true)];
        yield 'no tenant' => [new Staff('ana')];
        yield 'an empty tenant' => [new Staff('ana', ['tenant_id' => ''])];
        yield 'a number as the tenant' => [new Staff('ana', ['tenant_id' => 7])];
        yield 'a list of tenants' => [new Staff('ana', ['tenant_id' => ['acme', 'globex']])];
        yield 'a tenant with a NUL' => [new Staff('ana', ['tenant_id' => "acme\0globex"])];
        yield 'an empty subject' => [new Staff('', ['tenant_id' => 'acme'])];
        yield 'a subject with a line break' => [new Staff("ana\nroot", ['tenant_id' => 'acme'])];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('nobody')]
    public function withoutBothThereIsNoCaller(?Identity $identity): void
    {
        self::assertNull(Caller::of($identity));
    }
}
