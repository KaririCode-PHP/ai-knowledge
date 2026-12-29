# K1 vector preparation — implementation evidence

Status: internal development increment, not a public retrieval API or admission.
The source implements the numeric preparation portion of
[ADR-003](../adr/ADR-003-k1-storage-and-retrieval-domain.md) and KC-AI-012-R03.
It does not implement tenant authentication, storage, retrieval, citation
verification or embedding-space selection.

## Decision and invariant

Use Serializer 5.0.0's bounded strict observed-number reader. Accept one flat
JSON vector of the configured dimension (1–16,000); require exact source
coordinates within ±2^54 before quantizing the decoded binary64 coordinates
to binary32. Normalize signed zero in the storage representation, not source
text. Emit canonical decimal storage text from quantized values via Serializer.
Retain the original bytes and their SHA-256 separately. The digest is not
lineage evidence or authorization. Return a typed domain rejection for
malformed input, dimension mismatch, exceeded limits or invalid coordinates.
Reader exceptions for malformed input are translated; unexpected failures
are not treated as a valid vector.

## Local verification

Candidate parent: 98a57987d25162b8528db5f660cd114ac38aa988.
Specification target 4.11.0; DevKit 1.15.0, verified PHAR SHA-256
27d68088e0d467b7c1f2a3349dab10608198415d88ef086192c7b56169a1bc9a.
PHP 8.4.29, locked Serializer 5.0.0 and Exception 3.0.1.

| Control | Result |
| --- | --- |
| DevKit PHPUnit | PASS — 23 tests, 70 assertions |
| DevKit Infection | PASS — 58/61 killed, MSI 95.08%, mutation coverage 100% |
| DevKit PHPStan max, source/unit/conformance | PASS (scoped diagnostic) |
| DevKit full configured PHPStan | FAIL — 254 findings in existing cross-package research, missing draft dependency symbols |
| DevKit Psalm, source | PASS — 100% inferred |
| DevKit complexity | PASS — seven methods, no exceptions |
| DevKit perf:audit | PASS — no findings |
| PHP 8.5, full hosted CI, PostgreSQL bit transfer | NOT_RUN for this increment |
| Full lifecycle, independent G2–G6 and admission | NOT_RUN |

Three mutants remain undetected: logical changes to defensive numeric-type,
observation-path and finite-float checks behind the strict reader and bounds.
They are recorded, not excluded. The tests cover source numeric limits before
quantization, binding to numeric paths, signed zero, the rounding midpoint,
maximum dimension and input/work limitations. This is not a proof of every
remaining K1 invariant. The full configured PHPStan finding is retained; no
paths or checks were removed to obtain the scoped result.

## Next increment

Implement compatible embedding-space identity and lineage with canonical
provenance. Review the isolated Database/Authorization/Tenancy consumer
boundary before implementing exact storage and retrieval; test actual database
bits, scope, revocation, tombstones and incomplete outcomes.

## Transfer review — 2026-12-29

On parent `52e1245`, the workflow ran only conformance tests and the transfer
script implemented its own quantizer. A regression in EmbeddingVector could
therefore leave both checks green. The workflow now runs all configured suites.
Each generated token passes through EmbeddingVector, including storageJson().
CI checks the pre-existing [study digest](K1-QUANTIZATION-STUDY.md) before
testing decimal round trips with C. Comparing only the emitted coordinates
and their own text would miss a consistent change to both.

Local PHP 8.4.29 reproduced the prior 2,004 rows byte for byte. PostgreSQL
17.12 with pgvector 1.0.0 in a disposable single-user cluster reported zero
bit mismatches, direct/staged midpoint patterns 3f800001/3f800000 and one
mismatch after changing one expectation. This measures numeric transfer
only. Neither database isolation nor authorization follows from this run.
