<?php

declare(strict_types=1);

// Standalone synthetic consumer. No secrets or production addresses.
use KaririCode\AI\Agent\Invocation\AuthorizationBinding;
use KaririCode\AI\Agent\Invocation\InvocationCheckpoint;
use KaririCode\AI\Agent\Invocation\InvocationTarget;
use KaririCode\AI\Agent\Lifecycle\InvocationObservation;
use KaririCode\AI\Agent\Tests\Support\Checkpoint\CheckpointFixture;
use KaririCode\AI\Agent\Tests\Support\Checkpoint\DatabaseCheckpointProofStore;
use KaririCode\AI\Agent\Tests\Support\Checkpoint\DatabaseOutboxProofStore;
use KaririCode\AI\Agent\Tests\Support\Checkpoint\ProofConnection;
use KaririCode\AI\Agent\Tests\Support\Checkpoint\ProofOutcome;
use KaririCode\AI\Platform\Budget\BudgetDecision;
use KaririCode\AI\Platform\Budget\BudgetEntry;
use KaririCode\AI\Platform\Budget\BudgetScope;
use KaririCode\AI\Platform\Budget\Reservation;
use KaririCode\AI\Platform\Budget\ReservationKey;
use KaririCode\AI\Platform\Chat\BoundedChatModel;
use KaririCode\AI\Platform\Chat\CapabilitySet;
use KaririCode\AI\Platform\Chat\ChatCapability;
use KaririCode\AI\Platform\Chat\ChatRequest;
use KaririCode\AI\Platform\Chat\StructuredValue;
use KaririCode\AI\Platform\Contract\ChatProvider;
use KaririCode\AI\Platform\Contract\SemanticRule;
use KaririCode\AI\Platform\Integration\Database\DatabaseBudgetStore;
use KaririCode\AI\Platform\Provider\ProviderOutcome;
use KaririCode\AI\Platform\Provider\ProviderResponse;
use KaririCode\AI\Platform\Provider\ResponsePolicy;
use KaririCode\AI\Platform\Schema\IntegerSchema;
use KaririCode\AI\Platform\Schema\ObjectSchema;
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
    if (!$ok) {
        throw new RuntimeException($stage);
    }
}

$root = require __DIR__ . '/dependencies.php';
verify(is_string($root), 'Research dependency root');
verify(3 === count($argv), 'Expected executable and model paths');
$source = trim((string) fgets(STDIN));
verify($source === 'Invoice 42 is paid.', 'Unexpected synthetic source');
$provider = new class ($argv[1], $argv[2]) implements ChatProvider {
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
verify(!$rule->accepts(StructuredValue::fromDecoded(new JsonObject(['number' => 99]))), 'Foreign evidence');
$model = new BoundedChatModel(provider: $provider, policy: new ResponsePolicy(provider: 'qwen-local', revision: 'b6000', maxBytes: 128, maxDepth: 2), semantics: $rule);
$db = ProofConnection::sqlite();
try {
    $db->provision();
    $connection = $db->open();
    $budgetSql = file_get_contents($root . '/ai-platform/resources/database/budget.sql');
    verify(is_string($budgetSql), 'Budget fixture SQL');
    $connection->executeStatement($budgetSql);
    $connection->executeStatement('INSERT INTO kc_ai_budget (tenant_id,currency,price_revision,limit_micros) VALUES (?,?,?,?)', ['tenant-a','USD','synthetic',60]);
    $connection->executeStatement('INSERT INTO kc_ai_invocation_budget (tenant_id,invocation_id,currency,price_revision,limit_micros) VALUES (?,?,?,?,?)', ['tenant-a','inv-1','USD','synthetic',60]);
    $fixture = new CheckpointFixture();
    $scope = new BudgetScope(tenant: 'tenant-a', currency: 'USD', priceRevision: 'synthetic');
    $reservation = Reservation::create(scope: $scope, key: new ReservationKey(id: 'attempt-inv-1', invocation: 'inv-1', attempt: 'attempt-1'), ceiling: 60);
    verify(null !== $reservation, 'Reservation identity');
    $store = new DatabaseBudgetStore($connection);
    verify($store->apply('tenant-b', BudgetEntry::reserve($reservation)) === BudgetDecision::Denied, 'Foreign budget');
    verify($store->apply('tenant-a', BudgetEntry::reserve($reservation)) === BudgetDecision::Apply, 'Reservation');
    try {
        $result = $model->chat(new ChatRequest(
            prompt: $source . ' Return a JSON object with the numeric invoice number as key number.',
            capability: ChatCapability::StructuredResponse,
            schema: new ObjectSchema(['number' => new IntegerSchema(minimum: 1, maximum: 999)]),
        ));
    } finally {
        verify($store->apply('tenant-a', BudgetEntry::hold($reservation)) === BudgetDecision::Apply, 'Unknown cost');
    }
    verify($result->value?->fields === ['number' => 42], 'Unverified output');
    $desk = new Desk(Caller::of('actor-a', 'tenant-a'));
    $desk->pdo->prepare('INSERT INTO invoices (id,tenant,customer,total) VALUES (?,?,?,?)')
        ->execute([42, 'tenant-a', 'synthetic', 17]);
    $wire = Desk::line('find_invoice', CanonicalJson::of(['id' => $result->value->fields['number']]));
    $reader = new MessageReader();
    $call = $reader->read($wire);
    verify($call instanceof Request && $call->method === 'tools/call', 'MCP request');
    verify(!($reader->read(str_replace('"id":42', '"id":42,"id":99', $wire)) instanceof Request), 'Ambiguous arguments');
    $tool = $call->params->members['name'] ?? null;
    $arguments = $call->params->members['arguments'] ?? null;
    verify(is_string($tool) && $arguments instanceof JsonObject, 'Typed MCP arguments');
    $digest = RequestDigest::of($tool, $arguments);
    $bind = static function (string $hash) use ($fixture): InvocationCheckpoint {
        $target = InvocationTarget::fromDigest(action: 'read', resource: 'invoice/42', tool: 'find_invoice', argumentsDigest: $hash);
        verify(null !== $target, 'Invocation target');
        $binding = AuthorizationBinding::capture(context: $fixture->context, target: $target, expiresAt: new DateTimeImmutable('@100'), at: $fixture->at);

        verify(null !== $binding, 'Authorization binding');

        return InvocationCheckpoint::proposed($fixture->record()->identity, $binding);
    };
    $record = $bind($digest);
    $checkpoints = new DatabaseCheckpointProofStore($db->open(), $fixture->context);
    verify($checkpoints->register($record, $fixture->at) === ProofOutcome::Inserted, 'Register');
    foreach ([InvocationObservation::AuthorizationVerified, InvocationObservation::DispatchIntentCommitted] as $event) {
        verify($checkpoints->compareAndSwap(checkpoint: $record, expected: $record->revision, observation: $event, at: $fixture->at) === ProofOutcome::Saved, 'CAS');
        $record = $fixture->transition($record, $event);
    }
    verify($record->binding->matchesContext(context: $fixture->context, target: $record->binding->target, at: $fixture->at), 'Binding expired');
    $answer = $desk->say($wire);
    verify($answer->isAnswer() && $answer->at('result', 'structuredContent', 'id') === 42, 'Server response');
    verify($answer->at('result', 'structuredContent', 'total') === 17, 'Unexpected record');
    $desk->rights->revoke('find_invoice');
    verify(!$desk->say($wire)->isAnswer() && $desk->findInvoice->runs === 1, 'Revocation must precede a repeated handler');
    foreach ([ProofOutcome::Delivered, ProofOutcome::Replayed] as $expected) {
        $outbox = new DatabaseOutboxProofStore($db->open(), $fixture->context);
        verify($outbox->deliver($record, $fixture->at) === $expected, 'Cooperative delivery');
    }
    $restart = new DatabaseCheckpointProofStore($db->open(), $fixture->context);
    verify($restart->register($bind($digest), $fixture->at) === ProofOutcome::Replayed, 'Replay');
    verify($restart->register($bind(str_repeat('f', 64)), $fixture->at) === ProofOutcome::Conflict, 'Conflicting replay');
    verify((new DatabaseBudgetStore($db->open()))->apply('tenant-a', BudgetEntry::reserve($reservation)) === BudgetDecision::Replay, 'Reservation replay');
    $held = $db->open()->executeQuery("SELECT state FROM kc_ai_reservation WHERE tenant_id = 'tenant-a' AND invocation_id = 'inv-1' AND attempt_id = 'attempt-1' AND actual_micros IS NULL");
    verify($held->fetchFirstColumn() === ['held_unknown'], 'Persistent unknown charge');
    verify($provider->calls === 1 && $connection->executeQuery('SELECT effect_count FROM kc_ai_effect_proof')->fetchFirstColumn() === [1], 'Effect count');
    verify($connection->executeQuery('SELECT reserved_micros FROM kc_ai_budget')->fetchFirstColumn() === [60], 'Persistent hold');
    echo "PASS invoice=42 inference=1 mcp_read=1 revoked_retry=denied synthetic_effect=1 replay=1 conflict=1 held_micros=60\n";
} finally {
    $db->remove();
}
