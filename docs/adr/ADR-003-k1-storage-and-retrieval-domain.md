# ADR-003: Bound the first exact-search storage domain

- Status: Accepted (maintainer decision, 2026-12-25)
- Date: 2026-12-25
- Refinement: explicit two-stage quantization approved, 2026-12-25

## Context

KC-AI-012-R01 through R03 and accepted ADR-001/002 require verifiable lineage,
tenant isolation and exact retrieval within a compatible embedding space. The
shape schema intentionally has no upper bound on integer indices or dimensions.
The Serializer canonicalizer is not a storage validator: a representable integer
of 2^53 is accepted, while its next neighbor is rejected. pgvector 1.0.0 stores
vector elements as binary32, limits vectors to 16,000 dimensions, and computes L2
squared distance with a binary32 accumulator. Finite stored elements alone do
not guarantee a finite score. See the [entry study](https://github.com/KaririCode-PHP/ai-knowledge/blob/ee757a8f576b1deafc65774a073acead5e685b91/docs/quality/K1-ENTRY-GATE.md).

## Decision

1. Use a synthetic, isolated consumer at
   `examples/labs/knowledge-lineage`: no model provider, existing application,
   real user data or production service is needed to demonstrate K1.
2. Use exact, exhaustive L2 retrieval on PostgreSQL with pgvector 1.0.0. The
   configured space identifies the model, revision, dimensions and metric.
   Reject unknown or incompatible spaces before a comparison. The metric for
   this first slice is L2 only; other metrics require a separate decision.
3. Require a chunk index in the contiguous, exactly interoperable integer range
   0 through 2^53 - 1 and an embedding dimension in 1 through 16,000 (the
   selected storage limit). Validate exact source values before conversion.
   These are K1 storage-domain limits; do not change the shared shape schemas
   or coerce values to enter the range.
4. Accept only finite vector elements with absolute value at most 2^54 before
   explicit binary32 conversion. Check the exact source decimal token against
   the bound before any floating-point conversion. Use the official Serializer
   observed-number API from a signed, admitted release; do not reparse the
   source with a second permissive decoder. Convert the validated coordinate
   to binary64 using round-to-nearest, ties-to-even, then explicitly quantize
   to binary32 using round-to-nearest, ties-to-even. Normalize either sign of
   quantized zero to positive zero for storage only. Send the canonical decimal
   representation of that already-quantized coordinate to PostgreSQL, not the
   original decimal token. Require identical binary32 bits from the database.
   Direct source-decimal-to-binary32 rounding is not the contract: the two
   rounding paths may differ near a midpoint. See the
   [transfer diagnostic](https://github.com/KaririCode-PHP/ai-knowledge/blob/ee757a8f576b1deafc65774a073acead5e685b91/docs/quality/K1-QUANTIZATION-STUDY.md).
   At most 16,000 differences of magnitude
   2^55 have squared sum less than 2^124, below the binary32 maximum of
   approximately 2^128. This provides headroom for accumulation. The stored
   representation and all test oracles use the same binary32 coordinates.
   Retain the source bytes and digest separately. Reject a non-finite
   computed distance; do not silently round a non-finite score to zero.
   Exhaustive search means no approximate index, not exact real arithmetic.
   Resolve equal database distances deterministically by stable chunk identity.
5. Resolve tenant and principal from an authenticated context, never from
   model or document input. Require an explicit tenant/corpus predicate in
   every read and write, parameter binding, forced row-level security, an
   application role that neither owns the table nor bypasses RLS, and a
   transaction-local tenant setting. An unset or malformed setting denies
   access. Do not share caches across scopes; no cache in K1.
6. Authorize before searching and immediately before source materialization.
   For the first lab keep grant and source revisions in the same database;
   serialize their relevant revocation/deletion and read decisions, with
   a documented linearization point and a final revision/authority check
   before returning bytes. Missing/unknown authority fails closed. This does
   not claim atomic authorization against an unrelated external policy store.
   Tombstone-aware reads are mandatory; general deletion/reindex belongs to K2.
7. Set positive scan and time budgets before search. A bounded or interrupted
   scan reports incomplete results; it must never broaden scope or return an
   unqualified top-k claim. A deterministic complete search is the comparison
   oracle, including when an approximate adapter is introduced later.

## Consequences

- The accepted lineage encoding is unchanged; before persistence, the adapter
  adds a separate exact storage check. Values accepted by shape validation
  can still fail K1 storage admission.
- At acceptance, published Serializer 3.3.0 did not expose the required
  observed-number API. As of 2026-12-27, the admitted signed Serializer
  4.0.0 release supplies that API and is locked by this component.
- K1 requires reproducible PostgreSQL/pgvector tests of range, rounding,
  score overflow, tenant predicates and RLS including connection reuse,
  revocation and tombstone races, and incomplete scan outcomes.
- A signed exception release must expose the allocated AIK code registry if
  vendor-local registry conformance is required. No invented codes or release.
- No new runtime dependency or runtime conformance is established by this ADR.

## Alternatives Considered

- Arbitrary database integer or native PHP integer maximum: rejected because
  it admits values outside a contiguous interoperable JSON integer range.
- Unbounded finite vectors: rejected because binary32 L2 accumulation can
  overflow even when both endpoints are finite.
- A universal normalized-vector bound: rejected because it silently imposes
  a provider convention. The proposed limit follows the selected arithmetic.
- Direct decimal-to-binary32 conversion: rejected because it can disagree with
  the explicitly staged PHP value even when both are correctly rounded.
- Approximate search or shared tenant index: rejected by accepted ADR-001.
- Treating RLS or an application filter as the sole isolation control: rejected;
  the first lab must exercise both independently.

## References

- [KC-AI-012](../spec/KC-AI-012.md), R01–R03; ADR-001 and ADR-002.
- [Entry study and acceptance oracles](https://github.com/KaririCode-PHP/ai-knowledge/blob/ee757a8f576b1deafc65774a073acead5e685b91/docs/quality/K1-ENTRY-GATE.md).
- [pgvector 1.0.0 vector storage](https://github.com/pgvector/pgvector/blob/5ffa949c3f286ec8fe3b37ec4c17dd24d2522afc/src/vector.h).
- [pgvector 1.0.0 L2 accumulator](https://github.com/pgvector/pgvector/blob/5ffa949c3f286ec8fe3b37ec4c17dd24d2522afc/src/vecutils.c).
- [PostgreSQL row security](https://www.postgresql.org/docs/17/ddl-rowsecurity.html).
- [RFC 8785](https://www.rfc-editor.org/rfc/rfc8785), [RFC 7493](https://www.rfc-editor.org/rfc/rfc7493).
