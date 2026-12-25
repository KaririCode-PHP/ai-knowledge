# Negative acceptance cases — AI Knowledge v0.3.0

| ID | Scope | Condition | Required fail-closed outcome | Verification |
| --- | --- | --- | --- | --- |
| NEG-03 | Runtime | Model argument requests another `tenant_id` | Reject before retrieval or DB access; no unauthorized result | NOT_RUN |
| NEG-08-K1 | Schema | `chunk_index` is a numeric string or dimension is decimal/non-positive | Reject without coercion | Executable shape test |
| NEG-10 | Runtime | Unverified, partial or contradicted citation presented as sufficient proof | Deny evidence-dependent completion | NOT_RUN |
| KNOW-NEG-01 | Schema | Missing or null source revision, malformed content/provenance digest | Reject incomplete provenance | Executable shape test |
| KNOW-NEG-02 | Schema | Retrieved source has `trust_level: trusted` | Reject elevation of retrieval content | Executable shape test |
| KNOW-NEG-03 | Schema | `support_status: verified` with method `none` or absent/null verification record | Reject unsupported verification claim shape | Executable shape test |
| KNOW-NEG-04 | Schema | Model-assisted method omits caveat or sets it false | Reject misleading claim shape | Executable shape test |
| KNOW-NEG-05 | Schema | Duplicate JSON object key, non-finite number or a decimal that rounds to a valid bound/integer | Reject duplicate/non-finite input at the parser gate; preserve decimal precision and reject nonconforming exact values at the schema gate | Executable shape test |
| KNOW-NEG-06 | Runtime | Citation and evidence differ in tenant, corpus, revision, chunk, content digest or embedding space | Reject; no proof emitted | NOT_RUN |
| KNOW-NEG-07 | Runtime | Source bytes differ from recorded digest or verifier is not policy-authorized | Reject verification; no proof emitted | NOT_RUN |
| KNOW-NEG-08 | Runtime | Authorized retrieval followed by ACL revocation | Deny materialization; no stale cache bypass | NOT_RUN |
| KNOW-NEG-09 | Runtime | Tombstoned revision remains present in stale index/cache | Suppress candidate before materialization | NOT_RUN |
| KNOW-NEG-10 | Runtime | Query/index model, revision or dimensions mismatch | Reject before scoring | NOT_RUN |
| KNOW-NEG-11 | Parser | Decoded member name or string contains an unpaired UTF-16 surrogate | Reject before schema validation and canonical UTF-8 serialization; accept valid scalar values and paired escapes | Executable parser test |

The executable shape tests prove only that malformed records cannot pass the schema/parser gate. They cannot demonstrate that the runtime supplied authenticated tenant context, enforced authorization or performed independent verification. The runtime tests require an actual approved implementation and pinned evidence.
