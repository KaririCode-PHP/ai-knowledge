<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\Tests\Integration\Database;

use KaririCode\AI\Knowledge\Enum\IngestionOutcome;
use KaririCode\AI\Knowledge\Enum\RetrievalRefusal;
use KaririCode\AI\Knowledge\Exception\KnowledgeStorageException;
use KaririCode\AI\Knowledge\Tests\Support\DatabaseTestCase;
use KaririCode\AI\Knowledge\Tests\Support\RequestContext;
use KaririCode\AI\Knowledge\Tests\Support\Samples;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

/** A pool gives the connection of one request to the next. */
#[Group('fail-closed')]
final class ConnectionReuseTest extends DatabaseTestCase
{
    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->connection->executeStatement("SET statement_timeout = '47s'");
        $this->connection->executeStatement("SET lock_timeout = '11s'");
        $this->connection->executeStatement("SET idle_in_transaction_session_timeout = '13s'");
    }

    #[Test]
    public function nothingOfACallStaysOnTheConnection(): void
    {
        $this->assertClean();

        $this->store();
        $this->assertClean();

        self::assertSame(['invoice-42/body'], $this->found());
        $this->assertClean();

        self::assertSame('Invoice 42 is paid.', $this->read($this->hits()[0]));
        $this->assertClean();
    }

    #[Test]
    public function nothingStaysAfterARefusalOrAFailure(): void
    {
        self::assertSame(
            RetrievalRefusal::UnknownCorpus,
            $this->retrieval()->search(Samples::corpus(), Samples::vector([0, 0, 0]), Samples::budget(milliseconds: 5)),
        );
        $this->assertClean();

        self::$database->owner->exec('ALTER TABLE kc_ai_chunk ADD CONSTRAINT nothing CHECK (false)');
        try {
            $this->ingestion()->ingest(Samples::corpus(), Samples::document(), Samples::text());
            self::fail('The chunk was stored.');
        } catch (KnowledgeStorageException) {
            $this->assertClean();
        } finally {
            self::$database->owner->exec('ALTER TABLE kc_ai_chunk DROP CONSTRAINT nothing');
        }
        $this->store();
    }

    #[Test]
    public function twoTenantsTakeTurnsOnOneConnection(): void
    {
        $this->store();
        $this->store(tenantId: 'globex', chunks: Samples::text('Invoice of globex.'));
        $acme = RequestContext::of('ana', 'acme');
        $globex = RequestContext::of('ana', 'globex');

        for ($turn = 0; $turn < 3; ++$turn) {
            self::assertSame('Invoice 42 is paid.', $this->read($this->hits($acme)[0], $acme));
            self::assertSame('Invoice of globex.', $this->read($this->hits($globex)[0], $globex));
            self::assertSame(IngestionOutcome::Replayed, $this->ingestion()->ingest(Samples::corpus(), Samples::document(), Samples::text()));
            self::assertSame(RetrievalRefusal::Denied, $this->retrieval(RequestContext::signedOut())
                ->search(Samples::corpus(), Samples::vector([0, 0, 0]), Samples::budget()));
        }
    }

    private function assertClean(): void
    {
        self::assertSame(
            ['role' => 'kc_ai_test_app', 'tenant' => '', 'actor' => '', 'statement' => '47s', 'lock' => '11s', 'idle' => '13s'],
            $this->connection->executeQuery(<<<'SQL'
                SELECT current_user AS role,
                       COALESCE(current_setting('app.tenant_id', true), '') AS tenant,
                       COALESCE(current_setting('app.actor_id', true), '') AS actor,
                       current_setting('statement_timeout') AS statement,
                       current_setting('lock_timeout') AS lock,
                       current_setting('idle_in_transaction_session_timeout') AS idle
                SQL)->fetchAssociative(),
        );
        self::assertFalse($this->connection->isTransactionActive());
    }
}
