# Lineage canonicalization comparison

Date: 2026-12-25. Scope: draft fixtures and shared mechanism compatibility,
not a runtime assessment or admission verdict. Source: signed Knowledge main
`143a5b6f14e1e700724a8c42bff43f5191f047c0`, tree
`c7574d316be930f277fa8ddda9cb78056f2115e3`. No schema or runtime change.

The diagnostic invokes the installed official Serializer v3.3.0
(`0e0b60c4c934fe565af17bbe3b0ccec122b3ac6b`) on the existing fixture's
lineage member set. It independently compares SHA-256 with Node 24.24.0
ECMAScript number serialization and with the existing Python draft
representation. Member names are fixed ASCII and already sorted.
The environment used PHP 8.4.29 and jsonschema 4.26.0.

| Variant | Draft schema | Serializer | Same draft digest |
| --- | --- | --- | --- |
| Original fixture | Accept | Accept | Yes |
| Supplementary Unicode scalar | Accept | Accept | Yes |
| Combining mark | Accept | Accept | Yes |
| Unicode line separators | Accept | Accept | Yes |
| Quote, slash and escaped newline | Accept | Accept | Yes |
| 9007199254740991 | Accept | Accept | Yes |
| 9007199254740994 | Accept | Accept | Yes |
| 9007199254740993 | Accept | Refuse | No |
| 1152921504606847000 | Accept | Accept | Yes |
| 1152921504606846976 | Accept | Refuse | No |
| 10²⁰ | Accept | Accept | Yes |
| 10²¹ | Accept | Accept | No |
| 10³⁰⁹ | Accept | Refuse | No |

All ten Serializer-accepted variants match the independent ECMAScript digest;
the existing draft hash differs for 10²¹ because decimal integer text and JCS
scientific notation are different byte sequences. The other three records
have no accepted Serializer canonical representation. These are synthetic
boundary cases, not realistic chunk sizes. Strict schema validation and
canonicalizability are separate obligations.

The 13 comparisons ran to completion with exit 0; the assertions require the
named controls and actual differences. Existing fixture tests are unchanged.
The [diagnostic](https://github.com/KaririCode-PHP/ai-knowledge/blob/ee757a8f576b1deafc65774a073acead5e685b91/tests/research/compare_lineage_canonicalization.py) and
[PHP driver](https://github.com/KaririCode-PHP/ai-knowledge/blob/ee757a8f576b1deafc65774a073acead5e685b91/tests/research/canonical-serializer.php) remain an optional
research proof, not an independent conformance gate. Run the script with
four positional arguments: the absolute Knowledge checkout, PHP executable,
driver path and Composer autoloader path of a separately verified Serializer
v3.3.0 installation. Node and the existing Python fixture dependencies must
be available. The script never contacts a provider or changes repository data.
No new runtime dependency is introduced.

See [accepted ADR-002](../adr/ADR-002-lineage-canonicalization.md).
Implementation of the canonical lineage format, storage range, source-byte
binding and authorization are NOT_RUN.
