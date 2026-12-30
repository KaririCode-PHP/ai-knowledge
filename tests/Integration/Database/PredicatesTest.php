<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\Tests\Integration\Database;

use KaririCode\AI\Knowledge\Enum\CorpusPermission;
use KaririCode\AI\Knowledge\Enum\IngestionOutcome;
use KaririCode\AI\Knowledge\Enum\RetrievalRefusal;
use KaririCode\AI\Knowledge\Tests\Support\DatabaseTestCase;
use KaririCode\AI\Knowledge\Tests\Support\RequestContext;
use KaririCode\AI\Knowledge\Tests\Support\Samples;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

/**
 * The predicates of the adapter alone: every policy allows every row here, as if somebody had written them wrong.
 */
#[Group('fail-closed')]
final class PredicatesTest extends DatabaseTestCase
{
    #[\Override]
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::$database->owner->exec(<<<'SQL'
            DO $open$
            DECLARE
                policy record;
            BEGIN
                FOR policy IN SELECT * FROM pg_policies LOOP
                    EXECUTE format(
                        'ALTER POLICY %I ON %I %s %s', policy.policyname, policy.tablename,
                        CASE WHEN policy.cmd = 'INSERT' THEN '' ELSE 'USING (true)' END,
                        CASE WHEN policy.cmd = 'SELECT' THEN '' ELSE 'WITH CHECK (true)' END
                    );
                END LOOP;
            END
            $open$
            SQL);
        self::assertSame(0, self::$database->value("SELECT count(*) FROM pg_policies WHERE qual <> 'true' OR with_check <> 'true'"));
    }

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->store();
        $this->store(tenantId: 'globex', chunks: Samples::text('Invoice of globex.'));
    }

    #[Test]
    public function aSearchStaysInItsTenantAndCorpus(): void
    {
        self::assertTrue($this->grants()->allow('contracts', 'ana', CorpusPermission::Read));
        self::assertTrue($this->grants()->allow('contracts', 'ivo', CorpusPermission::Write));
        $contracts = Samples::corpus(id: 'contracts');
        $this->store(document: Samples::document(id: 'contract-1'), corpus: $contracts);

        self::assertSame(['invoice-42/body'], $this->found());
        self::assertSame(['contract-1/body'], $this->found(corpus: $contracts));
        self::assertSame('Invoice 42 is paid.', $this->read($this->hits()[0]));
        self::assertSame('Invoice of globex.', $this->read($this->hits(RequestContext::of('ana', 'globex'))[0], RequestContext::of('ana', 'globex')));
    }

    #[Test]
    public function whoeverHasNoGrantIsRefused(): void
    {
        $hit = $this->hits()[0];

        foreach ([RequestContext::of('eva', 'acme'), RequestContext::of('ivo', 'acme'), RequestContext::of('ana', 'initech')] as $context) {
            self::assertSame(
                RetrievalRefusal::Denied,
                $this->retrieval($context)->search(Samples::corpus(), Samples::vector([0, 0, 0]), Samples::budget()),
            );
            self::assertSame('Unavailable', $this->read($hit, $context));
        }
        foreach ([RequestContext::of('eva', 'acme'), RequestContext::of('ana', 'acme'), RequestContext::of('ivo', 'initech')] as $context) {
            self::assertNull($this->ingestion($context)->published('invoices', 'invoice-42'));
        }
        self::assertSame('Unavailable', $this->read($hit, RequestContext::of('ana', 'globex')));
        self::assertSame(IngestionOutcome::Denied, $this->ingestion(RequestContext::of('ana', 'acme'))->withdraw('invoices', 'invoice-42'));
        self::assertSame(IngestionOutcome::Denied, $this->ingestion(RequestContext::of('eva', 'acme'))
            ->ingest(Samples::corpus(), Samples::document(id: 'x'), Samples::text()));
    }

    #[Test]
    public function aChangeStaysInItsTenant(): void
    {
        self::assertSame('r1', $this->ingestion()->published('invoices', 'invoice-42')?->sourceRevision);
        $this->store(
            document: Samples::document(revision: 'r2'),
            chunks: Samples::text('New.'),
            replaces: $this->ingestion()->published('invoices', 'invoice-42'),
        );
        $globex = RequestContext::of('ana', 'globex');
        self::assertSame('Invoice of globex.', $this->read($this->hits($globex)[0], $globex));

        self::assertSame(IngestionOutcome::Withdrawn, $this->ingestion()->withdraw('invoices', 'invoice-42'));
        self::assertTrue($this->grants()->revoke('invoices', 'ana', CorpusPermission::Read));

        self::assertSame('Invoice of globex.', $this->read($this->hits($globex)[0], $globex));
    }

    #[Test]
    public function aWithdrawnDocumentIsNeitherFoundNorStoredAgain(): void
    {
        $hit = $this->hits()[0];
        self::assertSame(IngestionOutcome::Withdrawn, $this->ingestion()->withdraw('invoices', 'invoice-42'));
        // A chunk that a restored backup brought back.
        self::$database->owner->exec(<<<'SQL'
            INSERT INTO kc_ai_chunk SELECT 'acme', corpus_id, document_id, chunk_id, corpus_revision, source_revision, chunk_index,
                content, content_digest, provenance_hash, vector_digest, embedding FROM kc_ai_chunk
            SQL);

        self::assertSame([], $this->found());
        self::assertSame('Unavailable', $this->read($hit));
        self::assertSame(
            IngestionOutcome::Withdrawn,
            $this->ingestion()->ingest(Samples::corpus(), Samples::document(revision: 'r2'), Samples::text()),
        );
    }
}
