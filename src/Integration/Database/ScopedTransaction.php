<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\Integration\Database;

use KaririCode\AI\Knowledge\Core\Caller;
use KaririCode\AI\Knowledge\Exception\KnowledgeStorageException;
use KaririCode\AI\Knowledge\Exception\UnusableConnectionException;
use KaririCode\Database\Contract\Connection;
use KaririCode\Database\Core\Platform\PostgreSqlPlatform;
use KaririCode\Database\Exception\DatabaseException;
use KaririCode\Database\Exception\QueryException;

/**
 * One transaction for one caller, in which the database itself knows and enforces who asks.
 *
 * The role, the tenant and the actor are set with SET LOCAL semantics. They end with the transaction, so a pooled
 * connection starts the next request without them. Before any row is read, the database is asked whether the policies
 * are on and bind this login.
 *
 * @internal
 */
final readonly class ScopedTransaction
{
    /** How long a statement waits for a row that another transaction holds. */
    private const string LOCK_TIMEOUT = '5s';

    /** A change of a right outlasts the jobs that are at work with it. Later ones wait behind it, so it comes to its end. */
    private const string LOCK_TIMEOUT_OF_A_RIGHT = '60s';

    /** Read committed, whatever the server has: a statement that waited for a lock then sees what was committed. */
    private const string ISOLATION = 'SET TRANSACTION ISOLATION LEVEL READ COMMITTED';

    /**
     * An empty time keeps the limit that the connection has. A client that hangs in the middle of a call loses its session
     * after ten seconds, and with it the locks that a revocation waits for.
     */
    private const string SCOPE = <<<'SQL'
        SELECT set_config('role', ?, true),
               set_config('app.tenant_id', ?, true),
               set_config('app.actor_id', ?, true),
               set_config('lock_timeout', ?, true),
               set_config('idle_in_transaction_session_timeout', '10s', true),
               set_config('statement_timeout', COALESCE(NULLIF(?, ''), current_setting('statement_timeout')), true)
        SQL;

    /**
     * Asks about the login role, not only about the role of this transaction: whoever may take on a role that is above the
     * rules could do it in the next statement. The tables are looked up like those of every other statement.
     */
    private const string GUARD = <<<'SQL'
        WITH storage AS (
            SELECT relowner, relrowsecurity AND relforcerowsecurity AS enforced
            FROM pg_class
            WHERE oid IN (to_regclass('kc_ai_corpus'), to_regclass('kc_ai_corpus_grant'),
                          to_regclass('kc_ai_document'), to_regclass('kc_ai_chunk'))
        )
        SELECT (SELECT count(*) FROM storage WHERE enforced) = 4 AS enforced,
               EXISTS (
                   SELECT FROM pg_roles r
                   WHERE pg_has_role(session_user, r.oid, 'MEMBER')
                     AND (r.rolsuper OR r.rolbypassrls OR r.oid IN (SELECT relowner FROM storage))
               ) AS above
        SQL;

    /** The SQLSTATEs of SET ROLE for a role that was not granted, and for one that does not exist. */
    private const array ROLE_REFUSED = ['42501', '22023'];

    /**
     * A queue in front of the row locks. PostgreSQL lets a new FOR SHARE join the ones that are there although a DELETE
     * waits. Here a waiting change comes before every later reader.
     */
    private const string QUEUE_READER = 'SELECT pg_advisory_xact_lock_shared(hashtextextended(?, 5900))';
    private const string QUEUE_CHANGE = 'SELECT pg_advisory_xact_lock(hashtextextended(?, 5900))';

    public function __construct(private Connection $connection) {}

    /**
     * Waits behind every change of this row that waits already.
     *
     * @param list<string> $names the kind of the row and its key
     */
    public function queueReader(array $names): void
    {
        $this->connection->executeQuery(self::QUEUE_READER, [implode("\x1f", $names)])->free();
    }

    /**
     * Waits for the readers that are at work, and lets no later one pass.
     *
     * @param list<string> $names the kind of the row and its key
     */
    public function queueChange(array $names): void
    {
        $this->connection->executeQuery(self::QUEUE_CHANGE, [implode("\x1f", $names)])->free();
    }

    /**
     * Runs the work and commits, or throws. Then nothing changed, unless the connection broke after the COMMIT was sent.
     *
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     *
     * @throws KnowledgeStorageException   when a statement or the commit failed
     * @throws UnusableConnectionException when the access rules would not hold
     */
    public function run(KnowledgeRole $role, Caller $caller, callable $work, ?int $milliseconds = null): mixed
    {
        $this->requireUsableConnection();

        try {
            /** @var T $result Connection::transactional() returns what the callback returned, but is typed as mixed (E-077). */
            $result = $this->connection->transactional(function () use ($role, $caller, $work, $milliseconds): mixed {
                $this->enter(role: $role, caller: $caller, milliseconds: $milliseconds);

                return $work();
            });
        } catch (DatabaseException $failure) {
            $sqlState = $failure instanceof QueryException ? (string) $failure->sqlState : '';

            // PDO puts HY000 where the server sent no code. PostgreSQL has no class HY.
            throw KnowledgeStorageException::statementFailed(1 === preg_match('/\A(?!HY)[0-9A-Z]{5}\z/', $sqlState) ? $sqlState : null);
        }

        return $result;
    }

    private function requireUsableConnection(): void
    {
        if (!$this->connection->platform instanceof PostgreSqlPlatform) {
            throw UnusableConnectionException::notPostgreSql();
        }
        if ($this->connection->isTransactionActive()) {
            throw UnusableConnectionException::openTransaction();
        }
    }

    private function enter(KnowledgeRole $role, Caller $caller, ?int $milliseconds): void
    {
        $this->connection->executeStatement(self::ISOLATION);
        try {
            $this->connection->executeQuery(self::SCOPE, [
                $role->value,
                $caller->tenantId,
                $caller->actorId,
                KnowledgeRole::Grantor === $role ? self::LOCK_TIMEOUT_OF_A_RIGHT : self::LOCK_TIMEOUT,
                (string) $milliseconds,
            ])->free();
        } catch (QueryException $failure) {
            throw \in_array($failure->sqlState, self::ROLE_REFUSED, true)
                ? UnusableConnectionException::roleNotGranted($role->value)
                : $failure;
        }

        $answer = $this->connection->executeQuery(self::GUARD)->fetchAssociative();
        $rules = new Row(false === $answer ? [] : $answer);
        if (!$rules->flag('enforced')) {
            throw UnusableConnectionException::rulesAreOff();
        }
        if ($rules->flag('above')) {
            throw UnusableConnectionException::roleIsAboveTheRules();
        }
    }
}
