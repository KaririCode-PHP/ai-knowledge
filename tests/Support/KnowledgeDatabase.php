<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\Tests\Support;

use KaririCode\Database\Contract\Connection;
use KaririCode\Database\Core\Connection\ConnectionFactory;
use KaririCode\Database\ValueObject\ConnectionParams;
use PHPUnit\Framework\TestCase;

/**
 * A database of its own on a throwaway PostgreSQL server, with resources/database/knowledge.sql applied.
 *
 * KNOWLEDGE_PG_HOST names the server, KNOWLEDGE_PG_PASSWORD the password of its superuser `postgres`. The tests create
 * databases and roles there, so never name a server that anybody else uses.
 */
final readonly class KnowledgeDatabase
{
    private const string OWNER = 'postgres';
    private const string APPLICATION = 'kc_ai_test_app';

    /** The login role of an application, as docs/how-to/postgresql.md sets it up. Test runs side by side share it. */
    private const string PREPARE_APPLICATION = <<<'SQL'
        DO $application$
        DECLARE
            granted text;
        BEGIN
            PERFORM pg_advisory_xact_lock(5900);
            IF NOT EXISTS (SELECT FROM pg_roles WHERE rolname = 'kc_ai_test_app') THEN
                CREATE ROLE kc_ai_test_app LOGIN PASSWORD 'kc_ai_test_app';
            END IF;
            FOREACH granted IN ARRAY ARRAY['kc_ai_knowledge_reader', 'kc_ai_knowledge_writer', 'kc_ai_knowledge_grantor'] LOOP
                IF NOT pg_has_role('kc_ai_test_app', granted, 'SET') THEN
                    EXECUTE format('GRANT %I TO kc_ai_test_app WITH INHERIT FALSE, SET TRUE', granted);
                END IF;
            END LOOP;
        END
        $application$
        SQL;

    private function __construct(
        private string $host,
        private string $password,
        public string $name,
        /** The superuser, who is above every rule. */
        public \PDO $owner,
    ) {}

    public static function create(): self
    {
        $host = getenv('KNOWLEDGE_PG_HOST');
        if (false === $host || '' === $host) {
            if (false !== getenv('CI')) {
                // PHPUnit does not count a class that is skipped as a whole, so --fail-on-skipped would not see it.
                TestCase::fail('KNOWLEDGE_PG_HOST names no server, and in CI no test may be skipped.');
            }
            TestCase::markTestSkipped('KNOWLEDGE_PG_HOST names no PostgreSQL server with pgvector.');
        }
        $password = (string) getenv('KNOWLEDGE_PG_PASSWORD');
        $name = 'kc_ai_test_' . bin2hex(random_bytes(6));
        self::pdo(host: $host, database: self::OWNER, user: self::OWNER, password: $password)->exec('CREATE DATABASE ' . $name);

        $owner = self::pdo(host: $host, database: $name, user: self::OWNER, password: $password);
        $owner->exec((string) file_get_contents(\dirname(__DIR__, 2) . '/resources/database/knowledge.sql'));
        $owner->exec(self::PREPARE_APPLICATION);

        return new self(host: $host, password: $password, name: $name, owner: $owner);
    }

    public function drop(): void
    {
        self::pdo(host: $this->host, database: self::OWNER, user: self::OWNER, password: $this->password)
            ->exec('DROP DATABASE ' . $this->name . ' WITH (FORCE)');
    }

    public function empty(): void
    {
        $this->owner->exec('TRUNCATE kc_ai_chunk, kc_ai_document, kc_ai_corpus_grant, kc_ai_corpus');
    }

    /** A connection of the library, by default as an application has it: a login role without rights of its own. */
    public function connect(string $login = self::APPLICATION, #[\SensitiveParameter] ?string $password = null): Connection
    {
        return (new ConnectionFactory())->createConnection(new ConnectionParams(
            driver: 'pdo_pgsql',
            host: $this->host,
            port: 5432,
            database: $this->name,
            username: $login,
            password: $password ?? $login,
        ));
    }

    /** A connection as the superuser, whom the library has to refuse. */
    public function connectAsOwner(): Connection
    {
        return $this->connect(self::OWNER, $this->password);
    }

    /** The login role of the application, without the library in between. */
    public function raw(): \PDO
    {
        return self::pdo(host: $this->host, database: $this->name, user: self::APPLICATION, password: self::APPLICATION);
    }

    public function anotherSession(): OtherSession
    {
        return new OtherSession(
            dsn: \sprintf('host=%s port=5432 dbname=%s user=%s password=%s', $this->host, $this->name, self::OWNER, $this->password),
            observer: $this->owner,
        );
    }

    /** The first column of the first row, read by the superuser. */
    public function value(string $sql): string|int|false|null
    {
        $statement = $this->owner->query($sql);
        \assert(false !== $statement);

        return $statement->fetchColumn();
    }

    private static function pdo(string $host, string $database, string $user, #[\SensitiveParameter] string $password): \PDO
    {
        return new \PDO(\sprintf('pgsql:host=%s;port=5432;dbname=%s', $host, $database), $user, $password, [
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
        ]);
    }
}
