<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\Tests\Support;

/**
 * Another session of the test database, which goes on while this process waits, and waits while this process goes on.
 *
 * It works as the superuser. The rows that it locks and changes are the ones that the library would, and the superuser may
 * see who waits for whom.
 */
final readonly class OtherSession
{
    private const string SOMEBODY_WAITS = 'SELECT FROM pg_locks WHERE NOT granted AND pg_backend_pid() = ANY (pg_blocking_pids(pid))';

    /** One session waits for this one, and another one waits behind it. */
    private const string TWO_WAIT_IN_LINE = <<<'SQL'
        SELECT FROM pg_locks first, pg_locks second
        WHERE NOT first.granted AND pg_backend_pid() = ANY (pg_blocking_pids(first.pid))
          AND NOT second.granted AND first.pid = ANY (pg_blocking_pids(second.pid))
        SQL;

    /** Fails after five seconds in which the condition did not come true, so that no race is passed by luck. */
    private const string WAIT_UNTIL = <<<'SQL'
        DO $wait$
        BEGIN
            FOR i IN 1..500 LOOP
                IF EXISTS (%s) THEN
                    RETURN;
                END IF;
                PERFORM pg_sleep(0.01);
            END LOOP;
            RAISE EXCEPTION 'Nobody waited for the other session.';
        END
        $wait$
        SQL;

    private \PgSql\Connection $connection;

    public function __construct(#[\SensitiveParameter] string $dsn, private \PDO $observer)
    {
        $connection = pg_connect($dsn, \PGSQL_CONNECT_FORCE_NEW);
        $this->connection = false === $connection ? throw new \RuntimeException('No second session.') : $connection;
    }

    /** Runs statements in a transaction that stays open. */
    public function begin(string $sql): void
    {
        $this->start('BEGIN; ' . $sql);
        $this->finish();
    }

    /** Ends the transaction as soon as somebody waits for it. */
    public function commitWhenSomebodyWaits(): void
    {
        $this->start(\sprintf(self::WAIT_UNTIL, self::SOMEBODY_WAITS) . '; COMMIT');
    }

    /** Ends the transaction as soon as a second session waits behind the one that waits for it. */
    public function commitWhenTwoWaitInLine(): void
    {
        $this->start(\sprintf(self::WAIT_UNTIL, self::TWO_WAIT_IN_LINE) . '; COMMIT');
    }

    public function rollBackWhenSomebodyWaits(): void
    {
        $this->start(\sprintf(self::WAIT_UNTIL, self::SOMEBODY_WAITS) . '; ROLLBACK');
    }

    /** Sends statements without waiting for their end. */
    public function start(string $sql): void
    {
        if (true !== pg_send_query($this->connection, $sql)) {
            throw new \RuntimeException(pg_last_error($this->connection));
        }
    }

    /** Returns when the statements of `start()` wait for a lock; throws when they do not within five seconds. */
    public function mustWait(): void
    {
        $waits = $this->observer->prepare('SELECT EXISTS (SELECT FROM pg_locks WHERE NOT granted AND pid = ?)');
        for ($attempt = 0; $attempt < 500; ++$attempt) {
            $waits->execute([pg_get_pid($this->connection)]);
            if (true === $waits->fetchColumn()) {
                return;
            }
            usleep(10_000);
        }

        throw new \RuntimeException('The other session did not have to wait.');
    }

    /** Waits for the statements of `start()` and throws when one of them failed. */
    public function finish(): void
    {
        while (false !== $result = pg_get_result($this->connection)) {
            $error = (string) pg_result_error($result);
            if ('' !== $error) {
                throw new \RuntimeException($error);
            }
        }
    }
}
