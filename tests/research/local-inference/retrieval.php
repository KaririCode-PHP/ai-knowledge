<?php

declare(strict_types=1);

use KaririCode\AI\Knowledge\ValueObject\EmbeddingSpace;
use KaririCode\AI\Knowledge\ValueObject\EmbeddingVector;
use KaririCode\Authorization\Core\LayeredAuthorizer;
use KaririCode\Authorization\Core\Policy\AbstractPolicy;
use KaririCode\Authorization\Core\PolicyRegistry;
use KaririCode\Authorization\Integration\LoggingBridge;
use KaririCode\Authorization\ValueObject\AuthorizationContext;
use KaririCode\Authorization\ValueObject\AuthorizationResult;
use KaririCode\Database\Core\Connection\ConnectionFactory;
use KaririCode\Database\ValueObject\ConnectionParams;
use KaririCode\Mcp\Tests\Support\Caller;
use KaririCode\Serializer\Core\CanonicalJson;
use KaririCode\Tenancy\Enum\TenantStatus;
use KaririCode\Tenancy\ValueObject\TenantContext;
use KaririCode\Tenancy\ValueObject\TenantId;

require __DIR__ . '/dependencies.php';

/** @phpstan-assert true $ok */
function checkRead(bool $ok, string $control): void
{
    if (!$ok) {
        throw new RuntimeException($control);
    }
}

checkRead(getenv('PGHOST') === '127.0.0.1' && getenv('PGDATABASE') === 'k1_lab', 'Expected disposable loopback k1_lab');
$params = new ConnectionParams(
    driver: 'pdo_pgsql',
    host: '127.0.0.1',
    port: (int) getenv('PGPORT'),
    database: 'k1_lab',
    username: (string) getenv('PGUSER'),
    password: (string) getenv('PGPASSWORD'),
    charset: 'UTF8',
);
$factory = new ConnectionFactory();
$reader = $factory->createConnection($params);
$writer = $factory->createConnection($params);
$id = TenantId::fromString('0190a5c1-7a4e-7b2c-9d3e-4f5a6b7c8d9e');
$tenant = TenantContext::forTenant($id, 'Synthetic');
$principal = Caller::of('actor-a', $id->value);
$space = EmbeddingSpace::l2(model: 'fixture', revision: 'v1', dimensions: 2);
checkRead($space !== null, 'Configured space');
$query = EmbeddingVector::fromJson(json: '[1,0]', dimensions: $space->dimensions, maxInputBytes: 16, maxObservationWork: 4);
checkRead($query instanceof EmbeddingVector, 'Query vector');
$spaceKey = CanonicalJson::of([$space->model, $space->revision, $space->dimensions, 'L2']);
checkRead($writer->executeQuery("SELECT extversion FROM pg_extension WHERE extname='vector' AND current_setting('server_version_num')::int / 10000 = 17")->fetchOne() === '1.0.0', 'PostgreSQL 17 and pgvector 1.0.0');
$writer->beginTransaction();
try {
    $writer->executeStatement((string) file_get_contents(__DIR__ . '/fixture.sql'));
    foreach (['k1_docs', 'k1_grants'] as $table) {
        $writer->executeStatement("UPDATE $table SET tenant=? WHERE tenant='tenant-a' AND corpus='books'", [$id->value]);
    }
    $writer->executeStatement("UPDATE k1_docs SET space=? WHERE tenant=? AND corpus='books' AND space='fixture-v1'", [$spaceKey, $id->value]);
    // PostgreSQL row locks require an UPDATE privilege. The reader cannot modify rows.
    $writer->executeStatement('GRANT UPDATE(deleted) ON k1_docs TO k1_reader; GRANT UPDATE(allowed) ON k1_grants TO k1_reader');
    $writer->executeStatement('ALTER POLICY scoped_docs ON k1_docs WITH CHECK (false); ALTER POLICY scoped_grants ON k1_grants WITH CHECK (false)');
    $writer->commit();
} catch (Throwable $error) {
    $writer->rollBack();
    throw $error;
}

$policy = new class extends AbstractPolicy {
    public function policyName(): string
    {
        return 'SyntheticCorpus';
    }
    public function appliesTo(AuthorizationContext $context): bool
    {
        return $context->action === 'corpus.read';
    }
    protected function evaluateAction(AuthorizationContext $context): AuthorizationResult
    {
        $tenant = $context->attribute('tenant');
        return $tenant instanceof TenantContext && $tenant->isActive() && !$context->identity->isAnonymous()
            && $context->identity->claim('tenant_id') === $tenant->id->value && $context->resource?->id === 'books'
            ? $this->granted('Tenant scope', $context) : $this->denied('Outside scope', $context);
    }
};
$authorizer = new LayeredAuthorizer(
    policies: new PolicyRegistry()->withTypePolicy('corpus', $policy),
    audit: new LoggingBridge(info: static fn() => null, warning: static fn() => null),
);
$allowed = static fn(TenantContext $scope, Caller $actor): bool => $authorizer->can(
    identity: $actor,
    action: 'corpus.read',
    resource: 'corpus#books',
    attributes: ['tenant' => $scope],
);
checkRead(!$allowed(TenantContext::forTenant(id: $id, name: 'Suspended', status: TenantStatus::Suspended), $principal), 'Inactive tenant');
checkRead(!$allowed($tenant, Caller::withoutTenant()) && !$allowed($tenant, Caller::of('actor-a', 'other')), 'Caller scope');

$writer->executeStatement("SET lock_timeout = '150ms'");
$changes = [
    "UPDATE k1_grants SET allowed=false WHERE tenant=? AND corpus='books' AND actor='actor-a'",
    "UPDATE k1_docs SET deleted=true WHERE tenant=? AND corpus='books' AND chunk=1",
];
foreach ($changes as $change) {
    foreach (['reader-first', 'writer-first'] as $order) {
        $writer->executeStatement("UPDATE k1_grants SET allowed=true WHERE tenant=? AND corpus='books' AND actor='actor-a'", [$id->value]);
        $writer->executeStatement("UPDATE k1_docs SET deleted=false WHERE tenant=? AND corpus='books' AND chunk=1", [$id->value]);
        checkRead($allowed($tenant, $principal), 'Pre-search authorization');
        $reader->beginTransaction();
        $reader->executeStatement("SET LOCAL ROLE k1_reader; SET LOCAL statement_timeout = '2s'");
        checkRead($reader->executeQuery("SELECT current_user='k1_reader' AND NOT rolsuper AND NOT rolbypassrls FROM pg_roles WHERE rolname=current_user")->fetchOne() === true, 'Expected restricted reader');
        checkRead($reader->executeQuery('SELECT count(*) FROM k1_docs')->fetchOne() === 0, 'Leaked tenant setting');
        $reader->executeQuery("SELECT set_config('k1.tenant', ?, true), set_config('k1.actor', ?, true)", [$tenant->id->value, $principal->subject]);
        $scope = [$tenant->id->value, 'books', $principal->subject, $spaceKey];
        $hits = $reader->executeQuery(
            'WITH candidates AS MATERIALIZED (
                SELECT d.chunk,d.revision,d.embedding FROM k1_docs d JOIN k1_grants g USING(tenant,corpus)
                WHERE d.tenant=? AND d.corpus=? AND g.actor=? AND d.space=? AND g.allowed AND NOT d.deleted LIMIT 3)
             SELECT chunk,revision,embedding <-> CAST(? AS vector) AS distance FROM candidates ORDER BY distance,chunk',
            [...$scope, $query->storageJson()],
        )->fetchAllNumeric();
        checkRead($hits === [[1, 1, 1.0], [2, 1, 1.0]], 'Expected complete two-row tie');
        if ('writer-first' === $order) {
            checkRead(1 === $writer->executeStatement($change, [$id->value]), 'Committed change');
        }
        checkRead($allowed($tenant, $principal), 'Pre-materialization authorization');
        $body = $reader->executeQuery(
            'SELECT d.body FROM k1_docs d JOIN k1_grants g USING(tenant,corpus)
             WHERE d.tenant=? AND d.corpus=? AND g.actor=? AND d.space=? AND g.allowed AND NOT d.deleted
             AND d.chunk=? AND d.revision=? FOR SHARE OF d,g',
            [...$scope, $hits[0][0], $hits[0][1]],
        )->fetchOne();
        if ('reader-first' === $order) {
            checkRead($body === 'Invoice 42 is paid.', 'Authorized body');
            try {
                $writer->executeStatement($change, [$id->value]);
                throw new RuntimeException('Expected a conflicting writer');
            } catch (Throwable $error) {
                while (null !== $error->getPrevious()) {
                    $error = $error->getPrevious();
                }
                checkRead('55P03' === $error->getCode(), 'Expected PostgreSQL lock timeout');
            }
        } else {
            checkRead(false === $body, 'Materialized after revocation or tombstone');
        }
        $reader->commit();
        if ('reader-first' === $order) {
            checkRead(1 === $writer->executeStatement($change, [$id->value]), 'Release after read');
        }
    }
}
echo "PASS two sessions, both lock orders, grant revocation, tombstone and tenant reuse\n";
