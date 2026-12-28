# K1 entry gate — accepted scope, not admitted

Baseline: signed AI Knowledge main `664f7b7`; shared AI Platform
`ae4b514`, Specification 4.9.0, ARFA 1.3; DevKit 1.12.1. This review
prepares the entry gate required by the [portfolio blueprint][blueprint],
sections 4, 8.4, 11, 12.1 and 15. No runtime source is added.

## Reuse review

The following release tag objects were reported signature-verified by GitHub.
A signed tag is not a K1 admission verdict. Confirm the selected dependency
lock and all relevant evidence at runtime entry.

| Component | Published revision (commit) | Reuse and boundary |
| --- | --- | --- |
| Serializer 4.0.0 | `79e23991f282210ec2df4ce9e0bc408f0bdffc75` | Signed release; locked observed-number API, StrictJsonReader and CanonicalJson |
| Contract 2.17.2 | `4a3263ef4f2353ec5f5e23020032aa49c144fd51` | Security Identity and official exception interfaces; no duplicate shared contract |
| Exception 2.2.2 | `968966f8e5256bf7da01eb15bcd453126c6d57b2` | Official exception families and named factories; installed registry predates AIK allocation |
| Authorization 5.2.1 | `be0d650df9612741ec7c4a4a29f60f4f3304577b` | Package-local Authorizer and AuthorizationContext accepting Contract Identity; consumer integration adapter, no duplicate authorization engine |
| Tenancy 5.2.2 | `489ed840e32bc5f51bc7ab7e6decc28c98b31dc2` | TenantContext and TenantId from authenticated application context; never a model argument |
| Database 5.1.1 | `9268d8c9df94ae38905057d5285f7a17c61f1339` | Connection executeQuery/executeStatement/transactional; bound SQL and explicit PostgreSQL-specific adapter, no new DB abstraction |

The Database, Authorization and Tenancy integration belongs at the consumer
boundary; the exact package split and lock must be reviewed before the first
runtime commit. No new shared contract is proposed. K1-specific immutable
lineage, vector-space and retrieval result data are domain concerns, not
substitutes for existing mechanisms. Name each actual type and its rationale
in the subsequent package-entry review before implementing it. AI Platform
embedding provider calls remain out of scope; synthetic vectors suffice.

The error-code registry is currently [allocated in Exception main][registry]
as AIK 5900–5999. The published Exception 2.2.2 dist registry still declares
5600–5999 free ([pinned registry][old-registry]). Do not claim a vendor-local
registry check has passed; a signed registry-bearing release or an officially
approved pinned authoritative registry mechanism is a prerequisite.

## Numeric diagnostic

The existing broad JSON shape and actual Serializer were compared for seven
lineage records: index 0, 2^53-1, 2^53, 2^53+1 and dimensions 1, 16000, 16001.
All are shape-valid; Serializer rejects only 2^53+1. The proposed storage
domain accepts 0, 2^53-1, dimensions 1 and 16000, rejects all three remaining
cases. This is a proposal-specific check, not a schema change.

The native C diagnostic mirrors pgvector 1.0.0's binary32 L2 accumulation.
Both opposite FLT_MAX endpoints and +/-1e20 are finite coordinates but
produce infinite accumulated distance. At the proposed bound +/-2^54 across
16,000 dimensions the observed sum is finite (0x1.f4p+123). The C diagnostic
is not compiled PostgreSQL integration evidence. A later
[transfer diagnostic](K1-QUANTIZATION-STUDY.md) verifies 2,004 staged values
against actual PostgreSQL 17.12 and pgvector 1.0.0 in single-user mode.
Range, finite score, ranking and authenticated multi-session integration
remain mandatory runtime checks; the diagnostic does not establish them.

Reproduce the pinned Serializer controls, with a verified PHP and Composer
autoloader from Serializer 3.3.0:

```bash
python3 tests/research/check_k1_bounds.py /path/to/php /path/to/vendor/autoload.php
cc -std=c17 -O2 -fno-fast-math -Wall -Wextra -Werror tests/research/float32-bound.c -lm -o /tmp/k1-float32
/tmp/k1-float32
```

The separate [database-boundary research](K1-DATABASE-BOUNDARIES.md)
records real synthetic PostgreSQL observations outside the K1 runtime and
provides executable checks for the captured output. Those observations do not
remove any package-entry prerequisite or substitute for the planned controls.

## Entry checklist (no gate relaxed)

| Condition | Status |
| --- | --- |
| First consumer: accepted Examples `labs/knowledge-lineage`; isolated synthetic two-tenant corpus | PASS scope decision; consumer NOT_RUN |
| Reuse review: signed release revisions and relevant public APIs above | REVIEW |
| Accepted ADR-001/002; ADR-003 storage, authority, and numeric semantics | PASS maintainer ADR-003 acceptance including staged quantization; implementation NOT_RUN |
| Observed-number API from a signed and admitted Serializer release | PASS dependency entry: 4.0.0 locked; 2,004 transfer patterns and exact-bound conformance controls reproduced |
| AIK code allocation on main | PASS documentary allocation; signed dist registry BLOCKED |
| Spec §31 library manifest, tools/locks, root configurations, exact dependency admission | NOT_RUN; prepare against accepted scope |
| Threat model and negative acceptance criteria | REVIEW; runtime evidence NOT_RUN |
| Runtime source, applicable quality/security/performance, ARFA/ASVS and independent admission | NOT_RUN |

## Signed dependency refresh — 2026-12-27

The [signed Serializer 4.0.0 release][serializer-release] now provides the
required observed-number API. Composer resolved exactly 4.0.0 from the
published distribution; Contract 2.17.2 and Exception 2.2.2 remain unchanged.
PHP 8.4.29 produced 2,004 staged transfer rows with the original SHA-256
`8aee5895e1241fdfa763a3b5552307eb280b2f606e23b97909d9b8b272cb1d49`;
the independent C oracle matched all 2,004. Dependency conformance tests
verify an exact out-of-bound numeric source and staged midpoint rounding
without modifying the original lexeme. PHP 8.5 reproduction is pending.
This closes the Serializer entry dependency only, not the full K1 gate.

## Dependency and research refresh — 2026-12-28

At this historical refresh the lock selected [Serializer 4.0.1](https://github.com/KaririCode-PHP/serializer/releases/tag/v4.0.1),
commit `ea9933f7cb4df7059df6058733715f198a2798ad`. No other locked package
changed. PHP 8.4.29 reproduced all 2,004 transfer rows with the same SHA-256
listed above; the independent C oracle matched them all. The three dependency
conformance tests (32 assertions) passed. The published Exception 3.0.0
registry now records AIK 5900–5999, but the installed Exception 2.2.2 lock
still lacks that allocation; its dependency migration remains blocked by
Serializer's released Exception constraint.

The optional cross-repository experiment now checks the actual nullable and
mixed values before use. With the three exact development dependencies and
real fixture classes described in its README, DevKit 1.14.2 PHPStan max
analyzed the unchanged root paths: zero errors (143 without the dependency
bootstrap on the previous candidate). A deterministic local response process
passed the synthetic read, replay and budget-hold trace; wrong structured
value, missing terminal marker and failed process were rejected. These are
consumer and dependency diagnostics, not a new real LLM or database run.
No runtime entry or admission is declared.

## Published Exception 3 dependency transition — 2026-12-28

The current Composer lock selects Exception 3.0.1 and Serializer 5.0.0
from their signed releases. The installed registry includes AIK 5900–5999.
The six dependency conformance tests (46 assertions) pass on PHP 8.4.29
with DevKit 1.15.0; runtime admission remains NOT_RUN. See
[K1 package-entry preparation](K1-PACKAGE-ENTRY.md) for exact revisions.

## Runtime acceptance criteria (planned)

| Test | Requirement / negative control | Evidence needed |
| --- | --- | --- |
| K1-01 | R01: exact JSON numeric limits; tampered source bytes or lineage | Reject before persistence and reproduce digest from data |
| K1-02 | R02/NEG-03: conflicting model tenant, absent/inactive context | Zero DB calls and no unauthorized result |
| K1-03 | R02: omitted tenant predicate with RLS enabled; RLS disabled with predicate retained | Each barrier independently rejects cross-tenant read/write |
| K1-04 | R02: owner/bypass role, pooled session, missing tenant setting | Refuse session configuration; no stale context during reuse |
| K1-05 | R02: grant revoked or tombstone committed before materialization | Deny bytes; concurrency test at the chosen linearization point |
| K1-06 | R03: unknown/mismatched model, revision, dimensions; non-finite, oversized or out-of-range coordinates | Reject before comparison; include positive 1 and 16,000 dimension controls |
| K1-07 | R03: finite input with non-finite distance, quantization and tied distances | Fail closed; verify exact source bounds before rounding, staged binary32 bits via vector_send, canonical storage-only zero, finite exhaustive oracle over stored binary32 and stable tie break |
| K1-08 | R02/R03: bounded scan, interruption and timeout | Explicit incomplete outcome; no broadened authority/top-k claim |
| K1-09 | R01/R02: same data under different tenants or changed source digest | No cross-tenant provenance or cache reuse; reauthorize materialization |

These planned cases complement the existing shape and runtime traceability
table. No positive test, mutation, benchmark, ASVS level or gate is fabricated.

[blueprint]: https://github.com/KaririCode-PHP/ai-platform/blob/ae4b5145c87cfad0b2d05df6aa5eaf79792faeb0/docs/how-to/conformance-blueprint.md
[registry]: https://github.com/KaririCode-PHP/exception/blob/4af2cad190566ca6bbdbc2de50b678b0df350af8/CODE-BLOCKS.md
[old-registry]: https://github.com/KaririCode-PHP/exception/blob/968966f8e5256bf7da01eb15bcd453126c6d57b2/CODE-BLOCKS.md

[serializer-release]: https://github.com/KaririCode-PHP/serializer/releases/tag/v4.0.0
