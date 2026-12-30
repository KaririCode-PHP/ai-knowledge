<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\Exception;

use KaririCode\Exception\ConfigurationException;

/**
 * The connection must not be used for a corpus, because the access rules would not hold on it. Nothing was read.
 *
 * Only a change of the set-up or of the calling code helps.
 *
 * Preconditions: none.
 *
 * Thread-safety: belongs to the request that threw it.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\AI\Knowledge\Exception\KnowledgeCode;
 * use KaririCode\AI\Knowledge\Exception\UnusableConnectionException;
 *
 * assert(UnusableConnectionException::openTransaction()->errorCode === KnowledgeCode::UnusableConnection);
 * ```
 *
 * References: KC-AI-012-R02; ADR-004; docs/how-to/postgresql.md.
 *
 * @experimental
 */
final class UnusableConnectionException extends ConfigurationException
{
    private function __construct(
        string $message,
        /** The role of knowledge.sql that the login role has to be granted; null when something else is wrong. */
        public readonly ?string $missingRole = null,
    ) {
        parent::__construct(errorCode: KnowledgeCode::UnusableConnection, message: $message);
    }

    public static function notPostgreSql(): self
    {
        return new self('The knowledge storage needs a connection to PostgreSQL.');
    }

    /** The adapter sets the tenant for one transaction of its own, and that ends with it. */
    public static function openTransaction(): self
    {
        return new self('The knowledge storage opens its own transaction, and this connection has one open.');
    }

    /** knowledge.sql was not run on this server, or the login role was not granted this role of it. */
    public static function roleNotGranted(string $role): self
    {
        return new self(message: 'The login role of the connection was not granted the role that this call needs.', missingRole: $role);
    }

    /** The login role is a superuser, has BYPASSRLS or owns a table, or may take on a role that does. */
    public static function roleIsAboveTheRules(): self
    {
        return new self('The login role of the connection is not bound by row-level security, or may take on a role that is not.');
    }

    /** One of the four tables is missing, or does not have row-level security enabled and forced. */
    public static function rulesAreOff(): self
    {
        return new self('Row-level security is not enabled and forced on every table of the knowledge storage.');
    }
}
