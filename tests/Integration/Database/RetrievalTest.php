<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\Tests\Integration\Database;

use KaririCode\AI\Knowledge\Enum\CorpusPermission;
use KaririCode\AI\Knowledge\Enum\RetrievalRefusal;
use KaririCode\AI\Knowledge\Exception\CorruptStorageException;
use KaririCode\AI\Knowledge\Integration\Database\PgVectorRetrieval;
use KaririCode\AI\Knowledge\Tests\Support\DatabaseTestCase;
use KaririCode\AI\Knowledge\Tests\Support\RequestContext;
use KaririCode\AI\Knowledge\Tests\Support\Samples;
use KaririCode\AI\Knowledge\ValueObject\EmbeddedChunk;
use KaririCode\AI\Knowledge\ValueObject\RetrievalHit;
use KaririCode\Database\Core\Connection\ConnectionFactory;
use KaririCode\Database\ValueObject\ConnectionParams;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Random\Engine\Mt19937;
use Random\Randomizer;

final class RetrievalTest extends DatabaseTestCase
{
    /**
     * Small integers have squares that 32 bits hold exactly, so PHP computes the same distances. They also have many equal
     * distances, and the ids are ones that a language would sort in another order than their bytes.
     */
    #[Test]
    public function theRankingEqualsAnIndependentComputation(): void
    {
        $random = new Randomizer(new Mt19937(42));
        $space = Samples::space(dimensions: 4);
        $corpus = Samples::corpus(space: $space);
        $point = static fn(): array => array_map(static fn(): int => $random->getInt(-3, 3), range(1, 4));
        $question = $point();

        $expected = [];
        foreach (['b', 'A', 'é', 'a-1', 'a_1', 'B'] as $documentId) {
            $chunks = [];
            for ($index = 0; $index < 40; ++$index) {
                $coordinates = $point();
                $chunkId = ['a', 'A', 'b', 'é', '-', '_', ' '][$random->getInt(0, 6)] . $index;
                $chunks[] = new EmbeddedChunk(
                    chunk: Samples::chunk(id: $chunkId, index: $index),
                    vector: Samples::vector($coordinates, $space),
                );
                $square = array_sum(array_map(static fn(int $a, int $b): int => ($a - $b) ** 2, $coordinates, $question));
                $expected[] = [$square, $documentId, $chunkId];
            }
            $this->store(document: Samples::document(id: $documentId), chunks: $chunks, corpus: $corpus);
        }
        usort($expected, static fn(array $a, array $b): int => [$a[0], strcmp($a[1], $b[1]), strcmp($a[2], $b[2])] <=> [$b[0], 0, 0]);

        $hits = $this->retrieval()->search($corpus, Samples::vector($question, $space), Samples::budget(hits: 240, rows: 240));

        self::assertIsArray($hits);
        self::assertSame(
            array_map(static fn(array $row): array => [sqrt($row[0]), $row[1], $row[2]], $expected),
            array_map(static fn(RetrievalHit $hit): array => [$hit->distance, $hit->reference->documentId, $hit->reference->chunkId], $hits),
        );
    }

    #[Test]
    public function aSearchReturnsNoMoreHitsThanAskedFor(): void
    {
        $this->store(chunks: [
            new EmbeddedChunk(chunk: Samples::chunk(id: 'far', index: 0), vector: Samples::vector([3, 4, 0])),
            new EmbeddedChunk(chunk: Samples::chunk(id: 'near', index: 1), vector: Samples::vector([0, 0, 1])),
            new EmbeddedChunk(chunk: Samples::chunk(id: 'middle', index: 2), vector: Samples::vector([0, 2, 0])),
        ]);

        $hits = $this->retrieval()->search(Samples::corpus(), Samples::vector([0, 0, 0]), Samples::budget(hits: 2, rows: 3));

        self::assertIsArray($hits);
        self::assertSame(['near', 'middle'], array_map(static fn(RetrievalHit $hit): string => $hit->reference->chunkId, $hits));
        self::assertSame(['near', 'middle', 'far'], array_map(static fn(RetrievalHit $hit): string => $hit->reference->chunkId, $this->hits()));
    }

    #[Test]
    public function aHitSaysWhereItsTextIs(): void
    {
        $this->store();
        $reference = $this->hits()[0]->reference;

        self::assertSame(
            ['invoices', '1', 'invoice-42', 'body', self::$database->value('SELECT provenance_hash FROM kc_ai_chunk')],
            [$reference->corpusId, $reference->corpusRevision, $reference->documentId, $reference->chunkId, $reference->provenanceHash],
        );
    }

    #[Test]
    public function aCorpusRevisionWithoutTextHasNoHits(): void
    {
        $this->store(chunks: []);

        self::assertSame([], $this->hits());
    }

    #[Test]
    #[Group('fail-closed')]
    public function twoRevisionsOfACorpusAreSearchedApart(): void
    {
        $second = Samples::corpus(revision: '2', space: Samples::space(revision: '2', dimensions: 2));
        $this->store(document: Samples::document(id: 'old'));
        $this->store(
            document: Samples::document(id: 'new'),
            chunks: Samples::text(vector: Samples::vector([0, 0], $second->space)),
            corpus: $second,
        );

        self::assertSame(['old/body'], $this->found());
        self::assertSame(['new/body'], $this->found(corpus: $second));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aCorpusWithMoreChunksThanTheBudgetIsNotSearchedInPart(): void
    {
        $this->store(document: Samples::document(id: 'a'));
        $this->store(document: Samples::document(id: 'b'));
        $search = fn(int $rows): array|RetrievalRefusal => $this->retrieval()
            ->search(Samples::corpus(), Samples::vector([0, 0, 0]), Samples::budget(hits: 1, rows: $rows));

        self::assertSame(RetrievalRefusal::RowLimitReached, $search(1));
        self::assertIsArray($search(2));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aSearchThatRunsOutOfTimeHasNoHits(): void
    {
        $this->store();
        $other = self::$database->anotherSession();
        $other->begin('LOCK TABLE kc_ai_chunk IN ACCESS EXCLUSIVE MODE');

        self::assertSame(
            RetrievalRefusal::TimeLimitReached,
            $this->retrieval()->search(Samples::corpus(), Samples::vector([0, 0, 0]), Samples::budget(milliseconds: 100)),
        );
        $other->start('ROLLBACK');
        $other->finish();
        self::assertSame(['invoice-42/body'], $this->found());
    }

    /** @return iterable<string, array{RequestContext}> */
    public static function strangers(): iterable
    {
        yield 'nobody' => [RequestContext::signedOut()];
        yield 'an actor without a grant' => [RequestContext::of('eva', 'acme')];
        yield 'an actor who may write only' => [RequestContext::of('ivo', 'acme')];
        yield 'the same actor in a tenant without the corpus' => [RequestContext::of('ana', 'initech')];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('strangers')]
    public function whoeverMayNotReadTheCorpusIsRefused(RequestContext $context): void
    {
        $this->store();

        self::assertSame(
            RetrievalRefusal::Denied,
            $this->retrieval($context)->search(Samples::corpus(), Samples::vector([0, 0, 0]), Samples::budget()),
        );
    }

    #[Test]
    #[Group('fail-closed')]
    public function theContextIsAskedInEveryCall(): void
    {
        $this->store();
        $context = RequestContext::of('ana', 'acme');
        $retrieval = $this->retrieval($context);
        $search = static fn(): array|RetrievalRefusal => $retrieval->search(Samples::corpus(), Samples::vector([0, 0, 0]), Samples::budget());
        self::assertIsArray($search());

        $context->clear();
        self::assertSame(RetrievalRefusal::Denied, $search());

        $context->signIn('ana', 'globex');
        self::assertSame(RetrievalRefusal::UnknownCorpus, $search());
    }

    #[Test]
    #[Group('fail-closed')]
    public function aRightThatWasTakenAwayIsGone(): void
    {
        $this->store();
        self::assertSame(['invoice-42/body'], $this->found());

        self::assertTrue($this->grants()->revoke('invoices', 'ana', CorpusPermission::Read));

        self::assertSame(
            RetrievalRefusal::Denied,
            $this->retrieval()->search(Samples::corpus(), Samples::vector([0, 0, 0]), Samples::budget()),
        );
    }

    #[Test]
    #[Group('fail-closed')]
    public function aCorpusRevisionThatNobodyStoredIsUnknown(): void
    {
        $this->store();

        self::assertSame(
            RetrievalRefusal::UnknownCorpus,
            $this->retrieval()->search(Samples::corpus(revision: '2'), Samples::vector([0, 0, 0]), Samples::budget()),
        );
    }

    #[Test]
    #[Group('fail-closed')]
    public function aCorpusInAnotherSpaceIsRefused(): void
    {
        $this->store();

        foreach ([Samples::space(revision: '2'), Samples::space(dimensions: 2)] as $space) {
            self::assertSame(RetrievalRefusal::IncompatibleSpace, $this->retrieval()->search(
                Samples::corpus(space: $space),
                Samples::vector(array_fill(0, $space->dimensions, 0), $space),
                Samples::budget(),
            ));
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function aQuestionInAnotherSpaceDoesNotReachTheDatabase(): void
    {
        // This connection is refused when it is used.
        $connection = (new ConnectionFactory())->createConnection(new ConnectionParams(driver: 'pdo_sqlite', database: ':memory:'));
        $retrieval = new PgVectorRetrieval($connection, RequestContext::of('ana', 'acme'));

        self::assertSame(
            RetrievalRefusal::IncompatibleSpace,
            $retrieval->search(Samples::corpus(), Samples::vector([0, 0, 0], Samples::space(revision: '2')), Samples::budget()),
        );
    }

    #[Test]
    #[Group('fail-closed')]
    public function aDistanceThatIsNotFiniteEndsTheSearch(): void
    {
        $this->store(document: Samples::document(id: 'a'));
        $this->store(document: Samples::document(id: 'b'));
        self::$database->owner->exec("UPDATE kc_ai_chunk SET embedding = '[3e38,0,0]' WHERE document_id = 'b'");

        $this->expectException(CorruptStorageException::class);
        $this->expectExceptionMessage('not a finite number');

        // The nearest hit would be fine. The search is not, because its ranking is not one.
        $this->retrieval()->search(Samples::corpus(), Samples::vector([0, 0, 0]), Samples::budget(hits: 1));
    }
}
