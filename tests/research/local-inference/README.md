# Local inference and replay experiment

This opt-in development experiment uses synthetic data, a local model and
a disposable database. No network provider, production credentials, real
tools, billable dispatch, or runtime admission are involved.

## Reproduction

From the Knowledge root run `bash tools/ci/setup-inference.sh` with Git and
Composer. It fetches three public source revisions and builds one isolated
consumer under `build/inference`. The experiment uses Framework 6.6.0 to
boot a service provider and DI 5.4.1 to resolve the shared ChatModel. The
consumer uses KaririCode Database for fresh SQLite connections.
It loads the Agent test context and MCP test desk and caller from source. Run on Linux x86-64
with PHP 8.4, PDO SQLite, Sodium, mbstring, Python 3.10+, GNU timeout and psql 17.
Use the official checksummed DevKit for each repository's separate gates.

Provide a new isolated PostgreSQL 17 cluster on IPv4 loopback. Install
pgvector 1.0.0 and create the vector extension in the disposable postgres
database. Use PGHOST=127.0.0.1, PGPORT and PGUSER with a local setup role
that can create roles and tables. Do not use an existing application cluster.
The transaction creates a non-owner role and forces RLS. The session switches
to that role before every search and rolls back all fixture data.
The single-user backend bypasses isolation and cannot substitute for this run.

Use llama.cpp b6000, the official Ubuntu x64 ZIP with SHA-256
66244356dd242ae3a2510929ec4a840db65a3f9e7ad712918dbf02a266badfa5.
Verify the archive before extracting the executable and accompanying shared
libraries. Use Qwen/Qwen2.5-0.5B-Instruct-GGUF at revision
9217f5db79a29953eb74d5343926648285ec7e67, qwen2.5-0.5b-instruct-q4_k_m.gguf.
The driver checks the CLI and model digests. No model files are distributed.

Run from this directory with the extracted libraries on LD_LIBRARY_PATH.

    python3 run.py /absolute/path/llama-cli /absolute/path/model.gguf

## Scope of the evidence

The SQL uses fixed synthetic vectors with a deliberate tie, a nearer foreign
row and an incompatible space. A scan over budget emits no winner. The driver
requires the entire ordered transcript before releasing the known synthetic
sentence. Single-session revocation and tombstone controls do not establish
concurrency safety. This does not produce embeddings or restore domain objects.

The grammar restricts the output to a number field without specifying 42.
The host knows the expected answer and checks it independently. It owns the
tool name and verifies the structured number before creating the MCP request.
The MCP Desk fixture runs McpServer with disposable streams in process.
The typed find_invoice handler must return invoice 42 with the expected
total. Revoke its permission and repeat the same request. The handler must
have run exactly once. This exercise does not cover transport supervision or HTTP.

The Agent uses its operational SQLite checkpoint and outbox adapters.
The policy, binding recheck and MCP identity resolver read the same request
context. The principal and clock are synthetic. After recovery, clear the
principal, change the actor within the tenant and change only the tenant.
Each refusal must preserve the unclaimed intent. Restoring the original
principal permits one read. Clear the context on exit. The reservation and the tool intent share
invocation and attempt identifiers. A second connection recovers the pending
intent. An independent expired-context control must leave the intent pending.
A valid context can claim it once. The same live rights fixture backs the
Agent policy and the MCP server. Verify the response before committing
success and closing the outbox. Check duplicate claims, revoked access,
replay and conflicting key reuse independently. This proves one controlled
read, without a distributed transaction or a general exactly-once guarantee.

## Tested development inputs

Run two independent processes with fresh SQLite databases. Both use
GovernedInferenceExecutor and a synthetic host tariff of seven micro-units.
The host signs an attempt-bound receipt with a disposable key. No fee is
derived from model output or token counts. Neither case bills a provider.

| Receipt timing | Expected operational trace |
| --- | --- |
| Late | Withhold the validated response. Retain 60 with unknown actual cost. Persist the late receipt, reconcile once and replay from a fresh connection. No Agent intent or MCP read. |
| Timely | Confirm seven units, expose the validated result, then allow one MCP read. Verify the closed intent, denied retry and conflicting replay. |

Each case exercises a foreign-tenant refusal and a duplicate reservation.
Exactly one model call per case is allowed. The two processes together run
two inferences. The PHP consumer accepts the timing argument after the CLI
and model paths. Use the Python driver for digest checks and SQL controls.

The operational runs used the component commits listed below with PHP 8.4.29,
PostgreSQL 17.12 and pgvector 1.0.0. The model runs on CPU. The real model run is opt-in.
CI uses a deterministic synthetic process for both receipt timings. The historical manual budget
flow below is retained only as a record of the earlier experiment.

## Static analysis with actual development dependencies

The [setup script](../../../tools/ci/setup-inference.sh) pins the exact source
commits, including Agent and MCP test fixtures omitted from distributions.
[consumer.json](consumer.json) specifies the released KaririCode dependencies.
Composer resolves transitive dependencies at setup and audits the generated
consumer lock. The library retains its separate, committed lock.

From the Knowledge root with the workflow-pinned DevKit 1.15.0:

    bash tools/ci/setup-inference.sh
    kcode --no-docker run phpstan analyse --no-progress --memory-limit=1G

The analysis retains the root configuration and all its paths. The
bootstrap registers actual Composer and fixture classes; it introduces no
stubs or ignored diagnostics. A deterministic local process returning the
known synthetic structured response can exercise the PHP consumer and
its rejection controls independently of model inference. Such a process
fixture is not an LLM or PostgreSQL admission result. The original model
run above remains a separate historical observation.

## Historical fixture replay on 2026-12-28

The disposable PostgreSQL 17.12 cluster used authenticated IPv4 loopback,
pgvector 1.0.0 and the non-owner research role. With the same tenant and
the original actor predicate, switching the session actor to an ungranted
principal returned neither a candidate nor source bytes. Restoring the
original actor restored the authorized read. Omitting the switch in a
disposable control copy made the driver refuse inference.

The checked Qwen and llama.cpp artifacts above ran on CPU with PHP 8.4.29,
Platform `0d5d9192765c7cbd5d55ee253df5a109b69bea87`,
Agent `60d2e181aafe8236aa222773f785949fd741c375` and
MCP `c48a6db8e8b7b98be3fa01e24a8bded7f7a2058f`.
One inference yielded invoice 42, one MCP read succeeded and the revoked
retry was denied. The independent Agent fixture recorded one effect, one
replay and one conflict. The manual reservation retained 60 micro-units
with unknown actual cost. This exercise uses the committed Knowledge lock,
fixed vectors and test fixtures. It does not exercise governed dispatch,
concurrent revocation or a production Knowledge runtime.

Separately, the isolated Exception 3 experiment's 2,004-row output passed
the ordered single-user PostgreSQL transfer diagnostic, including the
rounding divergence and the deliberate one-row mismatch. This transfer
test cannot establish tenant isolation.

## Two-session retrieval control

Run this optional diagnostic separately, after the inference experiment or
in another disposable cluster. It commits test tables and a cluster-wide
NOLOGIN role. Use a **fresh, disposable PostgreSQL 17 cluster** on IPv4
loopback, with pgvector 1.0.0 available and PDO PostgreSQL enabled. Supply
PGPORT, PGUSER and PGPASSWORD for the local setup role. From the repo root:

    export PGHOST=127.0.0.1 PGDATABASE=k1_lab
    createdb k1_lab
    psql -X -v ON_ERROR_STOP=1 -c 'CREATE EXTENSION vector'
    php tests/research/local-inference/retrieval.php

Discard the test cluster after the run. Do not point this at an existing
application database. CI analyzes this script but does not start PostgreSQL.

The controlled fixture has two eligible rows and a two-row budget. The
third slot detects overflow. The oracle requires the entire expected tie
before looking up the first chunk. TenantContext, LayeredAuthorizer and
Database are exercised with a synthetic principal. The reader switches to
a restricted non-owner role in every transaction. The tenant and actor
settings are transaction-local, unlike a session-wide connection hook.

The materialization query uses READ COMMITTED and locks both the grant
and document rows for share. This is the read decision point. An earlier
committed revocation or tombstone yields no body. A later writer must time
out with SQLSTATE 55P03 while those locks are held and succeed after commit.
The test covers these four schedules on one database, not external policy
changes, arbitrary corpora or production connection-pool admission.
