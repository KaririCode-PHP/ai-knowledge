<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\Integration\Database;

use KaririCode\AI\Knowledge\Core\Caller;
use KaririCode\AI\Knowledge\Core\Name;
use KaririCode\AI\Knowledge\Enum\CorpusPermission;
use KaririCode\AI\Knowledge\Exception\KnowledgeStorageException;
use KaririCode\AI\Knowledge\Exception\UnusableConnectionException;
use KaririCode\Contract\Context\ContextStorage;
use KaririCode\Contract\Security\Identity;
use KaririCode\Database\Contract\Connection;

/**
 * Says which actor may read or write a corpus of the tenant of the caller.
 *
 * The application decides who may have a right. These rows carry the decision to the place where the texts are, and the
 * database enforces them. A right ends when `revoke()` returns: a text that is being read at that moment is waited for,
 * and no later one is handed out.
 *
 * Preconditions: resources/database/knowledge.sql was run, the login role of the connection was granted
 * `kc_ai_knowledge_grantor`, and no transaction is open on the connection. Check your own policy before a call. Whoever
 * reaches these methods can open every corpus of the tenant.
 *
 * Thread-safety: holds no state of a request. Share it like its connection.
 *
 * Side effects: one transaction for each call.
 *
 * Example:
 *
 * ```php
 * // illustrative: needs PostgreSQL with pgvector and knowledge.sql
 * $grants = new CorpusGrants($connection, $context);
 * $grants->allow('invoices', 'ana', CorpusPermission::Read);
 * $grants->revoke('invoices', 'ana', CorpusPermission::Read);
 * ```
 *
 * References: KC-AI-012-R02, R04; ADR-004.
 *
 * @experimental
 */
final readonly class CorpusGrants
{
    private const string ALLOW = <<<'SQL'
        INSERT INTO kc_ai_corpus_grant (tenant_id, corpus_id, actor_id, permission) VALUES (?, ?, ?, ?)
        ON CONFLICT DO NOTHING
        SQL;

    private const string REVOKE = <<<'SQL'
        DELETE FROM kc_ai_corpus_grant WHERE tenant_id = ? AND corpus_id = ? AND actor_id = ? AND permission = ?
        SQL;

    private ScopedTransaction $transaction;

    public function __construct(
        private Connection $connection,
        private ContextStorage $context,
    ) {
        $this->transaction = new ScopedTransaction($connection);
    }

    /**
     * Gives the right, also when the corpus does not exist yet.
     *
     * @return bool true when the actor has the right now; false when nobody is signed in or a name cannot exist
     *
     * @throws KnowledgeStorageException   when the database did not answer; nothing changed
     * @throws UnusableConnectionException when its set-up does not enforce the access rules
     */
    public function allow(string $corpusId, string $actorId, CorpusPermission $permission): bool
    {
        return $this->change(statement: self::ALLOW, corpusId: $corpusId, actorId: $actorId, permission: $permission);
    }

    /**
     * Takes the right away.
     *
     * @return bool true when the actor does not have the right any more, or never had it; false when nobody is signed in or
     *              a name cannot exist
     *
     * @throws KnowledgeStorageException   when the database did not answer; the right is still there
     * @throws UnusableConnectionException when its set-up does not enforce the access rules
     */
    public function revoke(string $corpusId, string $actorId, CorpusPermission $permission): bool
    {
        return $this->change(statement: self::REVOKE, corpusId: $corpusId, actorId: $actorId, permission: $permission);
    }

    private function change(string $statement, string $corpusId, string $actorId, CorpusPermission $permission): bool
    {
        $caller = Caller::of($this->context->find(Identity::class));
        if (null === $caller || !Name::areValid($corpusId, $actorId)) {
            return false;
        }

        return $this->transaction->run(
            role: KnowledgeRole::Grantor,
            caller: $caller,
            work: function () use ($statement, $caller, $corpusId, $actorId, $permission): true {
                $this->transaction->queueChange(['grant', $caller->tenantId, $corpusId, $actorId]);
                $this->connection->executeStatement($statement, [$caller->tenantId, $corpusId, $actorId, $permission->value]);

                return true;
            },
        );
    }
}
