# ADR-001: Search exactly first, and partition by tenant before approximating

- Status: Accepted
- Date: 2026-12-22

## Context

Every retrieval stays inside the tenant of the authenticated context
(KC-AI-012-R02). An exact search compares the query with every authorized chunk: it
finds the true nearest ones, and its cost grows with the size of the tenant. An
approximate index is faster on large sets and can miss some of them.

One approximate index shared by all tenants adds a problem. According to the pgvector
1.0.0 documentation, the data of one tenant then changes what the others find and how
fast, and the way to isolate them is a list partition or a separate table per tenant.

The [research decisions](https://github.com/KaririCode-PHP/ai-knowledge/blob/ee757a8f576b1deafc65774a073acead5e685b91/docs/architecture/RESEARCH-DECISIONS.md) already take the exact
authorized search as the reference, and forbid relaxing an access rule to fill a
result.

## Decision

1. The first delivery searches exactly. It filters by tenant, corpus and embedding
   space, then orders by distance, with no approximate index.
2. A tenant leaves exact search only when it misses a latency target on
   representative data. The target is written before the measurement.
3. That tenant gets a partition of its own, with its own approximate index. The others
   stay on exact search, and no approximate index covers two tenants.
4. Every statement keeps the tenant predicate, with or without partitions.

## Consequences

- Exact search stays in the code after a tenant moves: it measures the recall of the
  approximate index.
- How large a tenant can grow on exact search is not known yet. Slice K1 brings the first
  measurement.
- The unique key of a chunk includes the tenant, as PostgreSQL requires of a table
  partitioned by it.
- Partitions exist only for the tenants that need one. PostgreSQL warns that too many
  of them make planning slower and use more memory.
- A move keeps tombstones and revisions in force while it runs (KC-AI-012-R04).

## Alternatives Considered

- **One approximate index for all tenants, with a filter.** Rejected: the results and the
  speed of one tenant would depend on the data of the others.
- **A partition per tenant from the start.** Rejected: small tenants do not need it, and
  each partition has a cost in planning and in operation.
- **A partial index per tenant.** pgvector suggests it when a filter has few distinct
  values, and partitions when it has many. Rejected as a rule: the number of tenants has
  no limit.
- **A dedicated vector database.** Rejected for now: no measurement asks for it, and no
  KaririCode component has an adapter for one.

## References

- [KC-AI-012](../spec/KC-AI-012.md), requirements R02, R03 and R04.
- [pgvector 1.0.0](https://github.com/pgvector/pgvector/blob/v1.0.0/README.md#multitenancy):
  filtering and multitenancy.
- [PostgreSQL 19, table partitioning](https://www.postgresql.org/docs/19/ddl-partitioning.html).
- [Conformance blueprint](https://github.com/KaririCode-PHP/ai-platform/blob/5703b1782d12db830e6006c244a1b0e44474029f/docs/how-to/conformance-blueprint.md),
  decision D-09, slices K1 and K4.
