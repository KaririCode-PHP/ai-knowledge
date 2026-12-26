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
needed to prepare the package. Exception 2.2.2 still lacks the AIK registry;
its admission remains BLOCKED until the registry is published or an approved
registry mechanism is adopted. Do not instantiate new AIK exceptions yet.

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
80/80, and an empty complexity baseline (no exemptions). The current admitted DevKit 1.13.0 is
pinned by verified release provenance and digest; root policy and locks remain
unchanged. The Composer `security:preflight` script
runs dependency and secret checks; it is not G6. `composer security` invokes
`kcode security:scan` and needs the independently approved owner policy and
provider configurations, their separate digests, the exact candidate revision
and source digest; its unsupported or missing input is not PASS.

The root configurations can be exercised with a disposable diagnostic fixture,
which proves configuration wiring only. The absence of runtime types means
coverage, mutation, conformance, architecture, performance and runtime security
cannot be declared passed. Preserve all thresholds when real runtime code arrives.

## Entry status

- Scope and ADR-003: ACCEPTED.
- Exact published lock and root tool configuration: local preparation checked; runtime admission remains NOT_RUN.
- AIK registry and owner security policy: BLOCKED.
- Actual PostgreSQL 17 / pgvector 1.0.0, two independent tenant barriers,
  revocation/tombstone races, exact ranking and resource bounds: NOT_RUN.
- Runtime classes, ARFA/ASVS declarations, and G1–G6 admission: NOT_RUN.
