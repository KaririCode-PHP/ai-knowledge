<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\Tests\Support;

use KaririCode\Contract\Security\Identity;

/** Somebody who is signed in; anonymous without a subject. */
final class Staff implements Identity
{
    /** @var list<string> */
    public array $roles = [];

    /** @var list<string> */
    public array $scopes = [];

    /** @param array<string, mixed> $claims */
    public function __construct(
        public string $subject,
        public array $claims = [],
        private readonly bool $anonymous = false,
    ) {}

    #[\Override]
    public function hasRole(string $role): bool
    {
        return \in_array($role, $this->roles, true);
    }

    #[\Override]
    public function hasScope(string $scope): bool
    {
        return \in_array($scope, $this->scopes, true);
    }

    #[\Override]
    public function hasAnyRole(string ...$roles): bool
    {
        return [] !== array_intersect($roles, $this->roles);
    }

    #[\Override]
    public function hasAllScopes(string ...$scopes): bool
    {
        return [] === array_diff($scopes, $this->scopes);
    }

    #[\Override]
    public function claim(string $key, mixed $default = null): mixed
    {
        return $this->claims[$key] ?? $default;
    }

    #[\Override]
    public function isAnonymous(): bool
    {
        return $this->anonymous;
    }
}
