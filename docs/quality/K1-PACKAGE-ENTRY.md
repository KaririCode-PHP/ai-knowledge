# K1 package-entry preparation

Status: local candidate, not a runtime admission. Accepted scope is ADR-001,
ADR-002 and [ADR-003](../adr/ADR-003-k1-storage-and-retrieval-domain.md),
KC-AI-012-R01–R03, with tombstone-aware reads. This record supplements the
[entry gate](K1-ENTRY-GATE.md). No source implementation or published API is
introduced here.

## Package boundary

The library owns retrieval domain representations and decisions specific to
Knowledge. It reuses the official Contract and Exception, and uses the official
Serializer `StrictJsonReader` and `CanonicalJson` for lineage. Composer's
compatible constraints and the checked-in lock serve distinct purposes: the
former declares compatibility, the latter identifies the three actually
reviewed versions from the entry gate. No unreleased branch dependency is
needed to prepare the package. The current lock selects the published
Exception 3.0.1 registry with AIK 5900–5999 and Serializer 5.0.0.
This satisfies the registry dependency, not runtime admission.

Database, Tenancy and Authorization are integration dependencies of the first
consumer's PostgreSQL adapter. The isolated `examples/labs/knowledge-lineage`
will own composition, migrations, role provisioning, scoped SQL, transaction
management and the policy adapter. No PDO/SQL, tenant selection, provider
transport, CLI, framework, application secrets, or external policy store in
Knowledge's domain. No publication or DB access is required for this scaffold.

## Proposed types (review before code)

| Responsibility | Proposed semantic location | Reason and source |
| --- | --- | --- |
| Chunk lineage | `ValueObject/ChunkLineage` | Immutable lineage identity and exact index; R01, ADR-002/003 |
| Embedding space | `ValueObject/EmbeddingSpace` | Model/revision/dimension identity; R03, L2-only decision |
| Embedding coordinates | `ValueObject/EmbeddingVector` | Finite bounded coordinates and space compatibility; R03, ADR-003 |
| Provenance | `Core/LineageDigest` | Canonical digest from actual lineage via Serializer; R01 |
| Retrieval bounds | `ValueObject/SearchBudget` | Positive scan/time limits; ADR-003; reuse Contract Clock where applicable |
| Search result | `ValueObject/RetrievalResult` | Typed completeness and ordered hits; no authority or semantic verification claim |
| Scoped retrieval boundary | `Contract/ScopedRetrieval` | K1-specific adapter capability; not a replacement for Contract Identity, Authorization, TenantContext or Database connection |

The names are candidates, not stable public API. Review signatures and official
contracts before establishing any tier. In particular, an authenticated tenant
and principal must originate in the consumer, not a new Knowledge identity
engine. Domain validation/access refusal is an expected domain result, not a
client exception. Exceptions, if justified, must use official families and
allocated codes. No ConfigProvider is planned for constructor-supplied typed
settings (§31.1); inspect the actual implementation before claiming N/A.

## Governed configuration

Root tool configurations mirror the reviewed PHP package pattern: PHPStan max
and strict rules, Psalm 1, PER-CS3x0, PHPUnit strict failures, mutation floors
80/80, and an empty complexity baseline (no exemptions). The development workflow pins DevKit 1.15.0
and verifies release provenance and the artifact digest. The Composer `security:preflight` script
runs dependency and secret checks; it is not G6. `composer security` invokes
`kcode security:scan` and needs the independently approved owner policy and
provider configurations, their separate digests, the exact candidate revision
and source digest; its unsupported or missing input is not PASS.

The root configurations can be exercised with a disposable diagnostic fixture,
which proves configuration wiring only. The absence of runtime types means
coverage, mutation, conformance, architecture, performance and runtime security
cannot be declared passed. Preserve all thresholds when real runtime code arrives.

## Exception 3 compatibility experiment (2026-12-28)

The locked Exception 2.2.2 lacks AIK. The published Exception 3.0.1
distribution includes AIK 5900–5999, but both this manifest and Serializer
4.0.1 required Exception 2.x at the time of this experiment. The
experimental lock was retained until the compatible Serializer release. The Exception 2.x
registry backport is discontinued by the maintainer; the intended dependency
transition is to the signed Exception 3.0.1 or a subsequently admitted 3.x
release, not a new 2.x release.

In a disposable copy of Knowledge `ee395f8`, hold Contract at 2.17.2.
Select Exception 3.0.1 from Packagist and mirror the checkout of
[Serializer PR 25](https://github.com/KaririCode-PHP/serializer/pull/25)
at `daad84dacee945cb16f69f33cb8906974b7b30cb` through a temporary Composer
path repository. Only those two dependencies changed. Do not commit the
experimental manifest or lock.

PHP 8.4.29 and PHPUnit 11.5.56 ran the conformance suite (3 tests,
32 assertions). The seven shape and storage cases in
`tests/research/check_k1_bounds.py` passed. Run `generate-k1-transfer.py`
once with a destination path. Feed those tokens to `k1-quantization.php`
with each installation's autoloader. Both produced identical 2,004-row TSV
files (SHA-256 `8aee5895e1241fdfa763a3b5552307eb280b2f606e23b97909d9b8b272cb1d49`).
The C transfer oracle agreed on all rows. This checks decimal round trips
on this host, not PostgreSQL storage, release provenance or runtime admission.

## Numeric dependency verification (2026-12-28)

The development baseline used signed Specification 4.11.0 and DevKit
1.15.0, with the PHAR SHA-256
`27d68088e0d467b7c1f2a3349dab10608198415d88ef086192c7b56169a1bc9a`.
The artifact attestation was verified against the signed source commit and
the official GitHub-hosted DevKit workflow. The declaration of runtime
conformance is unchanged.

On PHP 8.4.29 with the committed Composer lock, the conformance suite
passed six tests and 46 assertions, adding exact lineage and vector numeric
paths, binary32 admission-boundary observations, and fail-closed observation
work limits. Full PHPStan analysis also passed with the separately installed
development checkouts loaded by the existing local-inference research
autoload mechanism. The research scripts remain outside the production API;
this is not a PostgreSQL or runtime admission result.

## Published dependency transition (2026-12-28)

The committed lock now selects Exception 3.0.1 at
`7e1b4b34a13339b3817df732533aea4f04de0b97` and Serializer 5.0.0 at
`9232eaf25c762aab33c3e69607dcf2c0105cb01f` from their published distributions.
Contract remains 2.17.2. The installed Exception CODE-BLOCKS.md declares
AIK 5900–5999; DevKit 1.15.0 on PHP 8.4.29 passes six conformance tests
(46 assertions). No production runtime or security admission is implied.

## Entry status

- Scope and ADR-003: ACCEPTED.
- Exact published lock and root tool configuration: local preparation checked; runtime admission remains NOT_RUN.
- AIK published registry dependency: PASS; owner security policy: BLOCKED.
- Actual PostgreSQL 17 / pgvector 1.0.0, two independent tenant barriers,
  revocation/tombstone races, exact ranking and resource bounds: NOT_RUN.
- Runtime classes, ARFA/ASVS declarations, and G1–G6 admission: NOT_RUN.
