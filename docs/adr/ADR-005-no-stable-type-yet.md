# ADR-005: Promise no stable type in 0.1

- Status: Proposed
- Date: 2026-12-30

## Context

A version number promises nothing until each type says whether it belongs to the public API (Specification, section 32.3). A
stable type cannot change before the next major version. 0.1.0 is the first release of this library, so no application has
relied on it yet, and [KC-AI-012](../spec/KC-AI-012.md#scope-of-01) names parts that 0.1 leaves out and a later version may
bring.

## Decision

1. **Every type that an application builds, calls, passes, implements, receives or catches is `@experimental`**, and so are
   the tables and the roles of `resources/database/knowledge.sql` and the two schemas in `schemas/`. A minor version may
   change them, and the changelog says how to upgrade.
2. **Everything else is `@internal`** and can change in any version.
3. **No type is `@api` yet.** These questions have to be settled first:

   | What | Why it can still change |
   | --- | --- |
   | `ScopedRetrieval`, `SearchBudget` | One implementation exists. Other metrics, an approximate index and text search (R03) may need another question or another limit |
   | `Citation`, `citation.json` | Every citation is `unverified`. A verifier that supports or contradicts a claim (R05) needs more values |
   | `PgVectorIngestion`, the tables | One call stores one document, and a document is in one revision of a corpus at a time. A job that fills a new corpus beside the old one (R04) may need other methods, or a key that names the revision |

`ApiSurfaceTest` compares the mark of each type with this rule.

## Consequences

- `^0.1` takes no 0.2.0. An application moves to it when somebody has read the changelog.
- The texts of messages and the speed are no part of any promise.
- A type becomes stable in a decision of its own.

## Alternatives Considered

- **Mark the values as stable and the adapter as experimental.** Rejected: an application needs both, and a new metric or a
  verifier changes the values too.
- **Say it in the README alone.** Rejected: static analysis reads the mark at the type, and a reader of the code does too.

## References

- KaririCode Specification 4.12.0, section 32.3.
- [KC-AI-012](../spec/KC-AI-012.md), *Scope of 0.1*: what the first version leaves out.
