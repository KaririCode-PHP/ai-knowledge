# ADR-004: Ship the PostgreSQL adapter with the library

- Status: Accepted (engineering decision for 0.1.0, under the maintainer's mandate of 2026-12-29)
- Date: 2026-12-29

## Context

[ADR-003](ADR-003-k1-storage-and-retrieval-domain.md) decided how the first retrieval works: exact search on
PostgreSQL with pgvector, inside one tenant, with authorization before the search and again before the text of a source is
handed out. The entry record of that slice left the tables, the roles and the SQL to the first consumer, the laboratory
`examples/labs/knowledge-lineage`.

Most of what ADR-003 asks for is SQL: row-level security, a role without rights of its own, the tenant of one transaction,
the locks that put a revocation before or after a read. An application that copies this from an example copies a security
control, and gets neither its tests nor its corrections. `kariricode/ai-platform` and `kariricode/ai-agent` had the same choice
and ship their SQL and their adapter as an optional integration.

ADR-003 also left open what a reader sees while a document changes, what happens to a document that goes away, and what
an incomplete search returns.

## Decision

1. **The library ships the adapter.** `src/Integration/Database/` holds it, `resources/database/knowledge.sql` holds the tables,
   the policies and the roles. `kariricode/database` is a suggestion, not a requirement. `Core/`, `Contract/`, `Enum/` and
   `ValueObject/` know no SQL, no PDO and no framework. The laboratory of ADR-003 keeps its place: it is the application that
   uses the adapter.
2. **Nobody passes a tenant.** The adapter reads the identity from the context of the request. Its subject is the actor, its
   claim `tenant_id` is the tenant. No method takes either; `CorpusGrants` takes the actor whose right changes. Without both,
   nothing is sent to the database.
3. **Access is a row.** `kc_ai_corpus_grant` says which actor may read or write a corpus of a tenant. The policies of the
   database ask it for every row, and the adapter asks it by name before a search, before a text is handed out and before a
   write. An application keeps its own policy in front of the adapter and turns its result into these rows.
4. **One transaction, one role.** Each call opens its own transaction, takes on a role that owns nothing and does not bypass
   row-level security (`SET LOCAL ROLE`), and sets the tenant and the actor for that transaction only. A call inside an open
   transaction of the application is refused. So is a login that is above the policies or may take on a role that is, and a
   database in which they are switched off.
5. **A corpus revision has one embedding space.** The first document that is stored fixes the model, its revision and the number of
   dimensions. A search or a document in another space is refused before a distance is computed. A document is in one revision
   of a corpus at a time, so a new embedding model is a new corpus beside the old one, never a mixture.
6. **A document has one visible revision.** Storing a revision names the one that it replaces. If another one is there, nothing
   changes and the answer is a conflict, so a slow job cannot bring back an old text. The old chunks go in the same
   transaction in which the new ones come.
7. **A withdrawn document stays withdrawn.** Withdrawing deletes its chunks and leaves a row with its id and the time. A later
   attempt to store it is refused, also when the withdrawal came first.
8. **The order of a revocation and a read is the order of their locks.** Handing out a text locks the grant and the document
   until its transaction ends. A revocation or a withdrawal that committed before that is always seen. One that comes later waits,
   and holds from then on. In front of these row locks stands a queue of advisory locks, one for each grant and each document,
   because PostgreSQL lets new readers share a row while a writer waits for it: a stream of readings could hold a revocation
   back without an end. In the queue, a reading that starts after the revocation waits behind it. Each right of an actor has a
   place of its own, so a job that writes does not hold back the end of the right to read. Nobody waits for a document without
   the right to read it, because the time would tell a stranger that it is there. A revocation waits up to a minute and every
   other call five seconds, so it outlasts the jobs that are at work with the right. The server ends the session of a process
   that stands still for ten seconds in the middle of a call, so a frozen process holds no right alive (maintainer decision,
   2026-12-30).
9. **An incomplete search returns no hits.** It says which limit it met. The rows that a stopped scan happened to see have no
   order that means anything.
10. **What is handed out is checked first.** The text must have the digest that its lineage names, and the lineage must have the
    provenance hash that the hit names. The evidence is marked `untrusted`, and a citation of it is `unverified`: nothing in this
    version can raise either.
11. **A failure of the database says its SQLSTATE and nothing else.** Other libraries of the ecosystem chain the exception of the
    driver. Here its message can quote an id, a vector or the text of a document, and a log would keep it.
12. **The application learns why, the caller does not.** Each class takes an optional function that gets one event after each
    call: the names, how it ended, the reason of a refusal and the time. An answer that told a missing text from a forbidden one
    would tell a stranger what exists. A function that fails changes nothing, because the call has ended already.

## Consequences

- An application installs `kariricode/database`, runs one SQL file and grants two or three roles. It writes no SQL for search, access or
  deletion.
- The row keeps the digest of the vector as the model sent it, not its bytes. The same model revision can produce them
  again, and they need more room than the vector itself.
- Changing the revision of a document deletes the old text. An evidence record that was captured before keeps its digests, and
  the source system keeps the old revision.
- Every search costs a full scan of the corpus revision. ADR-001 says what happens when that is too slow.
- `kc_ai_corpus_grant` is a copy of a decision that the application makes. The application has to delete the row when it takes the
  right away. That deletion is the moment that counts.
- The administrator of the database can read and change everything. The hashes show an accident or a partial change, not an
  administrator who recomputes them.

## Alternatives Considered

- **The laboratory owns the SQL**, as the entry record planned. Rejected for the reason above: each application would keep its own
  copy of the access control.
- **A second package for the adapter.** Rejected: one more release to sign for one class of users, and the types change
  together.
- **The tenant as a parameter, checked against the context.** Rejected: a parameter that must always equal another value can only
  be wrong.
- **Row-level security alone, or the predicates alone.** Rejected by ADR-003; the tests switch each of them off and look at the
  other.
- **Advisory locks instead of row locks.** Rejected: a revocation written by hand would not take them. They stand in front of the
  row locks and replace none.
- **Hits of an incomplete search, marked as such.** Rejected: two identical searches could return different ones.
- **The exception of the driver as the previous one**, as Specification §8.4 describes it for adapters. Rejected: whoever writes a
  chain of exceptions to a log would write texts that only some may read. The SQLSTATE tells the causes apart that an operator
  can act on.
- **Old revisions kept for evidence.** Rejected for now: texts that nobody may read any more would stay in the database, and
  deleting one would mean finding all its revisions.

## References

- [KC-AI-012](../spec/KC-AI-012.md), R01 to R05.
- [ADR-001](ADR-001-exact-search-first.md), [ADR-002](ADR-002-lineage-canonicalization.md),
  [ADR-003](ADR-003-k1-storage-and-retrieval-domain.md).
- PostgreSQL 17: [row security policies](https://www.postgresql.org/docs/17/ddl-rowsecurity.html),
  [explicit locking](https://www.postgresql.org/docs/17/explicit-locking.html),
  [`SET ROLE`](https://www.postgresql.org/docs/17/sql-set-role.html).
- [pgvector 1.0.0](https://github.com/pgvector/pgvector/tree/v1.0.0).
