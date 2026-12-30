# How long an exact search takes

A search compares the question with every chunk of the corpus revision, so its time grows with the corpus. On the computer below,
a corpus of 10,000 chunks took about 60 to 70 milliseconds and one of 100,000 about 0.7 seconds. Reading one text took the same few
milliseconds in every corpus.

Take these numbers as an order of magnitude, and measure on your own server before you choose the limits of `SearchBudget`.

## Results

Milliseconds. The first two numbers are the medians of two runs with 27 calls each. The number in parentheses is the slowest of all
54 calls.

| Chunks | Table | Search, 10 hits | Refused by the limit of chunks | Read one text |
| ---: | ---: | ---: | ---: | ---: |
| 1,000 | 6 MB | 11.8 and 9.7 (26.3) | 7.7 and 5.0 (14.9) | 6.4 and 3.9 (10.0) |
| 10,000 | 62 MB | 70.1 and 57.8 (109.6) | 19.3 and 13.8 (27.8) | 6.6 and 4.3 (13.6) |
| 100,000 | 630 MB | 686.2 and 671.0 (1,138.6) | 73.6 and 63.4 (132.3) | 4.8 and 3.5 (12.9) |

- **A refusal is cheaper than a search, but it is not free.** The database counts chunks up to the limit before it computes any
  distance. In this measurement the limit was half of the corpus.
- **Single searches took up to 2.7 times the median**, and single readings up to 3.7 times. The limit in milliseconds has to leave
  room for that.

## Conditions

- Date: 2026-12-29. PHP 8.4.27, PostgreSQL 17.12 with its default settings, pgvector 1.0.0, image
  `pgvector/pgvector@sha256:5b07d56d9dff59b4dcfa6bb385f1870c9c4a2f30389bab4444e8d361e0739061`.
- An Intel Core i7-13620H laptop with Linux under WSL2, 10 processors and 19 GB of memory. PHP could use two processors, and the
  server ran on the same computer. Other programs were working too: the load average was between 2.6 and 4.5.
- 1,024 dimensions, about 600 bytes of text in a chunk, one caller at a time. The table was in the memory of the computer, but the
  largest one did not fit into the 128 MB of `shared_buffers`.
- Every number contains the whole call: the transaction, the change of role, the row policies, the check of the grant and the
  statements.

## What it does not say

- **How good the hits are.** The vectors are random. An exact search finds the nearest vectors, and whether these answer the
  question depends on the model and on the texts.
- **What happens with many callers at once**, over a network, or when the table has to be read from a disk.
- **When an approximate index is worth it.** [ADR-001](../adr/ADR-001-exact-search-first.md) asks for a target in milliseconds first,
  and no application has given one yet.

## Repeat it

You need a PostgreSQL server that you can throw away, as [CONTRIBUTING.md](../../CONTRIBUTING.md#setup) starts it, and the
repository with its development dependencies. The three corpora take about 700 MB of disk, and the write-ahead log of the server
comes on top.

```bash
KNOWLEDGE_PG_HOST=127.0.0.1 KNOWLEDGE_PG_PASSWORD=owner php benchmarks/exact-search.php 1000 10000 100000
```

[benchmarks/exact-search.php](../../benchmarks/exact-search.php) creates its own database and drops it at the end.
