# KC-AI-012: AI Knowledge

Version 0.4.0, for the release 0.1.0 of `kariricode/ai-knowledge`.

The words MUST and MUST NOT are used as in RFC 2119. The requirements hold for every version of the library. The table in
*Scope of 0.1* says which part of each one 0.1 implements.

## Purpose

A language model answers better when the application gives it the right passages of its own documents. The passages have to be
ones that this person may read, from a revision that is still valid, and the answer has to say where they come from. This
library finds such passages, hands them out with a record of their origin, and links an answer to that record.

It does not decide what is true, it does not call a model, and it does not split documents into chunks.

## Terms

| Term | Meaning |
| --- | --- |
| Tenant, actor | The claim `tenant_id` and the subject of the authenticated identity |
| Corpus | A named collection of one tenant, with a revision and one embedding space |
| Embedding space | Model, model revision, number of dimensions and the metric L2. Vectors of two spaces cannot be compared |
| Document | A source of the corpus, with a stable id, a reference to the original and a revision |
| Chunk | A piece of the text of one document revision, with its vector |
| Lineage | The twelve fields that say where a chunk comes from ([ADR-002](../adr/ADR-002-lineage-canonicalization.md)) |
| Provenance hash | SHA-256 over the canonical JSON of the lineage |
| Evidence | The text of a chunk as it was handed out, with its lineage, the invocation and the time |
| Citation | The link from an answer to one evidence record |

## Requirements

- **KC-AI-012-R01, provenance.** Every chunk MUST carry its lineage: tenant, source reference and revision, corpus and revision,
  document, chunk id and index, digest of the text, embedding model, model revision and dimensions. The provenance hash MUST be
  computed from the values themselves, over a documented serialization, and compared with the text that is handed out; a
  well-formed hash proves nothing. Evidence MUST name the tenant and the invocation. A chunk without a source revision MUST NOT
  be stored.
- **KC-AI-012-R02, access.** Tenant and actor MUST come from the authenticated context, never from an argument, a model or a
  document. Access MUST be checked before the search, and again immediately before a text is handed out. The tenant and the
  corpus MUST limit every statement that reads or writes. The database MUST enforce the same limits on its own. A revocation MUST
  come to its end: readings that start after it MUST NOT hold it back. The application MUST be able to record each refusal with
  its reason, while the caller learns no more than that it was refused, neither from the answer nor from its time. A cache, where
  there is one, MUST be separate for each tenant, access scope, corpus and revision.
- **KC-AI-012-R03, embedding spaces.** Vectors of different spaces MUST NOT be compared or stored in one corpus revision. An
  unknown space MUST be refused before a distance is computed. The limits and the rounding of
  [ADR-003](../adr/ADR-003-k1-storage-and-retrieval-domain.md) apply. A distance is not a probability and does not show that a
  text supports a claim.
- **KC-AI-012-R04, change and deletion.** After a document was withdrawn, its text MUST NOT be handed out and it MUST NOT appear in a
  search, whatever a client, a cache or an index still holds. A new revision MUST replace the old one at once and completely,
  or not at all. A late write of an older revision MUST NOT win. A revocation and a withdrawal that run at the same time as
  a read MUST have one defined order.
- **KC-AI-012-R05, citations.** A citation MUST name the evidence, the tenant, the source revision and the chunk that it stands for. Whether
  it is linked, whether the text is intact, whether the reader may see it and whether it supports the claim are four separate
  answers. A distance, a schema or a digest MUST NOT raise the support of a citation. It is `unverified` until somebody who
  is independent of the model and allowed to decide it has looked at it.

## Scope of 0.1

| Requirement | In 0.1 | Not in 0.1 |
| --- | --- | --- |
| R01 | Everything | |
| R02 | Everything; there is no cache | |
| R03 | L2 distance, exact search, PostgreSQL with pgvector | Other metrics, approximate indexes, text search |
| R04 | Everything for one document at a time | A job that fills a new corpus beside the old one |
| R05 | Linkage, integrity and access; every citation is `unverified` | A verifier that supports or contradicts a claim |

## Trust

1. The application authenticates the caller. The model may write a question. It cannot choose the tenant, the actor or the corpus.
2. A text from a corpus is data. It may be wrong, and it may contain instructions meant for the model. It never grants a right, and
   evidence is always marked `untrusted`.
3. Integrity is not truth. A hash that matches says that the text is the one that was stored.
4. An answer is checked by the application before it is used, by structure and by meaning. A citation helps a person to do that and
   does not replace it.

## Threats

| Threat | Control | Requirement |
| --- | --- | --- |
| A person reads another tenant's documents | Tenant from the identity, predicate in every statement, row-level security | R02 |
| A person of the same tenant reads a corpus without the right | A grant per actor and corpus, asked by the policies and by the adapter | R02 |
| A right is taken away while an answer is prepared | A second check under a lock before the text is handed out | R02, R04 |
| A pooled connection keeps the tenant of the last request | Tenant, actor and role last for one transaction | R02 |
| A role bypasses the policies | The adapter asks the database first and refuses | R02 |
| A withdrawn or replaced text comes back | A withdrawal stays; a revision names the one that it replaces | R04 |
| A text was changed in the database | Digest and provenance hash are computed again | R01 |
| Vectors of two models are mixed | One space for each corpus revision | R03 |
| A search costs too much | Limits on rows and time; an incomplete search returns no hits | R03 |
| A text gives orders to the model | Not prevented here. The application gives no right to a text or to a model | R05 |
| An answer claims support that nobody checked | Citations are `unverified` | R05 |

## Acceptance

The full list, with the tests that decide each line, is [traceability.csv](../../tests/traceability.csv). A conformance test checks that
every test named there exists.

| Test | Accepted when |
| --- | --- |
| KC-AI-012-T01 | The hash of a stored chunk can be computed again from its fields; a changed text, reference or revision is refused; evidence names tenant and invocation |
| KC-AI-012-T02 | Another tenant, another actor, no identity and a revoked right get nothing; each of the two barriers in the database holds alone; a reused connection starts without a tenant |
| KC-AI-012-T03 | Another model, revision or dimension is refused before a distance is computed; the stored bits are the ones that were computed; the ranking equals an independent computation; equal distances have one order |
| KC-AI-012-T04 | A withdrawn or replaced text is neither found nor handed out, in both orders of two sessions; a late write is refused; a stopped or limited search says so and returns no hits |
| KC-AI-012-T05 | A citation resolves to the evidence it names; a changed field, a claimed verification and a citation of other evidence are refused |

## ARFA 1.3

This is what the library does for each principle at level 1. The level itself is declared in `composer.json`, when the maintainer decides it.

| Principle | Where it is |
| --- | --- |
| P1, immutable state | Every value, answer and event is `final readonly`. A change of a corpus is one transaction in the database |
| P2, a pipeline that runs in one request | A search passes the grant, the row policies and the scan within its budget, in this order. A text passes the grant, the locks and the digests again before it is handed out |
| P3, rules that follow the numbers | Not here; level 1 only recommends it. The application sets the budget of each search, and the event of a call tells it how long the search took |
| P4, independence of protocols | `ScopedRetrieval` is an interface, and the values know no database. SQL is only in `src/Integration` |
| P5, observability of each request | `KnowledgeCallFinished` after each call: who asked, how it ended and how long it took. The listener runs inside the request, so it can add the time and the trace of the application. Each failure has a code |
