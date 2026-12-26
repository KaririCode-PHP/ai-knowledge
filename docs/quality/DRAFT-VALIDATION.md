# Local draft validation

Date: 2026-12-22. Scope: the draft repository files, before the initial pull
request. Not a quality-admission record or runtime release attestation.

- PHP CLI 8.4.28 and official published DevKit 1.11.0 PHAR verified against
  SHA-256 `82047183eab9347d7a4f982b4caa67a4221c275b5a44e360f3b6154638729dcd`.
- `kcode --no-docker docs:lint`: no issues.
- `kcode --no-docker secret:scan`: zero findings (the scanner's scope is
  credential patterns, not full ASVS verification).
- Composer 2.11.4 `validate --strict`: passed; `audit --locked --abandoned=fail`:
  no packages to audit. The lock has no production or dev PHP dependencies.
- 2 schema definitions and synthetic examples, lineage/source digests, negative shapes, strict parser and traceability passed (37 logged checks plus summary); JSON Schema validator 4.26.0.
- Local relative Markdown links, JSON parsing and workflow YAML parsing passed.

The draft verification workflow runs on PHP 8.4 and 8.5; CI results must be
read on the exact pull request revision. No runtime code or release exists.
PHPUnit, PHPStan, Psalm, CS-Fixer, mutation, benchmark, full security scan,
Specification admission, independent ARFA and ASVS evidence remain NOT_RUN.
No levels are declared. See [admission plan](ADMISSION.md).

## Numeric fixture regression (2026-12-25)

The draft oracle must evaluate the actual numeric value, not a rounded binary
floating-point approximation. Under KNOW-NEG-05 (see the negative-case table),
the previous parser accepted values just above the maximum score and fractional
chunk indexes or embedding dimensions rounded to integers. The fixture parser
now preserves exact decimal values, retaining the finite-range guard; exact
integral JSON numbers remain valid under Draft 2020-12.

At the date of this regression, the workflow pinned DevKit 1.12.1 (SHA-256
`e7c564952a0228fef8ac0a44e822c047ee2dce76ae76c5fa28a7df16475c42b2`).
That artifact's bundled specification checker is 4.8.1; the normative design
baseline was 4.9.0. Fixture tests are not an independent admission verdict,
and the production serialization or runtime numeric policy remains NOT_RUN.

## Unicode fixture regression (2026-12-25)

KC-AI-012-R01 requires an independently reproducible provenance digest. The
draft parser accepted isolated UTF-16 surrogate escapes in lineage fields
that passed schema validation but could not be encoded in canonical UTF-8.
The parser now rejects such values in object keys, strings, arrays and scalar
roots before validation, rather than replacing or dropping characters. Valid
supplementary-plane scalars in literal UTF-8 and equivalent escaped pairs are
accepted and produce identical source-reference bytes (KNOW-NEG-11).

This applies the interoperability constraint discussed in
[RFC 8259 §8.2](https://www.rfc-editor.org/rfc/rfc8259.html#section-8.2);
it is not a claim of full I-JSON conformance or runtime admission.

## Engineering toolchain adoption (2026-12-26)

The development workflow pins the published, admitted DevKit 1.13.0
(SHA-256 `5594bcd8dcb01f74155a41282680096c3c578caeeb72477f6441706279d9bbed`).
The embedded rule set is Specification 4.10.0; the current specification
target is aligned with it, while the older 4.9.0 manifest verification
declaration remains unchanged pending full verification. Existing admission
blockers (unreleased Serializer observed-number dependency, Exception registry,
owner G6 policy, undeclared ARFA/ASVS and runtime evidence) remain in force.
The CI pin update does not change the dependency locks or gate thresholds.
