# KaririCode AI Knowledge

**Namespace:** `KaririCode\AI\Knowledge`  
**Status:** proposed specification v0.3.0 (not an implementation or released package).

AI Knowledge defines the retrieval, versioned provenance, tenant isolation and citation boundary of the KaririCode AI ecosystem. Retrieved documents and model-generated references are untrusted data; neither can grant authority.

## Specifications and artifacts

- [KC-AI-012 — AI Knowledge](docs/specifications/KC-AI-012.md): normative draft, integration boundary and acceptance oracles.
- [Retrieval evidence schema](schemas/evidence.json): immutable source/chunk/corpus/embedding lineage with a tenant-bound invocation reference and provenance digest.
- [Citation schema](schemas/citation.json): citation-to-evidence mapping and explicit support/verification status.
- [Traceability](tests/traceability.csv): requirement-to-test mapping; runtime and independent acceptance tests are `NOT_RUN`.
- [Negative cases](tests/negative-cases.md): schema and behavioral defenses, including cross-tenant retrieval, stale tombstones and unsupported citations.

The JSON schemas are Draft 2020-12. The v0.3.0 draft retains v0.2.0 document, source revision, chunk, content digest and embedding lineage. Its retrieval evidence is distinct from the DevKit's independent engineering evidence (commit, tool, verifier and artifact digest). The latter is not represented by these schemas. No wire compatibility with earlier proposed schemas is claimed.

## Dependency direction

AI Knowledge may consume embedding ports owned by AI Platform. Dataflow, Database, NoSQL and Tenancy are candidate infrastructure integration points; the core stays independent of storage and transport adapters. Use established `kariricode/contract` interfaces where applicable, notably Context, Security/Identity, Configuration/ConfigProvider and DI/ServiceProvider. Authorization belongs at the trusted control boundary. Do not introduce new shared ports before demonstrated cross-component demand. Neither Framework nor Contract depends on this package. DevKit is development-only.

## Specification checks

Run the schema checks from this directory using Python 3.10+ and `jsonschema` 4.26.0 (test tooling only):

```bash
python3 -m pip install -r tests/requirements.txt
python3 tests/validate_schemas.py
```

This checks schema validity, synthetic fixtures, strict JSON loading and documented negative shapes. The fixture hashes the exact UTF-8 source bytes and an ordered, compact JSON serialization of its lineage envelope. The timestamp check requires a calendar-valid date, explicit offset and representable seconds; invalid dates, missing offsets and leap-second values are rejected. This fixture encoding is not a production interoperability decision. It is not a storage or RAG implementation test, proof of isolation, evidence of truth, or a KaririCode/ARFA/ASVS certification. PHP implementation and normative DevKit quality/security checks remain future admission work; no runtime dependencies, PHP package or release tag are created by this draft.

## Normative baseline

- [KaririCode Specification 4.9.0](https://github.com/KaririCode-PHP/specification/tree/d65c082fabee0f950452ce92a07cff472a04cc9e)
- [KaririCode Contract](https://github.com/KaririCode-PHP/contract/tree/4a3263ef4f2353ec5f5e23020032aa49c144fd51)
- [KaririCode DevKit](https://github.com/KaririCode-PHP/devkit/tree/2b828d31156fefd12c078f61a3f5ed65e0663ec9)

ARFA 1.3 and the Specification govern future PHP implementation and admission. Evidence must bind the evaluated revision and approved verifier; publication of these documents does not assert conformance.

See the [admission plan](docs/quality/ADMISSION.md) and [portfolio index](https://github.com/KaririCode-PHP/ai-platform/blob/main/docs/architecture/PORTFOLIO.md). The Composer manifest identifies a specification project for local tooling only; it does not export a runtime package or namespace.

The [local draft validation](docs/quality/DRAFT-VALIDATION.md) records what was actually checked.
