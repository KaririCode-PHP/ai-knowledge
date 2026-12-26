# KC-AI-012 — AI Knowledge

Status: proposed normative draft v0.3.0 | Owner: `ai-knowledge` | Priority: P2

## Scope and baseline

Dataflow, Database, NoSQL and Tenancy are candidate integration points. AI Knowledge consumes embedding functionality via AI Platform ports and owns retrieval, provenance and citation contracts; the baseline is structural/documentary evidence, not runtime certification. Model output and retrieved text remain untrusted. Code, documentation and errors must follow the KaririCode Specification and the official KaririCode Contract; the eventual implementation must not invent parallel infrastructure or rely on the DevKit at runtime.

## Normative requirements

- **KC-AI-012-R01** MUST version document, source, corpus, chunk and embedding lineage, preserving a content digest and a reproducible embedding model/revision. Each evidence record MUST be linked to the tenant and invocation; the canonical SHA-256 provenance digest MUST be independently checked against the actual captured artifact and a documented serialization algorithm, not merely accepted because its format is valid. Evidence lacking source revision or provenance MUST NOT be persisted as verified memory.
- **KC-AI-012-R02** MUST enforce tenant ACL before retrieval and reauthorize each source immediately before materialization. Tenant and principal scope come exclusively from authenticated context, not model/tool arguments or document contents. Caches MUST be isolated by tenant, effective authorization scope, corpus identity and revision. Tenant filters MUST hold through indexing, lexical/vector queries, joins and re-ranking. An untrusted identifier MUST NOT be allowed to widen the trusted scope.
- **KC-AI-012-R03** MUST isolate embedding spaces by model, revision and vector dimension; incompatible or unknown spaces MUST be rejected before similarity comparison. Provider scores are not calibrated probabilities or proof of support. Changing model/revision requires a new compatible index or explicit re-embedding; migration MUST NOT mix incompatible spaces.
- **KC-AI-012-R04** MUST support deletion and reindex without allowing stale results to bypass ACLs; a committed tombstone MUST suppress stale index/cache hits before source materialization. Reindexing MUST bind each searchable revision to durable source provenance; failure MUST preserve safe visibility. Concurrent permission revocation and deletion MUST be tested.
- **KC-AI-012-R05** MUST return citations linked to authorized source revisions. Each citation MUST match its evidence record's tenant, source, corpus and chunk/embedding lineage. Structural linkage, source integrity, authorization and semantic support MUST be checked separately. A retrieval score or valid schema MUST NOT imply verified support. Verified support requires independent policy-authorized review evidence; unresolved claims remain `unverified`, and contradictory evidence MUST NOT satisfy completion. Model-assisted verification MUST retain a faithfulness caveat.

## Data and trust boundary

1. The authenticated control plane resolves the tenant, effective scope, deadline and allowed corpus. The model may propose a query but cannot choose the tenant or authority.
2. A retrieval adapter may query lexical/vector indexes only within the authorized tenant and corpus. For PostgreSQL/pgvector, query-level tenant filtering or enforced row-level security is required; database/index configuration is adapter work, not a schema guarantee. Tuning parameters such as `iterative_scan` and `max_scan_tuples` require a measured, version-pinned integration study and are not layer-A contracts.
3. Before source materialization, recheck the effective grant, source revision and tombstones. Create retrieval evidence carrying exact source lineage and digests. Source payload remains `untrusted`, even for an authenticated or successfully hashed source. Integrity is not truth or authorization.
4. Generate citations with a tenant-matched reference to that evidence. Use `unverified` until a verifier independent of the proposing model or tool result and authorized by the policy has assessed support. A verification record identifies the method and links to actual review evidence. Model-assisted verification has limitations and must not be presented as infallible proof.
5. An agent may accept a citation only after policy-required support and authority checks pass. Never substitute citation structure for independent engineering-admission evidence.

Schemas validate shape and limited conditional invariants only. Cross-record consistency, source bytes/digest binding, authorization, tombstone race behavior, verification authority, and retrieval correctness require executable integration evidence. The engineering evidence record (commit, requirement, artifact digest, tool version, scope, verdict, verifier) remains a separate DevKit concern.

## Threat model

Poisoned content, prompt injection, confused deputy, ACL bypass, cross-tenant cache leakage, stale embeddings, deleted/revoked data, incompatible embedding spaces, incorrect lineage and forged verification. Treat retrieval results, annotations, model output and all external data as untrusted. Never expose sensitive source data or credentials in traces by default.

## Verification protocol

| Requirement | Test ID | Acceptance oracle |
| --- | --- | --- |
| KC-AI-012-R01 | KC-AI-012-T01 | Chunk provenance links document revision, corpus revision and embedding model; tampering with bytes or a reference invalidates captured evidence. |
| KC-AI-012-R02 | KC-AI-012-T02 | Cross-tenant retrieval returns zero unauthorized hits; mismatched model tenant arguments cannot reach the database; revocation causes materialization to fail closed. |
| KC-AI-012-R03 | KC-AI-012-T03 | Different dimensions or model revisions are rejected before score computation; reindex cannot silently mix spaces. |
| KC-AI-012-R04 | KC-AI-012-T04 | Deleted document cannot appear after committed tombstone, including stale index/cache and concurrent reindex cases. |
| KC-AI-012-R05 | KC-AI-012-T05 | Citation resolves to an authorized source revision and exact tenant/lineage; unsupported, contradicted or falsely self-verified citations cannot satisfy proof. |

The shape-only checks and separate pending runtime negatives are listed in [negative cases](../../tests/negative-cases.md) and [traceability](../../tests/traceability.csv). The runtime suite must include a synthetic, representative retrieval dataset, authorization enforcement and isolated negative/concurrency controls.

## Admission

Apply the KaririCode Specification 4.10.0 and ARFA 1.3 at the evidenced conformance level; run the official DevKit gates for quality and security, including applicable ASVS controls. Do not weaken or bypass gates. Test on PHP 8.4 and 8.5, including persistent worker context reset where applicable. Record the exact commit, approved verifier, tool versions, test results, limitations and artifact digests. All tests MUST run against a pinned candidate revision. Missing evidence is `NOT_RUN` and blocks release admission for mandatory controls. Test fixtures MUST be synthetic and contain no production secrets.
