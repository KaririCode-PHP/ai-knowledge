<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\Tests\Integration\Database;

use KaririCode\AI\Knowledge\Enum\CorpusPermission;
use KaririCode\AI\Knowledge\Exception\CorruptStorageException;
use KaririCode\AI\Knowledge\Exception\KnowledgeStorageException;
use KaririCode\AI\Knowledge\Exception\UnusableConnectionException;
use KaririCode\AI\Knowledge\Integration\Database\CorpusGrants;
use KaririCode\AI\Knowledge\Integration\Database\PgVectorIngestion;
use KaririCode\AI\Knowledge\Integration\Database\PgVectorRetrieval;
use KaririCode\AI\Knowledge\Tests\Support\DatabaseTestCase;
use KaririCode\AI\Knowledge\Tests\Support\RequestContext;
use KaririCode\AI\Knowledge\Tests\Support\Samples;
use KaririCode\Database\Contract\Connection;
use KaririCode\Database\Core\Connection\ConnectionFactory;
use KaririCode\Database\ValueObject\ConnectionParams;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

/** Set-ups on which the access rules would not hold. The library reads nothing there. */
#[Group('fail-closed')]
final class GuardTest extends DatabaseTestCase
{
    #[Test]
    public function anotherDatabaseIsRefused(): void
    {
        $connection = (new ConnectionFactory())->createConnection(new ConnectionParams(driver: 'pdo_sqlite', database: ':memory:'));

        $this->assertRefused(UnusableConnectionException::notPostgreSql(), $connection);
    }

    #[Test]
    public function anOpenTransactionIsRefused(): void
    {
        $this->connection->beginTransaction();

        $this->assertRefused(UnusableConnectionException::openTransaction(), $this->connection);

        self::assertTrue($this->connection->isTransactionActive());
        $this->connection->rollBack();
        self::assertSame([], $this->hitsOfAnEmptyCorpus());
    }

    /** @return iterable<string, array{string, string}> */
    public static function missingRules(): iterable
    {
        foreach (['kc_ai_corpus', 'kc_ai_corpus_grant', 'kc_ai_document', 'kc_ai_chunk'] as $table) {
            yield $table . ' without row security' => ["ALTER TABLE $table DISABLE ROW LEVEL SECURITY", "ALTER TABLE $table ENABLE ROW LEVEL SECURITY"];
            yield $table . ' without rules for its owner' => ["ALTER TABLE $table NO FORCE ROW LEVEL SECURITY", "ALTER TABLE $table FORCE ROW LEVEL SECURITY"];
            yield 'no ' . $table => ["ALTER TABLE $table RENAME TO elsewhere", "ALTER TABLE elsewhere RENAME TO $table"];
        }
    }

    #[Test]
    #[DataProvider('missingRules')]
    public function aTableWithoutItsRulesIsRefused(string $break, string $repair): void
    {
        self::$database->owner->exec($break);
        try {
            $this->assertRefused(UnusableConnectionException::rulesAreOff(), $this->connection);
        } finally {
            self::$database->owner->exec($repair);
        }
        self::assertSame([], $this->hitsOfAnEmptyCorpus());
    }

    #[Test]
    public function aSuperuserIsRefused(): void
    {
        $this->assertRefused(UnusableConnectionException::roleIsAboveTheRules(), self::$database->connectAsOwner());
    }

    /** @return iterable<string, array{list<string>}> */
    public static function loginsAboveTheRules(): iterable
    {
        yield 'a login with BYPASSRLS' => [['ALTER ROLE %1$s BYPASSRLS']];
        yield 'a login that owns a table' => [['ALTER TABLE kc_ai_chunk OWNER TO %1$s']];
        yield 'a login that may take on the role of the owner' => [[
            'CREATE ROLE %1$s_other NOLOGIN',
            'ALTER TABLE kc_ai_chunk OWNER TO %1$s_other',
            'GRANT %1$s_other TO %1$s WITH INHERIT FALSE, SET TRUE',
        ]];
        yield 'a login that may take on a role with BYPASSRLS, through another one' => [[
            'CREATE ROLE %1$s_other NOLOGIN',
            'CREATE ROLE %1$s_third NOLOGIN BYPASSRLS',
            'GRANT %1$s_third TO %1$s_other',
            'GRANT %1$s_other TO %1$s',
        ]];
    }

    /** @param list<string> $statements */
    #[Test]
    #[DataProvider('loginsAboveTheRules')]
    public function aLoginThatCouldGetAroundTheRulesIsRefused(array $statements): void
    {
        $login = self::$database->name . '_login';
        $this->createLogin($login);
        try {
            self::assertSame([], $this->hitsOfAnEmptyCorpus(self::$database->connect($login)));
            foreach ($statements as $statement) {
                self::$database->owner->exec(\sprintf($statement, $login));
            }

            $this->assertRefused(UnusableConnectionException::roleIsAboveTheRules(), self::$database->connect($login));
        } finally {
            self::$database->owner->exec('ALTER TABLE kc_ai_chunk OWNER TO postgres');
            self::$database->owner->exec('DROP OWNED BY ' . $login);
            foreach (['', '_other', '_third'] as $suffix) {
                self::$database->owner->exec('DROP ROLE IF EXISTS ' . $login . $suffix);
            }
        }
    }

    #[Test]
    public function aLoginWithoutTheRoleIsToldWhichOneIsMissing(): void
    {
        $login = self::$database->name . '_login';
        self::$database->owner->exec(\sprintf("CREATE ROLE %s LOGIN PASSWORD '%s'", $login, $login));
        try {
            $connection = self::$database->connect($login);
            foreach ($this->calls($connection) as $role => $call) {
                self::assertEquals(UnusableConnectionException::roleNotGranted($role), $this->failure($call));
            }
        } finally {
            self::$database->owner->exec('DROP ROLE ' . $login);
        }
    }

    #[Test]
    public function aVectorThatTheDatabaseChangesIsNotStored(): void
    {
        self::$database->owner->exec(<<<'SQL'
            CREATE FUNCTION change_vector() RETURNS trigger LANGUAGE plpgsql AS 'BEGIN NEW.embedding = ''[1,0,0]''; RETURN NEW; END';
            CREATE TRIGGER change_vector BEFORE INSERT ON kc_ai_chunk FOR EACH ROW EXECUTE FUNCTION change_vector();
            SQL);
        try {
            $failure = $this->failure(fn() => $this->ingestion()->ingest(Samples::corpus(), Samples::document(), Samples::text()));
        } finally {
            self::$database->owner->exec('DROP FUNCTION change_vector() CASCADE');
        }

        self::assertEquals(CorruptStorageException::changedVector(), $failure);
        self::assertSame(0, self::$database->value('SELECT count(*) FROM kc_ai_corpus'));
    }

    #[Test]
    public function aQuestionThatTheDatabaseChangesFindsNothing(): void
    {
        self::$database->owner->exec(<<<'SQL'
            ALTER FUNCTION vector_send(vector) RENAME TO vector_send_of_pgvector;
            CREATE FUNCTION vector_send(vector) RETURNS bytea LANGUAGE sql AS 'SELECT vector_send_of_pgvector(''[1,0,0]'')';
            SQL);
        try {
            $failure = $this->failure(fn() => $this->hitsOfAnEmptyCorpus());
        } finally {
            self::$database->owner->exec('DROP FUNCTION vector_send(vector); ALTER FUNCTION vector_send_of_pgvector(vector) RENAME TO vector_send');
        }

        self::assertEquals(CorruptStorageException::changedVector(), $failure);
    }

    #[Test]
    public function aFailureOfTheDatabaseSaysItsCodeAndNothingElse(): void
    {
        self::$database->owner->exec("ALTER TABLE kc_ai_chunk ADD CONSTRAINT no_secrets CHECK (content !~ 'secret')");
        try {
            $failure = $this->failure(fn() => $this->ingestion()->ingest(Samples::corpus(), Samples::document(), Samples::text('A secret text.')));
        } finally {
            self::$database->owner->exec('ALTER TABLE kc_ai_chunk DROP CONSTRAINT no_secrets');
        }

        self::assertInstanceOf(KnowledgeStorageException::class, $failure);
        self::assertSame('23514', $failure->sqlState);
        // PostgreSQL quotes the whole row, with the text and the vector.
        self::assertStringNotContainsString('secret', (string) $failure);
        self::assertNull($failure->getPrevious());
        self::assertSame(0, self::$database->value('SELECT count(*) FROM kc_ai_corpus'));
    }

    /** So it is when libpq says in another language than English that the line broke. */
    #[Test]
    public function aFailureForWhichTheServerSentNoCodeHasNone(): void
    {
        self::$database->owner->exec(<<<'SQL'
            CREATE FUNCTION no_code() RETURNS trigger LANGUAGE plpgsql AS 'BEGIN RAISE EXCEPTION USING ERRCODE = ''HY000''; END';
            CREATE TRIGGER no_code BEFORE INSERT ON kc_ai_chunk FOR EACH ROW EXECUTE FUNCTION no_code();
            SQL);
        try {
            $failure = $this->failure(fn() => $this->ingestion()->ingest(Samples::corpus(), Samples::document(), Samples::text()));
        } finally {
            self::$database->owner->exec('DROP FUNCTION no_code() CASCADE');
        }

        self::assertInstanceOf(KnowledgeStorageException::class, $failure);
        self::assertNull($failure->sqlState);
    }

    #[Test]
    public function aLostConnectionIsAFailureToo(): void
    {
        self::assertSame([], $this->hitsOfAnEmptyCorpus());
        self::$database->owner->exec("SELECT pg_terminate_backend(pid) FROM pg_stat_activity WHERE usename = 'kc_ai_test_app' AND datname = current_database()");

        foreach ($this->calls($this->connection) as $call) {
            $failure = $this->failure($call);
            self::assertInstanceOf(KnowledgeStorageException::class, $failure);
            self::assertNull($failure->sqlState);
        }
    }

    private function assertRefused(UnusableConnectionException $expected, Connection $connection): void
    {
        foreach ($this->calls($connection) as $call) {
            self::assertEquals($expected, $this->failure($call));
        }
    }

    /** @return iterable<string, \Closure(): mixed> one call for each role, by the name of the role */
    private function calls(Connection $connection): iterable
    {
        yield 'kc_ai_knowledge_reader' => static fn(): mixed => (new PgVectorRetrieval($connection, RequestContext::of('ana', 'acme')))
            ->search(Samples::corpus(), Samples::vector([0, 0, 0]), Samples::budget());
        yield 'kc_ai_knowledge_writer' => static fn(): mixed => (new PgVectorIngestion($connection, RequestContext::of('ivo', 'acme')))
            ->ingest(Samples::corpus(), Samples::document(), Samples::text());
        yield 'kc_ai_knowledge_grantor' => static fn(): mixed => (new CorpusGrants($connection, RequestContext::of('root', 'acme')))
            ->allow('invoices', 'eva', CorpusPermission::Read);
    }

    /** @param \Closure(): mixed $call */
    private function failure(\Closure $call): \Throwable
    {
        try {
            $call();
        } catch (\Throwable $failure) {
            return $failure;
        }

        self::fail('The call was not refused.');
    }

    /** @return list<mixed> what a search gives on a connection that is fine */
    private function hitsOfAnEmptyCorpus(?Connection $connection = null): array
    {
        self::$database->owner->exec("INSERT INTO kc_ai_corpus VALUES ('acme', 'invoices', '1', 'synthetic', '1', 3) ON CONFLICT DO NOTHING");
        $hits = (new PgVectorRetrieval($connection ?? $this->connection, RequestContext::of('ana', 'acme')))
            ->search(Samples::corpus(), Samples::vector([0, 0, 0]), Samples::budget());
        self::assertIsArray($hits);

        return $hits;
    }

    private function createLogin(string $login): void
    {
        self::$database->owner->exec(\sprintf("CREATE ROLE %s LOGIN PASSWORD '%s'", $login, $login));
        foreach (['reader', 'writer', 'grantor'] as $role) {
            self::$database->owner->exec(\sprintf('GRANT kc_ai_knowledge_%s TO %s WITH INHERIT FALSE, SET TRUE', $role, $login));
        }
    }
}
