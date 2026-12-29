# K1 database boundary research

Status: research only; runtime entry and admission remain blocked.

Scope: KC-AI-012-R02–R04, accepted ADR-003 §5–7 and entry controls K1-03,
K1-04, K1-05, K1-07 and K1-08. These are infrastructure diagnostics with
synthetic actors and data, not a production adapter, application-level
authorization decision or ASVS/ARFA claim.

## Two-session experiment on 2026-12-29

The [consumer instructions](../../tests/research/local-inference/README.md)
describe the runnable grant and tombstone experiment. PHP 8.4.29 with
Database 5.1.1, Authorization 5.3.0, Tenancy 5.3.0, PostgreSQL 17.12 and
pgvector 1.0.0 passed both write orders on disposable local connections.
This narrower run does not replace the archived studies below.

## Retained observations

Three independently captured prior research outputs were checked against
their per-file manifests and archive digests. Their observed environment was
PostgreSQL 17.12, pgvector 1.0.0; the PHP diagnostics used PHP 8.4.29.
The current draft comparison revalidates the output sequence, not the
database execution. The original archives remain externally retained.

| Research | Observations | Boundary |
| --- | ---: | --- |
| RLS, explicit predicate and session isolation | 16 | Synthetic roles and tenant scope |
| Revocation and tombstone linearization | 18 | Synthetic grant/source records and separate authenticated sessions |
| Exact ranking and scan/time budgets | 11 | Synthetic scoped query via a reviewed Database candidate, not a Knowledge adapter |

Archive SHA-256, in table order:

- `845c164c4e799a667c20635e10669ba761890679a07b625bbaf4b108abc1df01`
- `3eef6434bfcf27eb69fbe6a850ea10521ba4319b6728e8336a6840b5dab52b79`
- `c102f3db335b960ffc5eb56cd41ff97788b4a96360aaf578515ccb3d2f294755`

Corresponding raw run.log SHA-256:

- `1f8bba4b9e8f571cb6a8d59f520eba5ff5d544e7f0f8eecabdc9f727f397910f`
- `f27b2b5eefa1d83dd4f0676699d3b8c0af42ce198a55e47a2590a2a8c4784cd5`
- `cb5643f0abe44f6ad171b6feea1d3b0613faccb8dac2844ceeec5e10da051b2d`

Captured logs are not signatures or proof of authenticity. The output checker
checks only an expected version and complete ordered sequence; a fabricated
matching log can pass. Trusted execution, evidence provenance and exact
candidate binding remain separate admission requirements.

## Reproduce the RLS research locally

Retrieve and verify the first retained research archive above before running
its `k1-rls-tcp-proof/run-tcp.sh` fixture. This runner is not yet imported
into the repository: the pinned DevKit secret scanner flags the psql
variable used to bind a newly generated throwaway password as a hard-coded
secret. The finding requires toolchain review; no rule is disabled. The
independent output verifier does not depend on the unavailable runner.

Use a disposable unprivileged host with matching PostgreSQL 17.12 binaries
and pgvector 1.0.0 extension installed, plus OpenSSL and Python 3.10+. Provide
the distribution root, not a running external database. The script creates
its own temporary cluster, localhost-only SCRAM-authenticated connections and
random throwaway passwords, uses a fixed research port 55433 (which must be
free), then destroys just that temporary cluster on exit. It never connects
to a supplied external database. The negative cases intentionally disable
RLS or grant BYPASSRLS **only in this disposable cluster**.

```bash
PG_NATIVE_ROOT=/path/to/extracted/root bash /path/to/k1-rls-tcp-proof/run-tcp.sh > /tmp/k1-rls.log 2>&1
python3 tests/research/check-k1-boundaries.py rls /tmp/k1-rls.log
```

A successful log rejects unsafe roles and shows both barriers separately.
It also observes that session-wide settings survive commit and that an
application role can set a different tenant value. The setting is not
authenticated authority: trusted scope derivation and control of the
query boundary are mandatory.

The revocation and ranking log profiles accept captured output from their
separate research harnesses, not the RLS script:

```bash
python3 tests/research/check-k1-boundaries.py revocation /path/to/revocation.log
python3 tests/research/check-k1-boundaries.py ranking /path/to/ranking.log
python3 tests/research/test-k1-boundaries.py
```

The synthetic verifier controls run in draft CI with both ordinary and
optimized Python. No database is invoked by those controls.

## Design consequences, not new requirements

- Authorization and source revision checks need a defined linearization
  point. The prior synthetic fixture used READ COMMITTED and held share locks
  on the relevant grant and source rows until commit. Revocation already
  committed before that point was denied, and writers overlapping that
  point were blocked. Without locks, stale buffered bytes were demonstrated.
  Do not release buffered content after a failed or uncertain commit.
  This is not atomic network delivery or external-policy authorization.
- PostgreSQL locking reads require UPDATE privileges; the prior fixture
  restricted this privilege to an inert boolean protected by a CHECK.
  Reader no-op updates and lock-based resource exhaustion remain concerns;
  production least privilege and concurrency require review.
- A materialized candidate set capped at scan budget + 1 distinguishes a
  complete result from an exhausted budget. It does not bound physical I/O
  or guarantee deadlines. A separate statement timeout was observed to
  cancel a deliberately slow query, roll back, and clear the tenant setting.
  The 16,000-dimensional bound produced finite L2 values; out-of-bound
  synthetic sabotage produced non-finite arithmetic.
- Unknown source/tenant authority, incomplete scans and non-finite distances
  may not produce an unqualified result. No approximation or cache is
  introduced here.

## Outstanding

K1-03–05 and K1-07/08 remain NOT_RUN against the actual consumer and package.
The PostgreSQL observations do not authorize runtime entry, or demonstrate
the complete application trust boundary, source digest, provider integration,
independent review, ARFA/ASVS or G6. The admitted observed-number Serializer
release and registry-bearing Exception release remain prerequisites.
