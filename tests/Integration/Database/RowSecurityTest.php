<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\Tests\Integration\Database;

use KaririCode\AI\Knowledge\Tests\Support\DatabaseTestCase;
use KaririCode\AI\Knowledge\Tests\Support\Samples;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

/**
 * The policies alone, without the predicates of the adapter: what a statement can do that forgets every one of them.
 */
#[Group('fail-closed')]
final class RowSecurityTest extends DatabaseTestCase
{
    private const string READER = 'kc_ai_knowledge_reader';
    private const string WRITER = 'kc_ai_knowledge_writer';
    private const string GRANTOR = 'kc_ai_knowledge_grantor';

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->store();
        $this->store(tenantId: 'globex', chunks: Samples::text('Invoice of globex.'));
        // Another corpus of acme that ana may not read, and a withdrawn document in the one that they may.
        self::$database->owner->exec(<<<'SQL'
            INSERT INTO kc_ai_corpus SELECT tenant_id, 'contracts', corpus_revision, embedding_model, embedding_revision, embedding_dimensions
                FROM kc_ai_corpus WHERE tenant_id = 'acme';
            INSERT INTO kc_ai_document (tenant_id, corpus_id, document_id, source_ref, corpus_revision, source_revision, content_manifest)
                SELECT tenant_id, 'contracts', 'contract-1', source_ref, corpus_revision, source_revision, content_manifest
                FROM kc_ai_document WHERE tenant_id = 'acme';
            INSERT INTO kc_ai_chunk SELECT tenant_id, 'contracts', 'contract-1', chunk_id, corpus_revision, source_revision, chunk_index,
                'A secret contract.', content_digest, provenance_hash, vector_digest, embedding FROM kc_ai_chunk WHERE tenant_id = 'acme';
            INSERT INTO kc_ai_document (tenant_id, corpus_id, document_id, withdrawn_at) VALUES ('acme', 'invoices', 'invoice-41', now());
            SQL);
    }

    /** @return iterable<string, array{string, string, ?string, ?string, list<string>}> */
    public static function readings(): iterable
    {
        $texts = 'SELECT content FROM kc_ai_chunk';
        yield 'the texts of the actor' => [self::READER, $texts, 'acme', 'ana', ['Invoice 42 is paid.']];
        yield 'the texts in the other tenant' => [self::READER, $texts, 'globex', 'ana', ['Invoice of globex.']];
        yield 'no tenant' => [self::READER, $texts, null, 'ana', []];
        yield 'an empty tenant, as a used connection has it' => [self::READER, $texts, '', 'ana', []];
        yield 'no actor' => [self::READER, $texts, 'acme', null, []];
        yield 'an empty actor' => [self::READER, $texts, 'acme', '', []];
        yield 'an actor without a grant' => [self::READER, $texts, 'acme', 'eva', []];
        yield 'an actor who may write only' => [self::READER, $texts, 'acme', 'ivo', []];
        yield 'documents' => [self::READER, 'SELECT document_id FROM kc_ai_document', 'acme', 'ana', ['invoice-42']];
        yield 'corpora' => [self::READER, 'SELECT corpus_id FROM kc_ai_corpus', 'acme', 'ana', ['invoices']];
        yield 'grants' => [self::READER, 'SELECT actor_id FROM kc_ai_corpus_grant', 'acme', 'ana', ['ana']];
        yield 'documents for the writer, the withdrawn one too' => [
            self::WRITER, 'SELECT document_id FROM kc_ai_document ORDER BY 1', 'acme', 'ivo', ['invoice-41', 'invoice-42'],
        ];
        yield 'chunks for the writer' => [self::WRITER, 'SELECT document_id FROM kc_ai_chunk', 'acme', 'ivo', ['invoice-42']];
        yield 'chunks for a writer who may read only' => [self::WRITER, 'SELECT document_id FROM kc_ai_chunk', 'acme', 'ana', []];
        yield 'grants for the grantor' => [
            self::GRANTOR, 'SELECT actor_id FROM kc_ai_corpus_grant ORDER BY 1', 'acme', 'root', ['ana', 'ivo'],
        ];
        yield 'grants for the grantor without a tenant' => [self::GRANTOR, 'SELECT actor_id FROM kc_ai_corpus_grant', null, 'root', []];
    }

    /** @param list<string> $expected */
    #[Test]
    #[DataProvider('readings')]
    public function aStatementWithoutAConditionSeesTheRowsOfItsCallerOnly(
        string $role,
        string $sql,
        ?string $tenantId,
        ?string $actorId,
        array $expected,
    ): void {
        $session = $this->session(role: $role, tenantId: $tenantId, actorId: $actorId);
        $statement = $session->query($sql);

        self::assertNotFalse($statement);
        self::assertSame($expected, $statement->fetchAll(\PDO::FETCH_COLUMN));
    }

    /** @return iterable<string, array{string, string}> */
    public static function changesOfOtherRows(): iterable
    {
        yield 'every document' => [self::WRITER, "UPDATE kc_ai_document SET source_ref = 'erp://other' WHERE corpus_id <> 'invoices' OR tenant_id <> 'acme'"];
        yield 'every withdrawn document' => [self::WRITER, "UPDATE kc_ai_document SET withdrawn_at = now() WHERE document_id = 'invoice-41'"];
        yield 'every chunk' => [self::WRITER, "DELETE FROM kc_ai_chunk WHERE corpus_id <> 'invoices' OR tenant_id <> 'acme'"];
        yield 'every grant' => [self::GRANTOR, "DELETE FROM kc_ai_corpus_grant WHERE tenant_id <> 'acme'"];
    }

    #[Test]
    #[DataProvider('changesOfOtherRows')]
    public function noRowOfAnotherScopeIsChanged(string $role, string $sql): void
    {
        self::assertSame(0, $this->session(role: $role, tenantId: 'acme', actorId: self::GRANTOR === $role ? 'root' : 'ivo')->exec($sql));
    }

    /** @return iterable<string, array{string, string}> */
    public static function refusedStatements(): iterable
    {
        $document = 'INSERT INTO kc_ai_document (tenant_id, corpus_id, document_id, withdrawn_at) VALUES ';
        yield 'a document of another tenant' => [self::WRITER, $document . "('globex', 'invoices', 'x', now())"];
        yield 'a document of a corpus without a grant' => [self::WRITER, $document . "('acme', 'contracts', 'x', now())"];
        yield 'a document that moves to another tenant' => [self::WRITER, "UPDATE kc_ai_document SET tenant_id = 'globex'"];
        yield 'a corpus of another tenant' => [self::WRITER, "INSERT INTO kc_ai_corpus VALUES ('globex', 'invoices', '9', 'm', '1', 3)"];
        yield 'the texts for the writer' => [self::WRITER, 'SELECT content FROM kc_ai_chunk'];
        yield 'a changed chunk' => [self::WRITER, "UPDATE kc_ai_chunk SET content = 'x'"];
        yield 'a deleted document' => [self::WRITER, 'DELETE FROM kc_ai_document'];
        yield 'a grant for oneself' => [
            self::WRITER, "INSERT INTO kc_ai_corpus_grant (tenant_id, actor_id, permission, corpus_id) VALUES ('acme', 'ivo', 'read', 'invoices')",
        ];
        yield 'a grant that the reader gives to oneself' => [
            self::READER, "INSERT INTO kc_ai_corpus_grant (tenant_id, actor_id, permission, corpus_id) VALUES ('acme', 'ana', 'read', 'contracts')",
        ];
        yield 'a grant that the reader takes away' => [self::READER, 'DELETE FROM kc_ai_corpus_grant'];
        yield 'a deleted text for the reader' => [self::READER, 'DELETE FROM kc_ai_chunk'];
        yield 'a grant that the reader changes' => [self::READER, "UPDATE kc_ai_corpus_grant SET corpus_id = 'contracts'"];
        yield 'a lock column that the reader changes' => [self::READER, 'UPDATE kc_ai_corpus_grant SET read_lock = false'];
        yield 'the lock column of a document' => [self::READER, 'UPDATE kc_ai_document SET read_lock = false'];
        yield 'a grant in another tenant' => [
            self::GRANTOR, "INSERT INTO kc_ai_corpus_grant (tenant_id, actor_id, permission, corpus_id) VALUES ('globex', 'eva', 'read', 'invoices')",
        ];
        yield 'the texts for the grantor' => [self::GRANTOR, 'SELECT content FROM kc_ai_chunk'];
        yield 'the texts for the login role itself' => ['kc_ai_test_app', 'SELECT content FROM kc_ai_chunk'];
    }

    #[Test]
    #[DataProvider('refusedStatements')]
    public function theDatabaseRefusesEveryOtherStatement(string $role, string $sql): void
    {
        $session = $this->session(role: $role, tenantId: 'acme', actorId: match ($role) {
            self::READER => 'ana',
            self::WRITER => 'ivo',
            default => 'root',
        });

        try {
            $session->exec($sql);
            self::fail('The statement was not refused.');
        } catch (\PDOException $refusal) {
            // Insufficient privilege: the code for a missing GRANT and for a row that a policy does not allow.
            self::assertSame('42501', $refusal->getCode());
        }
    }

    /** One right more changes who may do what, so this list is written out. The tests above ask for the rows and the columns. */
    #[Test]
    public function noRoleHasARightThatItDoesNotNeed(): void
    {
        $rights = self::$database->owner->query(<<<'SQL'
            SELECT concat_ws(' ', grantee, privilege_type, table_name) COLLATE "C" FROM information_schema.role_table_grants
            WHERE grantee LIKE 'kc\_ai\_knowledge\_%' OR (grantee = 'PUBLIC' AND table_name LIKE 'kc\_ai\_%') ORDER BY 1
            SQL);

        self::assertNotFalse($rights);
        self::assertSame([
            self::GRANTOR . ' DELETE kc_ai_corpus_grant',
            self::GRANTOR . ' INSERT kc_ai_corpus_grant',
            self::GRANTOR . ' SELECT kc_ai_corpus_grant',
            self::READER . ' SELECT kc_ai_chunk',
            self::READER . ' SELECT kc_ai_corpus',
            self::READER . ' SELECT kc_ai_corpus_grant',
            self::READER . ' SELECT kc_ai_document',
            self::WRITER . ' DELETE kc_ai_chunk',
            self::WRITER . ' INSERT kc_ai_chunk',
            self::WRITER . ' INSERT kc_ai_corpus',
            self::WRITER . ' INSERT kc_ai_document',
            self::WRITER . ' SELECT kc_ai_corpus',
            self::WRITER . ' SELECT kc_ai_corpus_grant',
            self::WRITER . ' SELECT kc_ai_document',
        ], $rights->fetchAll(\PDO::FETCH_COLUMN));
    }

    #[Test]
    public function thePoliciesBindTheOwnerOfTheTablesToo(): void
    {
        $owner = self::$database->name . '_owner';
        self::$database->owner->exec(<<<SQL
            BEGIN;
            CREATE ROLE $owner NOLOGIN;
            ALTER TABLE kc_ai_chunk OWNER TO $owner;
            SET LOCAL ROLE $owner;
            SQL);
        $texts = self::$database->value('SELECT count(*) FROM kc_ai_chunk');
        self::$database->owner->exec('ROLLBACK');

        self::assertSame(0, $texts);
    }

    private function session(string $role, ?string $tenantId, ?string $actorId): \PDO
    {
        $session = self::$database->raw();
        $session->exec('SET ROLE ' . $role);
        foreach (['app.tenant_id' => $tenantId, 'app.actor_id' => $actorId] as $name => $value) {
            if (null !== $value) {
                $session->prepare('SELECT set_config(?, ?, false)')->execute([$name, $value]);
            }
        }

        return $session;
    }
}
