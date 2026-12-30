# ADR-002: Reuse canonical JSON for retrieval lineage

- Status: Accepted (maintainer approval, 2026-12-25)
- Date: 2026-12-25

## Context

KC-AI-012-R01 requires an independently reproducible SHA-256 provenance digest
using a documented serialization algorithm. The existing synthetic fixture uses
an exact Python JSON representation of twelve lineage fields, not a production
canonicalization decision. Its ordinary positive fixture agrees with the
ecosystem's RFC 8785 implementation, but a schema-valid integer need not have
the same canonical bytes in both implementations.

The [shared mechanism decision][shared] assigns strict JSON and canonical JSON
to Serializer for M1, P1 and A1. K1 also needs these capabilities; it is not named
in that decision. A [reproducible comparison][comparison] demonstrates the
difference before runtime implementation begins.

## Decision

1. Reuse the officially admitted `kariricode/serializer` strict JSON reader and
   RFC 8785 canonicalization for K1. Do not add a second canonicalizer or a
   runtime dependency on DevKit. Pin the compatible release and verify its
   admission and dependency graph at K1 entry.
2. Validate the original numeric values without type coercion before any
   rounding can erase a schema violation. Reject a lineage value that cannot
   be represented faithfully by the selected canonicalizer. Schema validity
   alone does not establish canonicalizability.
3. The SHA-256 provenance input is the RFC 8785 UTF-8 representation of the
   object containing exactly these members, with the original validated values:
   `tenant_id`, `source_ref`, `source_revision`, `corpus_id`,
   `corpus_revision`, `document_id`, `chunk_id`, `chunk_index`,
   `content_digest`, `embedding_model`, `embedding_revision` and
   `embedding_dimensions`. Prefix the lowercase hex digest with `sha256:`.
   Do not normalize Unicode, substitute invalid scalar values, reorder arrays
   or coerce numeric strings.
4. This is the lineage digest, not an invocation identity, authorization
   decision, or proof of source support. Bind the evidence identifier,
   invocation, captured source bytes, acquisition scope and authorization
   separately. A matching lineage digest never satisfies those checks alone.
5. Decide storage-domain ranges for chunk index and embedding dimension before
   runtime admission. This decision does not silently narrow the current JSON
   schemas or assert that all schema integers fit a storage representation.

## Consequences

- The current ordinary fixture digest remains unchanged.
- K1 must include differential controls for numeric precision, Unicode and
  canonical text, as well as tampered lineage and source bytes.
- Strict parsing, schema validation, canonicalization and source/authorization
  checks remain logically separate. No unsupported record becomes verified
  through its digest alone.
- The maintainer approved K1 reuse. Align the shared mechanism ownership
  record before a runtime dependency or production implementation is introduced.

## Alternatives considered

- **Keep the Python fixture encoding as the production algorithm.** Rejected:
  demonstrated incompatible canonical bytes and accepted inexact integers.
- **Implement a new canonicalizer in Knowledge.** Rejected: duplicates the
  mechanism assigned to Serializer, risking cross-component drift.
- **Accept rounded integer values.** Rejected: distinct mathematical values
  could share bytes and a hash; this violates the precision boundary.
- **Make every schema integer invalid above an arbitrary cutoff.** Deferred:
  choose and document any storage limits against the real K1 contracts.

## References

- [KC-AI-012](../spec/KC-AI-012.md), R01, R02 and R05.
- [Canonicalization comparison][comparison].
- [KaririCode AI Platform ADR-002][shared].
- [Serializer ADR-010][serializer].
- [RFC 8785, JSON Canonicalization Scheme](https://www.rfc-editor.org/rfc/rfc8785).
- [KaririCode Specification 4.9.0][spec], §§17, 29 and 32.3; ARFA 1.3.

[comparison]: https://github.com/KaririCode-PHP/ai-knowledge/blob/ee757a8f576b1deafc65774a073acead5e685b91/docs/quality/LINEAGE-CANONICALIZATION-STUDY.md
[shared]: https://github.com/KaririCode-PHP/ai-platform/blob/5b3e8585d92a8694e4b09feb7b47d31553e35f36/docs/adr/ADR-002-shared-mechanism-owners.md
[serializer]: https://github.com/KaririCode-PHP/serializer/blob/0e0b60c4c934fe565af17bbe3b0ccec122b3ac6b/docs/adr/ADR-010-strict-json-and-one-canonical-text.md
[spec]: https://github.com/KaririCode-PHP/specification/tree/d65c082fabee0f950452ce92a07cff472a04cc9e
