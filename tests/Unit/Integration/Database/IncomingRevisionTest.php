<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\Tests\Unit\Integration\Database;

use KaririCode\AI\Knowledge\Core\Caller;
use KaririCode\AI\Knowledge\Integration\Database\IncomingRevision;
use KaririCode\AI\Knowledge\Tests\Support\Samples;
use KaririCode\AI\Knowledge\Tests\Support\Staff;
use KaririCode\AI\Knowledge\ValueObject\ChunkLineage;
use KaririCode\AI\Knowledge\ValueObject\Corpus;
use KaririCode\AI\Knowledge\ValueObject\EmbeddedChunk;
use KaririCode\AI\Knowledge\ValueObject\SourceDocument;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class IncomingRevisionTest extends TestCase
{
    #[Test]
    public function theLineagesFollowTheChunks(): void
    {
        $revision = $this->revision(chunks: [$this->embedded('body', 0), $this->embedded('note', 1)]);

        self::assertSame(['body', 'note'], array_map(static fn(ChunkLineage $lineage): string => $lineage->chunkId, $revision->lineages));
        self::assertSame(['acme', 'acme'], array_map(static fn(ChunkLineage $lineage): string => $lineage->tenantId, $revision->lineages));
        self::assertSame(['1', 'r1'], [$revision->revision->corpusRevision, $revision->revision->sourceRevision]);
    }

    #[Test]
    public function neitherTheOrderNorTheVectorsMakeAnotherAttempt(): void
    {
        $first = $this->revision(chunks: [$this->embedded('body', 0), $this->embedded('note', 1)]);
        $second = $this->revision(chunks: [$this->embedded('note', 1, [1, 2, 3]), $this->embedded('body', 0)]);

        self::assertSame($first->manifest, $second->manifest);
    }

    #[Test]
    #[Group('fail-closed')]
    public function everyOtherDifferenceDoes(): void
    {
        $chunks = [$this->embedded('body', 0)];
        $reference = SourceDocument::of(id: 'invoice-42', reference: 'erp://other', revision: 'r1');
        self::assertNotNull($reference);

        $manifests = [
            $this->revision(chunks: $chunks)->manifest,
            $this->revision(chunks: [])->manifest,
            $this->revision(chunks: [], document: Samples::document(revision: 'r2'))->manifest,
            $this->revision(chunks: [], document: $reference)->manifest,
            $this->revision(chunks: [], corpus: Samples::corpus(revision: '2'))->manifest,
            $this->revision(chunks: [...$chunks, $this->embedded('note', 1)])->manifest,
            $this->revision(chunks: [$this->embedded('body', 1)])->manifest,
            $this->revision(chunks: $chunks, corpus: Samples::corpus(space: Samples::space(revision: '2')))->manifest,
        ];

        self::assertSame($manifests, array_unique($manifests));
    }

    /** @param list<EmbeddedChunk> $chunks */
    private function revision(array $chunks, ?SourceDocument $document = null, ?Corpus $corpus = null): IncomingRevision
    {
        $caller = Caller::of(new Staff('ivo', ['tenant_id' => 'acme']));
        self::assertNotNull($caller);

        return new IncomingRevision(
            caller: $caller,
            corpus: $corpus ?? Samples::corpus(),
            document: $document ?? Samples::document(),
            chunks: $chunks,
        );
    }

    /** @param list<int|float> $coordinates */
    private function embedded(string $id, int $index, array $coordinates = [0, 0, 0]): EmbeddedChunk
    {
        return new EmbeddedChunk(chunk: Samples::chunk(id: $id, index: $index), vector: Samples::vector($coordinates));
    }
}
