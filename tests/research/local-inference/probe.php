<?php

declare(strict_types=1);

// Standalone synthetic consumer. No secrets or production addresses.
use KaririCode\AI\Agent\Integration\Database\DatabaseCheckpoints;
use KaririCode\AI\Agent\Integration\Database\DatabaseOutboxClaim;
use KaririCode\AI\Agent\Invocation\AuthorizationBinding;
use KaririCode\AI\Agent\Invocation\AuthorizationPolicy;
use KaririCode\AI\Agent\Invocation\InvocationCheckpoint;
use KaririCode\AI\Agent\Invocation\InvocationIdentity;
use KaririCode\AI\Agent\Invocation\InvocationRecheck;
use KaririCode\AI\Agent\Invocation\InvocationTarget;
use KaririCode\AI\Agent\Invocation\PreDispatchDecision;
use KaririCode\AI\Agent\Invocation\PreDispatchGate;
use KaririCode\AI\Agent\Lifecycle\InvocationLifecycle;
use KaririCode\AI\Agent\Lifecycle\InvocationObservation;
use KaririCode\AI\Agent\Lifecycle\InvocationState;
use KaririCode\AI\Agent\Persistence\CheckpointRecord;
use KaririCode\AI\Agent\Persistence\OutboxRecord;
use KaririCode\AI\Agent\Persistence\PersistenceOutcome;
use KaririCode\AI\Agent\Tests\Support\Checkpoint\SyntheticContext;
use KaririCode\AI\Platform\Budget\BudgetDecision;
use KaririCode\AI\Platform\Budget\BudgetEntry;
use KaririCode\AI\Platform\Budget\BudgetScope;
use KaririCode\AI\Platform\Budget\ChargeReceipt;
use KaririCode\AI\Platform\Budget\Reservation;
use KaririCode\AI\Platform\Budget\ReservationKey;
use KaririCode\AI\Platform\Chat\BoundedChatModel;
use KaririCode\AI\Platform\Chat\CapabilitySet;
use KaririCode\AI\Platform\Chat\ChatCapability;
use KaririCode\AI\Platform\Chat\ChatRequest;
use KaririCode\AI\Platform\Chat\StructuredValue;
use KaririCode\AI\Platform\Contract\ChatModel;
use KaririCode\AI\Platform\Contract\ChatProvider;
use KaririCode\AI\Platform\Contract\SemanticRule;
use KaririCode\AI\Platform\Governance\DispatchOutcome;
use KaririCode\AI\Platform\Governance\GovernedInferenceExecutor;
use KaririCode\AI\Platform\Governance\SettlementStatus;
use KaririCode\AI\Platform\Integration\Database\DatabaseBudgetStore;
use KaririCode\AI\Platform\Integration\Database\DatabaseChargeAuthority;
use KaririCode\AI\Platform\Provider\ProviderOutcome;
use KaririCode\AI\Platform\Provider\ProviderResponse;
use KaririCode\AI\Platform\Provider\ResponsePolicy;
use KaririCode\AI\Platform\Schema\IntegerSchema;
use KaririCode\AI\Platform\Schema\ObjectSchema;
use KaririCode\Contract\Context\ContextStorage;
use KaririCode\Contract\DI\BindableContainer;
use KaririCode\Contract\DI\ServiceProvider;
use KaririCode\Contract\Security\Identity;
use KaririCode\Database\Contract\Connection;
use KaririCode\Database\Core\Connection\ConnectionFactory;
use KaririCode\Database\ValueObject\ConnectionParams;
use KaririCode\DependencyInjection\Core\Container;
use KaririCode\Framework\Core\Application\Application;
use KaririCode\Framework\Enum\Environment;
use KaririCode\Mcp\Core\Codec\MessageReader;
use KaririCode\Mcp\Core\Codec\Request;
use KaririCode\Mcp\Core\RequestDigest;
use KaririCode\Mcp\Tests\Support\Caller;
use KaririCode\Mcp\Tests\Support\Desk;
use KaririCode\Serializer\Core\CanonicalJson;
use KaririCode\Serializer\ValueObject\JsonObject;

/** @phpstan-assert true $ok */
function verify(bool $ok, string $stage): void
{
    if (! $ok) {
        throw new RuntimeException($stage);
    }
}

$root = require __DIR__ . '/dependencies.php';
verify(is_string($root), 'Research dependency root');
$arguments = $_SERVER['argv'] ?? null;
verify(is_array($arguments) && 4 === count($arguments) && is_string($arguments[1] ?? null) && is_string($arguments[2] ?? null) && in_array(($arguments[3] ?? null), ['timely', 'late'], true), 'Expected executable, model and receipt timing');
$late = $arguments[3] === 'late';
$source = trim((string) fgets(STDIN));
verify($source === 'Invoice 42 is paid.', 'Unexpected synthetic source');
$provider = new class ($arguments[1], $arguments[2]) implements ChatProvider {
    public int $calls = 0;

    public function __construct(private string $cli, private string $weights) {}

    public function capabilities(): CapabilitySet
    {
        return new CapabilitySet(ChatCapability::StructuredResponse);
    }

    public function complete(ChatRequest $request): ProviderResponse
    {
        ++$this->calls;
        $prompt = "<|im_start|>user\n" . $request->prompt . "<|im_end|>\n<|im_start|>assistant\n";
        $cmd = ['timeout', '-k', '2', '30', $this->cli, '-m', $this->weights, '-t', '3', '-c', '512', '-n', '32',
            '--temp', '0', '--seed', '1', '--no-display-prompt', '-no-cnv', '-p', $prompt,
            '--grammar', 'root ::= "{\\"number\\":" [0-9]+ "}"'];
        $libraries = getenv('LD_LIBRARY_PATH');
        $child = proc_open(
            $cmd,
            [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']],
            $pipes,
            null,
            ['PATH' => getenv('PATH'), 'LD_LIBRARY_PATH' => false === $libraries ? '' : $libraries],
        );
        verify(is_resource($child), 'Local provider startup');
        $raw = stream_get_contents($pipes[1], 513);
        fclose($pipes[1]);
        verify(proc_close($child) === 0 && is_string($raw) && strlen($raw) <= 512, 'Local process');
        $raw = trim($raw);
        $end = ' [end of text]';
        verify(str_ends_with($raw, $end), 'Missing terminal marker');

        return new ProviderResponse(provider: 'qwen-local', revision: 'b6000', outcome: ProviderOutcome::Completed, body: substr($raw, 0, -strlen($end)));
    }
};
$rule = new class implements SemanticRule {
    public function accepts(StructuredValue $value): bool
    {
        return $value->fields === ['number' => 42];
    }
};
verify(! $rule->accepts(StructuredValue::fromDecoded(new JsonObject(['number' => 99]))), 'Foreign evidence');
$container = new Container();
$services = new class ($provider, $rule) implements ServiceProvider {
    public function __construct(private ChatProvider $provider, private SemanticRule $rule) {}

    public function register(BindableContainer $container): void
    {
        $container->instance(ChatProvider::class, $this->provider);
        $container->instance(SemanticRule::class, $this->rule);
        $container->instance(ResponsePolicy::class, new ResponsePolicy(provider: 'qwen-local', revision: 'b6000', maxBytes: 128, maxDepth: 2));
        $container->bind(ChatModel::class, BoundedChatModel::class, singleton: true);
    }

    public function boot(): void {}
};
$app = Application::create(
    basePath: __DIR__,
    environment: Environment::Testing,
    container: $container,
    providers: [$services],
);
$report = $app->boot();
$model = $container->get(ChatModel::class);
verify($model instanceof BoundedChatModel && count($report->providers) === 1, 'Framework composition');
verify($container->get(ChatModel::class) === $model, 'Shared model');
echo "PASS framework boot and DI resolution\n";
$caller = Caller::of('actor-a', 'tenant-a');
$context = new SyntheticContext($caller);
$file = tempnam(sys_get_temp_dir(), 'kc-local-');
verify(is_string($file), 'Disposable SQLite path');
$open = static function () use ($file): Connection {
    $params = new ConnectionParams(driver: 'pdo_sqlite', database: $file, driverOptions: [PDO::ATTR_TIMEOUT => 15]);
    $writer = new ConnectionFactory()->createConnection($params);
    $writer->executeStatement('PRAGMA foreign_keys = ON');

    return $writer;
};

try {
    $connection = $open();
    $agentSql = file_get_contents($root . '/ai-agent/resources/database/agent.sql');
    verify(is_string($agentSql), 'Agent schema');
    $connection->executeStatement($agentSql);
    $budgetSql = file_get_contents($root . '/ai-platform/resources/database/budget.sql');
    verify(is_string($budgetSql), 'Budget fixture SQL');
    $connection->executeStatement($budgetSql);
    $connection->executeStatement('INSERT INTO kc_ai_budget (tenant_id,currency,price_revision,limit_micros) VALUES (?,?,?,?)', ['tenant-a','USD','synthetic',60]);
    $connection->executeStatement('INSERT INTO kc_ai_invocation_budget (tenant_id,invocation_id,currency,price_revision,limit_micros) VALUES (?,?,?,?,?)', ['tenant-a','inv-1','USD','synthetic',60]);
    $identity = InvocationIdentity::from(invocationId: 'inv-1', correlationId: 'correlation-inv-1', idempotencyKey: 'key-1', attemptId: 'attempt-inv-1');
    verify(null !== $identity, 'Invocation identity');
    $scope = new BudgetScope(tenant: 'tenant-a', currency: 'USD', priceRevision: 'synthetic');
    $reservation = Reservation::create(scope: $scope, key: new ReservationKey(id: 'reservation-1', invocation: $identity->invocationId, attempt: $identity->attemptId), ceiling: 60);
    verify(null !== $reservation, 'Reservation identity');
    $receiptSql = file_get_contents($root . '/ai-platform/resources/database/charge-receipts.sql');
    verify(is_string($receiptSql), 'Receipt schema');
    $connection->executeStatement($receiptSql);
    // A separate host fixture signs a fixed synthetic tariff. The model never sees the key.
    $keys = sodium_crypto_sign_keypair();
    $public = sodium_crypto_sign_publickey($keys);
    $issuer = 'lab/local';
    $authority = new DatabaseChargeAuthority(writer: $open(), source: $issuer, publicKey: $public);
    $entry = BudgetEntry::commit($reservation, 7);
    verify(null !== $entry, 'Synthetic tariff');
    $receipt = ChargeReceipt::forEntry($entry, 'local-1');
    verify(null !== $receipt, 'Receipt binding');
    $signature = sodium_crypto_sign_detached($receipt->message($issuer), sodium_crypto_sign_secretkey($keys));
    unset($keys);
    $store = new DatabaseBudgetStore($connection);
    $executor = new GovernedInferenceExecutor($store, $authority);
    $validated = false;
    $dispatch = static function () use ($model, $source, $late, $authority, $receipt, $signature, $connection, &$validated): DispatchOutcome {
        verify(! $connection->isTransactionActive(), 'External call inside transaction');
        $answer = $model->chat(new ChatRequest(
            prompt: $source . ' Return a JSON object with the numeric invoice number as key number.',
            capability: ChatCapability::StructuredResponse,
            schema: new ObjectSchema(['number' => new IntegerSchema(minimum: 1, maximum: 999)]),
        ));
        if (! $late) {
            verify($authority->record('tenant-a', $receipt, $signature) === BudgetDecision::Apply, 'Persist receipt');
        }
        $validated = $answer->value?->fields === ['number' => 42];

        return DispatchOutcome::knownCharge($answer, 7);
    };
    $denied = $executor->execute(authenticatedTenant: 'tenant-b', reservation: $reservation, dispatch: $dispatch);
    verify($denied->decision === BudgetDecision::Denied, 'Foreign budget');
    $execution = $executor->execute(authenticatedTenant: 'tenant-a', reservation: $reservation, dispatch: $dispatch);
    verify($validated, 'Provider did not complete the expected read');
    $fresh = new DatabaseBudgetStore($open());
    $retry = new GovernedInferenceExecutor($fresh, $authority)->execute(authenticatedTenant: 'tenant-a', reservation: $reservation, dispatch: $dispatch);
    verify($retry->status === SettlementStatus::NotDispatched && $retry->decision === BudgetDecision::Replay && $provider->calls === 1, 'Duplicate inference');
    if ($late) {
        verify($execution->status === SettlementStatus::HeldUnknown && null === $execution->result && null === $execution->actualMicros, 'Unconfirmed output escaped');
        verify($open()->executeQuery('SELECT state, actual_micros FROM kc_ai_reservation')->fetchNumeric() === ['held_unknown', null], 'Persistent unknown charge');
        verify($open()->executeQuery('SELECT reserved_micros FROM kc_ai_budget')->fetchFirstColumn() === [60], 'Persistent hold');
        verify($authority->record('tenant-a', $receipt, $signature) === BudgetDecision::Apply, 'Late receipt');
        $reader = new DatabaseChargeAuthority(writer: $open(), source: $issuer, publicKey: $public);
        verify($fresh->reconcile('tenant-a', $reservation, $reader) === BudgetDecision::Apply, 'Late settlement');
        verify(new DatabaseBudgetStore($open())->reconcile('tenant-a', $reservation, $reader) === BudgetDecision::Replay, 'Settlement replay');
    }
    verify($open()->executeQuery('SELECT reserved_micros, admission_spent FROM kc_ai_budget')->fetchNumeric() === [0, 7], 'Single settlement');
    if ($late) {
        verify($open()->executeQuery('SELECT COUNT(*) FROM kc_ai_agent_outbox')->fetchOne() === 0, 'Unexpected intent');
        echo "PASS late_receipt inference=1 held_micros=60 settled_micros=7 mcp_read=0\n";

        return;
    }
    verify($execution->status === SettlementStatus::Committed && $execution->actualMicros === 7, 'Unverified charge');
    $result = $execution->result;
    verify($result?->value?->fields === ['number' => 42], 'Unverified output');
    $desk = new Desk($caller);
    $desk->identity = static fn(): ?Identity => $context->find(Identity::class);
    $clock = static fn(): DateTimeImmutable => new DateTimeImmutable('@90');
    $desk->pdo->prepare('INSERT INTO invoices (id,tenant,customer,total) VALUES (?,?,?,?)')
        ->execute([42, 'tenant-a', 'synthetic', 17]);
    $wire = Desk::line('find_invoice', CanonicalJson::of(['id' => $result->value->fields['number']]));
    $reader = new MessageReader();
    $call = $reader->read($wire);
    verify($call instanceof Request && $call->method === 'tools/call', 'MCP request');
    verify(! ($reader->read(str_replace('"id":42', '"id":42,"id":99', $wire)) instanceof Request), 'Ambiguous arguments');
    $tool = $call->params->members['name'] ?? null;
    $arguments = $call->params->members['arguments'] ?? null;
    verify(is_string($tool) && $arguments instanceof JsonObject, 'Typed MCP arguments');
    $digest = RequestDigest::of($tool, $arguments);
    $bind = static function (string $hash) use ($context, $clock, $identity): InvocationCheckpoint {
        $target = InvocationTarget::fromDigest(action: 'read', resource: 'invoice/42', tool: 'find_invoice', argumentsDigest: $hash);
        verify(null !== $target, 'Invocation target');
        $binding = AuthorizationBinding::capture(context: $context, target: $target, expiresAt: new DateTimeImmutable('@100'), at: $clock());

        verify(null !== $binding, 'Authorization binding');

        return InvocationCheckpoint::proposed($identity, $binding);
    };
    $initial = $bind($digest);
    $binding = $initial->binding;
    $original = static fn(string $tenant, string $id): ?InvocationCheckpoint
        => $tenant === $binding->tenantId && $id === $identity->invocationId ? $initial : null;
    $checkpoints = new DatabaseCheckpoints($connection, $original);
    verify($checkpoints->register($initial, 1) === PersistenceOutcome::Inserted, 'Register');
    $policy = new class ($desk, $context, $digest) implements AuthorizationPolicy {
        public function __construct(private Desk $desk, private ContextStorage $context, private string $digest) {}

        public function allows(AuthorizationBinding $binding, DateTimeImmutable $at): bool
        {
            $caller = $this->context->find(Identity::class);

            return $caller !== null && ! $caller->isAnonymous()
                && $binding->actorId === $caller->subject
                && $binding->tenantId === $caller->claim('tenant_id')
                && $binding->target->tool === 'find_invoice'
                && $binding->target->argumentsDigest === $this->digest
                && $at < $binding->expiresAt
                && $this->desk->rights->allows($caller, $binding->target->tool);
        }
    };
    verify($policy->allows($binding, $clock()), 'Initial authorization');
    $recheck = new InvocationRecheck(context: $context, target: $binding->target, now: $clock);
    $lifecycle = new InvocationLifecycle();
    $advance = static function (InvocationCheckpoint $record, InvocationObservation $event) use ($recheck, $lifecycle): InvocationCheckpoint {
        $proposal = $record->prepare(expectedRevision: $record->revision, observation: $event, lifecycle: $lifecycle, recheck: $recheck);

        return $proposal->replacement ?? throw new RuntimeException('Refused checkpoint transition');
    };
    $authorized = $advance($initial, InvocationObservation::AuthorizationVerified);
    verify($checkpoints->commitTransition(new CheckpointRecord($authorized, 2), $initial->revision) === PersistenceOutcome::Saved, 'Authorization checkpoint');
    $running = $advance($authorized, InvocationObservation::DispatchIntentCommitted);
    $intent = new OutboxRecord(
        tenantId: $binding->tenantId,
        invocationId: $identity->invocationId,
        attemptId: $identity->attemptId,
        requestHash: $binding->requestHash,
        dispatchRevision: $running->revision->value,
        status: 'pending',
    );
    verify($checkpoints->commitTransition(next: new CheckpointRecord($running, 3), expectedRevision: $authorized->revision, outbox: $intent) === PersistenceOutcome::Saved, 'Atomic intent');
    $restart = new DatabaseCheckpoints($open(), $original);
    $pending = $restart->load($binding->tenantId, $identity->invocationId);
    verify($pending !== null && $pending->checkpoint->state === InvocationState::Running, 'Recover pending read');
    $gate = new PreDispatchGate(policy: $policy, claim: new DatabaseOutboxClaim($connection, $pending), now: $clock);
    $expired = new InvocationRecheck(context: $context, target: $binding->target, now: static fn(): DateTimeImmutable => $binding->expiresAt);
    verify($gate->authorize(binding: $pending->checkpoint->binding, recheck: $expired, attemptKey: $identity->attemptId) === PreDispatchDecision::BindingMismatch, 'Expired binding');
    verify($connection->executeQuery('SELECT status FROM kc_ai_agent_outbox')->fetchFirstColumn() === ['pending'], 'Refusal preserves intent');
    $authorize = static fn(): PreDispatchDecision => $gate->authorize(binding: $pending->checkpoint->binding, recheck: $recheck, attemptKey: $identity->attemptId);
    $context->clear();
    verify($authorize() === PreDispatchDecision::BindingMismatch, 'Missing principal');
    verify(! $desk->say($wire)->isAnswer(), 'MCP refused missing principal');
    foreach ([Caller::of('actor-b', 'tenant-a'), Caller::of('actor-a', 'tenant-b')] as $other) {
        $context->store(Identity::class, $other);
        verify($authorize() === PreDispatchDecision::BindingMismatch, 'Principal changed after recovery');
    }
    verify($open()->executeQuery('SELECT COUNT(*) FROM kc_ai_agent_receipt')->fetchOne() === 0, 'Premature claim');
    $context->store(Identity::class, $caller);
    verify($authorize() === PreDispatchDecision::Authorized && ! $connection->isTransactionActive(), 'Dispatch permit');
    $answer = $desk->say($wire);
    verify($answer->isAnswer() && $answer->at('result', 'structuredContent', 'id') === 42, 'Server response');
    verify($answer->at('result', 'structuredContent', 'total') === 17, 'Unexpected record');
    verify($authorize() === PreDispatchDecision::AlreadyClaimed, 'Duplicate dispatch');
    $completed = $advance($pending->checkpoint, InvocationObservation::CompletionVerified);
    verify($restart->commitTransition(new CheckpointRecord($completed, 4), $pending->checkpoint->revision) === PersistenceOutcome::Saved, 'Complete read');
    verify($checkpoints->load('tenant-a', 'inv-1')?->checkpoint->state === InvocationState::Succeeded, 'Persisted success');
    verify($open()->executeQuery('SELECT status FROM kc_ai_agent_outbox')->fetchFirstColumn() === ['closed'], 'Retire intent');
    $desk->rights->revoke('find_invoice');
    verify($authorize() === PreDispatchDecision::PolicyDenied, 'Agent revocation');
    verify(! $desk->say($wire)->isAnswer() && $desk->findInvoice->runs === 1, 'Independent server revocation');
    verify($restart->register($bind($digest), 5) === PersistenceOutcome::Replayed, 'Replay');
    verify($restart->register($bind(str_repeat('f', 64)), 5) === PersistenceOutcome::Conflict, 'Conflicting replay');
    echo "PASS invoice=42 inference=1 mcp_read=1 identity_recheck=passed revoked_retry=denied agent=succeeded outbox=closed replay=1 conflict=1 settled_micros=7\n";
} finally {
    $context->clear();
    unlink($file);
}
