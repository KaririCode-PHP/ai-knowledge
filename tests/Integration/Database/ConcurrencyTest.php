<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\Tests\Integration\Database;

use KaririCode\AI\Knowledge\Enum\CorpusPermission;
use KaririCode\AI\Knowledge\Enum\IngestionOutcome;
use KaririCode\AI\Knowledge\Enum\MaterializationRefusal;
use KaririCode\AI\Knowledge\Exception\KnowledgeStorageException;
use KaririCode\AI\Knowledge\Integration\Database\CorpusGrants;
use KaririCode\AI\Knowledge\Tests\Support\DatabaseTestCase;
use KaririCode\AI\Knowledge\Tests\Support\OtherSession;
use KaririCode\AI\Knowledge\Tests\Support\RequestContext;
use KaririCode\AI\Knowledge\Tests\Support\Samples;
use KaririCode\AI\Knowledge\ValueObject\Evidence;
use KaririCode\AI\Knowledge\ValueObject\PublishedRevision;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

/**
 * Two sessions at the same time, in both orders. In every test one of them has to wait for the other, and the test fails
 * when it does not.
 */
#[Group('fail-closed')]
final class ConcurrencyTest extends DatabaseTestCase
{
    private const string REVOKE = "DELETE FROM kc_ai_corpus_grant WHERE tenant_id = 'acme' AND actor_id = 'ana'";

    private const string WITHDRAW = <<<'SQL'
        UPDATE kc_ai_document SET source_ref = NULL, corpus_revision = NULL, source_revision = NULL, content_manifest = NULL,
            withdrawn_at = now() WHERE tenant_id = 'acme' AND document_id = 'invoice-42';
        DELETE FROM kc_ai_chunk WHERE tenant_id = 'acme' AND document_id = 'invoice-42'
        SQL;

    private const string REPLACE = <<<'SQL'
        DELETE FROM kc_ai_chunk WHERE tenant_id = 'acme' AND document_id = 'invoice-42';
        UPDATE kc_ai_document SET source_revision = 'r2' WHERE tenant_id = 'acme' AND document_id = 'invoice-42'
        SQL;

    private const string NEW_WITHDRAWN = "INSERT INTO kc_ai_document (tenant_id, corpus_id, document_id, withdrawn_at) VALUES ('acme', 'invoices', 'invoice-42', now())";

    /** The place of a grant and of a document in the queue in front of the row locks. */
    private const string GRANT_QUEUE = "hashtextextended(concat_ws(chr(31), 'grant', 'acme', 'invoices', 'ana', 'read'), 5900)";

    private const string WRITER_QUEUE = "hashtextextended(concat_ws(chr(31), 'grant', 'acme', 'invoices', 'ivo', 'write'), 5900)";

    private const string DOCUMENT_QUEUE = "hashtextextended(concat_ws(chr(31), 'document', 'acme', 'invoices', 'invoice-42'), 5900)";

    /** @return iterable<string, array{string, string}> */
    public static function changesInTheQueue(): iterable
    {
        yield 'a revocation' => [self::GRANT_QUEUE, self::REVOKE];
        yield 'a withdrawal' => [self::DOCUMENT_QUEUE, self::WITHDRAW];
        yield 'a new revision' => [self::DOCUMENT_QUEUE, self::REPLACE];
    }

    /** @return iterable<string, array{string}> */
    public static function changes(): iterable
    {
        yield 'a revocation' => [self::REVOKE];
        yield 'a withdrawal' => [self::WITHDRAW];
        yield 'a new revision' => [self::REPLACE];
    }

    #[Test]
    #[DataProvider('changes')]
    public function aChangeThatCameFirstIsSeen(string $change): void
    {
        $this->store();
        $hit = $this->hits()[0];
        $other = self::$database->anotherSession();
        $other->begin($change);
        $other->commitWhenSomebodyWaits();

        self::assertSame('Unavailable', $this->read($hit));
        $other->finish();
    }

    /** In a stricter level, PostgreSQL ends the reading transaction with an error instead. */
    #[Test]
    #[DataProvider('changes')]
    public function aChangeIsARefusalAlsoWhereTheServerHasAStricterIsolationLevel(string $change): void
    {
        $this->store();
        $hit = $this->hits()[0];
        $this->connection->executeStatement("SET default_transaction_isolation = 'serializable'");
        $other = self::$database->anotherSession();
        $other->begin($change);
        $other->commitWhenSomebodyWaits();

        self::assertSame('Unavailable', $this->read($hit));
        $other->finish();
    }

    #[Test]
    #[DataProvider('changes')]
    public function aChangeThatWasGivenUpIsNot(string $change): void
    {
        $this->store();
        $hit = $this->hits()[0];
        $other = self::$database->anotherSession();
        $other->begin($change);
        $other->rollBackWhenSomebodyWaits();

        self::assertSame('Invoice 42 is paid.', $this->read($hit));
        $other->finish();
    }

    #[Test]
    #[DataProvider('changes')]
    public function aChangeThatComesLaterWaitsUntilTheTextWasRead(string $change): void
    {
        $this->store();
        $hit = $this->hits()[0];
        $other = self::$database->anotherSession();
        // The clock is read when the text was read and before the locks are given back.
        $clock = static function () use ($other, $change): \DateTimeImmutable {
            $other->start($change);
            $other->mustWait();

            return new \DateTimeImmutable();
        };

        $evidence = $this->retrieval(clock: $clock)->materialize($hit->reference, 'question-1');

        self::assertInstanceOf(Evidence::class, $evidence);
        self::assertSame('Invoice 42 is paid.', $evidence->content);
        $other->finish();
        self::assertSame(MaterializationRefusal::Unavailable, $this->retrieval()->materialize($hit->reference, 'question-1'));
    }

    /**
     * PostgreSQL lets a new FOR SHARE join the ones that are there although a change waits for them. Without the queue,
     * readings that overlap would keep a revocation waiting for ever, and hand out the text all that time.
     */
    #[Test]
    #[DataProvider('changesInTheQueue')]
    public function aReadingThatComesLaterWaitsBehindAChange(string $queue, string $change): void
    {
        $this->store();
        $hit = $this->hits()[0];
        $reading = self::$database->anotherSession();
        $reading->begin("SELECT pg_advisory_xact_lock_shared({$queue})");
        $other = self::$database->anotherSession();
        $other->start("BEGIN; SELECT pg_advisory_xact_lock({$queue}); {$change}; COMMIT");
        $other->mustWait();
        $reading->commitWhenTwoWaitInLine();

        self::assertSame('Unavailable', $this->read($hit));
        $reading->finish();
        $other->finish();
    }

    /** The other half of the queue: these calls take a place in it, before they touch a row. */
    #[Test]
    public function theChangesOfTheLibraryWaitForTheReadingsBeforeThem(): void
    {
        $this->store();
        $changes = [
            [self::DOCUMENT_QUEUE, fn(): bool => IngestionOutcome::Stored === $this->ingestion()->ingest(
                corpus: Samples::corpus(),
                document: Samples::document(revision: 'r2'),
                chunks: Samples::text('Later.'),
                replaces: new PublishedRevision('1', 'r1'),
            )],
            [self::DOCUMENT_QUEUE, fn(): bool => IngestionOutcome::Withdrawn === $this->ingestion()->withdraw('invoices', 'invoice-42')],
            [self::GRANT_QUEUE, fn(): bool => $this->grants()->revoke('invoices', 'ana', CorpusPermission::Read)],
        ];

        foreach ($changes as [$queue, $change]) {
            $reading = self::$database->anotherSession();
            $reading->begin("SELECT pg_advisory_xact_lock_shared({$queue})");
            $reading->commitWhenSomebodyWaits();

            self::assertTrue($change());
            $reading->finish();
        }
    }

    /** The time would tell a stranger that the document is there. */
    #[Test]
    public function aStrangerDoesNotWaitForADocument(): void
    {
        $this->store();
        $hit = $this->hits()[0];
        $other = self::$database->anotherSession();
        $other->begin('SELECT pg_advisory_xact_lock(' . self::DOCUMENT_QUEUE . ')');

        self::assertSame('Unavailable', $this->read($hit, RequestContext::of('eva', 'acme')));
        $other->start('ROLLBACK');
        $other->finish();
    }

    /** @return iterable<string, array{\Closure(CorpusGrants): bool}> */
    public static function changesOfOtherRights(): iterable
    {
        yield 'another right of the same actor ends' => [static fn(CorpusGrants $grants): bool => $grants->revoke('invoices', 'ana', CorpusPermission::Write)];
        yield 'the same right is given again' => [static fn(CorpusGrants $grants): bool => $grants->allow('invoices', 'ana', CorpusPermission::Read)];
        yield 'another actor loses the right' => [static fn(CorpusGrants $grants): bool => $grants->revoke('invoices', 'eva', CorpusPermission::Read)];
    }

    /**
     * Otherwise an account that reads and writes would keep one right for as long as it uses the other.
     *
     * @param \Closure(CorpusGrants): bool $change
     */
    #[Test]
    #[DataProvider('changesOfOtherRights')]
    public function aReadingHoldsBackNothingButTheEndOfItsRight(\Closure $change): void
    {
        $this->store();
        $hit = $this->hits()[0];
        $grants = new CorpusGrants(self::$database->connect(), RequestContext::of('root', 'acme'));
        $done = false;
        // The clock is read when the text was read and before the locks are given back.
        $clock = static function () use ($grants, $change, &$done): \DateTimeImmutable {
            $done = $change($grants);

            return new \DateTimeImmutable();
        };

        self::assertInstanceOf(Evidence::class, $this->retrieval(clock: $clock)->materialize($hit->reference, 'question-1'));
        self::assertTrue($done);
    }

    /** Jobs that follow one another do not keep a revocation of the right to write waiting. */
    #[Test]
    public function aJobThatComesLaterWaitsBehindARevocation(): void
    {
        $this->store();
        $job = self::$database->anotherSession();
        $job->begin('SELECT pg_advisory_xact_lock_shared(' . self::WRITER_QUEUE . ')');
        $other = self::$database->anotherSession();
        $other->start('BEGIN; SELECT pg_advisory_xact_lock(' . self::WRITER_QUEUE . "); DELETE FROM kc_ai_corpus_grant WHERE actor_id = 'ivo'; COMMIT");
        $other->mustWait();
        $job->commitWhenTwoWaitInLine();

        self::assertSame(IngestionOutcome::Denied, $this->ingestion()->withdraw('invoices', 'invoice-42'));
        $job->finish();
        $other->finish();
    }

    #[Test]
    public function twoReadersDoNotWaitForEachOther(): void
    {
        $this->store();
        $hit = $this->hits()[0];
        $second = self::$database->connect();
        $second->executeStatement("SET lock_timeout = '1ms'");
        $clock = function () use ($hit, $second): \DateTimeImmutable {
            $first = $this->connection;
            $this->connection = $second;
            self::assertSame('Invoice 42 is paid.', $this->read($hit));
            $this->connection = $first;

            return new \DateTimeImmutable();
        };

        self::assertInstanceOf(Evidence::class, $this->retrieval(clock: $clock)->materialize($hit->reference, 'question-1'));
    }

    #[Test]
    public function aRevocationOfTheLibraryWaitsForAReader(): void
    {
        $this->store();
        $other = self::$database->anotherSession();
        $other->begin("SELECT 1 FROM kc_ai_corpus_grant WHERE tenant_id = 'acme' AND actor_id = 'ana' FOR SHARE");
        $other->commitWhenSomebodyWaits();

        self::assertTrue($this->grants()->revoke('invoices', 'ana', CorpusPermission::Read));
        $other->finish();
    }

    #[Test]
    public function aWithdrawalOfTheLibraryWaitsForAReader(): void
    {
        $this->store();
        $other = self::$database->anotherSession();
        $other->begin("SELECT 1 FROM kc_ai_document WHERE tenant_id = 'acme' AND document_id = 'invoice-42' FOR SHARE");
        $other->commitWhenSomebodyWaits();

        self::assertSame(IngestionOutcome::Withdrawn, $this->ingestion()->withdraw('invoices', 'invoice-42'));
        $other->finish();
    }

    #[Test]
    public function theSecondOfTwoJobsWithNewRevisionsIsTooLate(): void
    {
        $this->store();
        $other = self::$database->anotherSession();
        $other->begin(self::REPLACE);
        $other->commitWhenSomebodyWaits();

        self::assertSame(IngestionOutcome::Conflict, $this->ingestion()->ingest(
            corpus: Samples::corpus(),
            document: Samples::document(revision: 'r3'),
            chunks: Samples::text('Later.'),
            replaces: new PublishedRevision('1', 'r1'),
        ));
        $other->finish();
        self::assertSame('r2', $this->ingestion()->published('invoices', 'invoice-42')?->sourceRevision);
    }

    #[Test]
    public function twoJobsThatStoreTheSameTextAgree(): void
    {
        $other = $this->sessionThatStoresTheInvoice();

        self::assertSame(IngestionOutcome::Replayed, $this->ingestion()->ingest(Samples::corpus(), Samples::document(), Samples::text()));
        $other->finish();
    }

    #[Test]
    public function twoJobsThatStoreDifferentTextsDoNot(): void
    {
        $other = $this->sessionThatStoresTheInvoice();

        self::assertSame(IngestionOutcome::Conflict, $this->ingestion()->ingest(Samples::corpus(), Samples::document(), Samples::text('Other.')));
        $other->finish();
        self::assertSame('Invoice 42 is paid.', $this->read($this->hits()[0]));
    }

    #[Test]
    public function twoFirstDocumentsDoNotFixTwoSpaces(): void
    {
        $other = $this->sessionThatStoresTheInvoice();
        $space = Samples::space(revision: '2');

        self::assertSame(IngestionOutcome::IncompatibleSpace, $this->ingestion()->ingest(
            corpus: Samples::corpus(space: $space),
            document: Samples::document(id: 'invoice-43'),
            chunks: Samples::text(vector: Samples::vector([0, 0, 0], $space)),
        ));
        $other->finish();
        self::assertSame(['invoice-42/body'], $this->found());
    }

    #[Test]
    public function aNewRevisionOfADocumentDoesNotFixASecondSpaceEither(): void
    {
        $this->store();
        $other = self::$database->anotherSession();
        $other->begin("INSERT INTO kc_ai_corpus VALUES ('acme', 'invoices', '2', 'synthetic', '1', 3)");
        $other->commitWhenSomebodyWaits();
        $space = Samples::space(revision: '2');

        self::assertSame(IngestionOutcome::IncompatibleSpace, $this->ingestion()->ingest(
            corpus: Samples::corpus(revision: '2', space: $space),
            document: Samples::document(revision: 'r2'),
            chunks: Samples::text(vector: Samples::vector([0, 0, 0], $space)),
            replaces: new PublishedRevision('1', 'r1'),
        ));
        $other->finish();
        self::assertSame('Invoice 42 is paid.', $this->read($this->hits()[0]));
    }

    #[Test]
    public function aWithdrawalWinsAgainstAJobThatStoresTheDocumentAtTheSameTime(): void
    {
        $other = self::$database->anotherSession();
        $other->begin(self::NEW_WITHDRAWN);
        $other->commitWhenSomebodyWaits();

        self::assertSame(IngestionOutcome::Withdrawn, $this->ingestion()->ingest(Samples::corpus(), Samples::document(), Samples::text()));
        $other->finish();
        // The job was refused, so the corpus revision that it began is not there either.
        self::assertSame(0, self::$database->value('SELECT count(*) FROM kc_ai_corpus'));
    }

    #[Test]
    public function aWithdrawalWaitsForAJobThatStoresTheDocumentAndWins(): void
    {
        $other = $this->sessionThatStoresTheInvoice();

        self::assertSame(IngestionOutcome::Withdrawn, $this->ingestion()->withdraw('invoices', 'invoice-42'));
        $other->finish();
        self::assertSame([], $this->found());
        self::assertSame(0, self::$database->value('SELECT count(*) FROM kc_ai_chunk'));
        self::assertNull($this->ingestion()->published('invoices', 'invoice-42'));
        self::assertSame(IngestionOutcome::Withdrawn, $this->ingestion()->ingest(Samples::corpus(), Samples::document(), Samples::text()));
    }

    #[Test]
    public function aRightToWriteHoldsUntilTheJobIsDone(): void
    {
        $other = self::$database->anotherSession();
        $other->begin("DELETE FROM kc_ai_corpus_grant WHERE tenant_id = 'acme' AND actor_id = 'ivo'");
        $other->commitWhenSomebodyWaits();

        self::assertSame(IngestionOutcome::Denied, $this->ingestion()->ingest(Samples::corpus(), Samples::document(), Samples::text()));
        $other->finish();
    }

    /** The library waits for five seconds, and so does this test. */
    #[Test]
    public function aLockThatNobodyGivesBackIsAFailure(): void
    {
        $this->store();
        $hit = $this->hits()[0];
        $other = self::$database->anotherSession();
        $other->begin(self::REVOKE);

        try {
            $this->read($hit);
            self::fail('The text was handed out.');
        } catch (KnowledgeStorageException $failure) {
            self::assertSame('55P03', $failure->sqlState);
        }
        $other->start('ROLLBACK');
        $other->finish();
    }

    /**
     * The process of a reading stands still while it holds the right. The server ends that session after ten seconds. No other
     * call would wait for so long, but the revocation does, and the text is not handed out. This test takes the ten seconds.
     */
    #[Test]
    public function aReadingThatHangsDoesNotHoldBackTheEndOfItsRight(): void
    {
        $this->store();
        $hit = $this->hits()[0];
        $reading = $this->connection;
        $revoked = false;
        $clock = function () use ($reading, &$revoked): \DateTimeImmutable {
            $this->connection = self::$database->connect();
            $revoked = $this->grants()->revoke('invoices', 'ana', CorpusPermission::Read);
            $this->connection = $reading;

            return new \DateTimeImmutable();
        };

        try {
            $this->retrieval(clock: $clock)->materialize($hit->reference, 'question-1');
            self::fail('The text was handed out.');
        } catch (KnowledgeStorageException) {
            self::assertTrue($revoked);
        }
        self::assertSame(0, self::$database->value("SELECT count(*) FROM kc_ai_corpus_grant WHERE tenant_id = 'acme' AND actor_id = 'ana'"));
    }

    /** What the library stores for the invoice 42, stored by a session that commits when somebody waits for it. */
    private function sessionThatStoresTheInvoice(): OtherSession
    {
        $this->store();
        self::$database->owner->exec(<<<'SQL'
            DROP TABLE IF EXISTS saved_corpus, saved_document, saved_chunk;
            CREATE TABLE saved_corpus AS TABLE kc_ai_corpus;
            CREATE TABLE saved_document AS TABLE kc_ai_document;
            CREATE TABLE saved_chunk AS TABLE kc_ai_chunk;
            TRUNCATE kc_ai_chunk, kc_ai_document, kc_ai_corpus;
            SQL);
        $other = self::$database->anotherSession();
        $other->begin(<<<'SQL'
            INSERT INTO kc_ai_corpus TABLE saved_corpus;
            INSERT INTO kc_ai_document TABLE saved_document;
            INSERT INTO kc_ai_chunk TABLE saved_chunk
            SQL);
        $other->commitWhenSomebodyWaits();

        return $other;
    }
}
