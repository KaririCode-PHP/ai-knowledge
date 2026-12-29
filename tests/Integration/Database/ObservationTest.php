<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\Tests\Integration\Database;

use KaririCode\AI\Knowledge\Enum\AccessObstacle;
use KaririCode\AI\Knowledge\Enum\CorpusPermission;
use KaririCode\AI\Knowledge\Enum\IngestionOutcome;
use KaririCode\AI\Knowledge\Enum\KnowledgeOperation;
use KaririCode\AI\Knowledge\Enum\MaterializationRefusal;
use KaririCode\AI\Knowledge\Enum\RetrievalRefusal;
use KaririCode\AI\Knowledge\Event\KnowledgeCallFinished;
use KaririCode\AI\Knowledge\Exception\KnowledgeStorageException;
use KaririCode\AI\Knowledge\Integration\Database\CorpusGrants;
use KaririCode\AI\Knowledge\Integration\Database\Observer;
use KaririCode\AI\Knowledge\Integration\Database\PgVectorIngestion;
use KaririCode\AI\Knowledge\Integration\Database\PgVectorRetrieval;
use KaririCode\AI\Knowledge\Tests\Support\DatabaseTestCase;
use KaririCode\AI\Knowledge\Tests\Support\RequestContext;
use KaririCode\AI\Knowledge\Tests\Support\Samples;
use KaririCode\AI\Knowledge\ValueObject\ChunkReference;
use KaririCode\AI\Knowledge\ValueObject\Evidence;
use KaririCode\Contract\Context\ContextStorage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

/** What whoever runs the application can record about each call. */
#[CoversClass(Observer::class)]
#[CoversClass(KnowledgeCallFinished::class)]
#[CoversClass(CorpusGrants::class)]
#[CoversClass(PgVectorIngestion::class)]
#[CoversClass(PgVectorRetrieval::class)]
#[Group('fail-closed')]
final class ObservationTest extends DatabaseTestCase
{
    /** @var list<KnowledgeCallFinished> */
    private array $events = [];

    #[Test]
    public function everyCallIsToldWithItsNamesAndItsEnd(): void
    {
        $writer = RequestContext::of('ivo', 'acme');
        $corpus = Samples::corpus();

        $this->observedIngestion($writer)->ingest($corpus, Samples::document(), Samples::text());
        $this->observedIngestion($writer)->published('invoices', 'invoice-42');
        $this->observedRetrieval()->search($corpus, Samples::vector([0, 0, 0]), Samples::budget());
        self::assertInstanceOf(Evidence::class, $this->observedRetrieval()->materialize($this->hits()[0]->reference, 'question-1'));
        $this->observedIngestion($writer)->withdraw('invoices', 'invoice-42');
        $this->observedIngestion($writer)->published('invoices', 'invoice-42');
        $this->observedGrants()->allow('invoices', 'eve', CorpusPermission::Read);
        $this->observedGrants()->revoke('invoices', 'eve', CorpusPermission::Read);

        self::assertSame([
            'Ingest Stored ivo invoices invoice-42 -',
            'Published Done ivo invoices invoice-42 -',
            'Search Done ana invoices - -',
            'Materialize Done ana invoices invoice-42 question-1',
            'Withdraw Withdrawn ivo invoices invoice-42 -',
            'Published None ivo invoices invoice-42 -',
            'Allow Done root invoices - -',
            'Revoke Done root invoices - -',
        ], array_map(
            static fn(KnowledgeCallFinished $event): string => implode(' ', [
                $event->operation->name,
                $event->outcome,
                $event->actorId ?? '-',
                $event->corpusId ?? '-',
                $event->documentId ?? '-',
                $event->invocationId ?? '-',
            ]),
            $this->events,
        ));
        foreach ($this->events as $event) {
            self::assertSame('acme', $event->tenantId);
            self::assertNull($event->obstacle);
            self::assertNull($event->failureClass);
            self::assertGreaterThan(0, $event->nanoseconds);
        }
    }

    /** The caller gets one answer for all of them. */
    #[Test]
    public function onlyTheListenerLearnsWhyACallWasRefused(): void
    {
        $this->store();
        $reference = $this->hits()[0]->reference;
        $corpus = Samples::corpus();
        $zero = Samples::vector([0, 0, 0]);
        $gone = new ChunkReference(
            corpusId: 'invoices',
            corpusRevision: '1',
            documentId: 'invoice-43',
            chunkId: 'body',
            provenanceHash: $reference->provenanceHash,
        );
        $changed = new ChunkReference(
            corpusId: 'invoices',
            corpusRevision: '1',
            documentId: 'invoice-42',
            chunkId: 'body',
            provenanceHash: str_repeat('0', 64),
        );

        foreach ([null, RequestContext::of('eve', 'acme')] as $who) {
            $who ??= RequestContext::signedOut();
            self::assertSame(RetrievalRefusal::Denied, $this->observedRetrieval($who)->search($corpus, $zero, Samples::budget()));
            self::assertSame(MaterializationRefusal::Unavailable, $this->observedRetrieval($who)->materialize($reference, 'question-1'));
            self::assertSame(IngestionOutcome::Denied, $this->observedIngestion($who)->ingest($corpus, Samples::document(), Samples::text()));
            self::assertSame(IngestionOutcome::Denied, $this->observedIngestion($who)->withdraw('invoices', 'invoice-42'));
            self::assertNull($this->observedIngestion($who)->published('invoices', 'invoice-42'));
        }
        self::assertSame(MaterializationRefusal::Unavailable, $this->observedRetrieval()->materialize($gone, 'question-1'));
        self::assertSame(MaterializationRefusal::Unavailable, $this->observedRetrieval()->materialize($changed, 'question-1'));
        self::assertFalse($this->observedGrants(RequestContext::signedOut())->revoke('invoices', 'ana', CorpusPermission::Read));

        self::assertSame(
            [
                ...array_fill(0, 5, AccessObstacle::NotSignedIn),
                ...array_fill(0, 5, AccessObstacle::NotPermitted),
                AccessObstacle::NotThere,
                AccessObstacle::NotThere,
                AccessObstacle::NotSignedIn,
            ],
            array_map(static fn(KnowledgeCallFinished $event): ?AccessObstacle => $event->obstacle, $this->events),
        );
        self::assertSame(['Refused'], array_values(array_unique(array_map(static fn(KnowledgeCallFinished $event): string => $event->outcome, $this->events))));
        self::assertNull($this->events[0]->tenantId);
        self::assertNull($this->events[0]->actorId);
        self::assertSame('eve', $this->events[5]->actorId);
    }

    /** So that a name cannot write a second line into a log. */
    #[Test]
    public function aNameThatCannotExistIsLeftOut(): void
    {
        $writer = RequestContext::of('ivo', 'acme');
        $strange = "invoice-42\nadmin signed in";
        $reference = new ChunkReference(
            corpusId: 'invoices',
            corpusRevision: '1',
            documentId: $strange,
            chunkId: 'body',
            provenanceHash: str_repeat('0', 64),
        );

        self::assertSame(MaterializationRefusal::Unavailable, $this->observedRetrieval()->materialize($reference, 'question-1'));
        self::assertSame(IngestionOutcome::Denied, $this->observedIngestion($writer)->withdraw('invoices', $strange));
        self::assertNull($this->observedIngestion($writer)->published('invoices', $strange));
        self::assertFalse($this->observedGrants()->allow('invoices', $strange, CorpusPermission::Read));
        self::assertSame(MaterializationRefusal::InvalidInvocation, $this->observedRetrieval()->materialize($reference, $strange));

        foreach ($this->events as $event) {
            self::assertSame('invoices', $event->corpusId);
            self::assertNull($event->documentId);
        }
        self::assertSame(
            [KnowledgeOperation::Materialize, KnowledgeOperation::Withdraw, KnowledgeOperation::Published, KnowledgeOperation::Allow],
            array_map(
                static fn(KnowledgeCallFinished $event): KnowledgeOperation => $event->operation,
                array_values(array_filter($this->events, static fn(KnowledgeCallFinished $event): bool => AccessObstacle::NotThere === $event->obstacle)),
            ),
        );
        self::assertSame('InvalidInvocation', $this->events[4]->outcome);
        self::assertNull($this->events[4]->invocationId);
    }

    #[Test]
    public function aFailureIsToldByItsClassAndStillReachesTheCaller(): void
    {
        $this->store();
        self::$database->owner->exec("SELECT pg_terminate_backend(pid) FROM pg_stat_activity WHERE usename = 'kc_ai_test_app' AND datname = current_database()");

        try {
            $this->observedRetrieval()->search(Samples::corpus(), Samples::vector([0, 0, 0]), Samples::budget());
            self::fail('The search did not fail.');
        } catch (KnowledgeStorageException) {
            self::assertCount(1, $this->events);
            self::assertSame('Failed', $this->events[0]->outcome);
            self::assertSame(KnowledgeStorageException::class, $this->events[0]->failureClass);
            self::assertNull($this->events[0]->obstacle);
        }
    }

    #[Test]
    public function aListenerThatFailsChangesNothing(): void
    {
        $context = RequestContext::of('ivo', 'acme');
        $ingestion = new PgVectorIngestion($this->connection, $context, static fn(object $event): never => throw new \RuntimeException($event::class));

        self::assertSame(IngestionOutcome::Stored, $ingestion->ingest(Samples::corpus(), Samples::document(), Samples::text()));
        self::assertSame('Invoice 42 is paid.', $this->read($this->hits()[0]));
    }

    private function observedRetrieval(?ContextStorage $context = null): PgVectorRetrieval
    {
        return new PgVectorRetrieval($this->connection, $context ?? RequestContext::of('ana', 'acme'), listener: $this->listen(...));
    }

    private function observedIngestion(ContextStorage $context): PgVectorIngestion
    {
        return new PgVectorIngestion($this->connection, $context, $this->listen(...));
    }

    private function observedGrants(?ContextStorage $context = null): CorpusGrants
    {
        return new CorpusGrants($this->connection, $context ?? RequestContext::of('root', 'acme'), $this->listen(...));
    }

    private function listen(object $event): void
    {
        self::assertInstanceOf(KnowledgeCallFinished::class, $event);
        $this->events[] = $event;
    }
}
