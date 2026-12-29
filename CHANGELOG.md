# Changelog

Notable changes of the library, for the people who use it. Versions follow [Semantic Versioning](https://semver.org/). Before
1.0 a minor release may change the API.

## [Unreleased]

This will be 0.1.0, the first release.

### Added

- Exact search on PostgreSQL with pgvector, inside one tenant and one corpus, with a limit of chunks and of time
  (`PgVectorRetrieval`, `ScopedRetrieval`, `SearchBudget`).
- Reading the text behind a hit, with a second check of the right, the revision and the text itself
  (`PgVectorRetrieval::materialize()`, `Evidence`).
- Storing, replacing and withdrawing documents, each in one step (`PgVectorIngestion`).
- Rights to read or write a corpus, for one actor (`CorpusGrants`), and the tables, row policies and roles that enforce them
  (`resources/database/knowledge.sql`).
- One event after each call for your own log: who asked, for what, and why it was refused (`KnowledgeCallFinished`, the argument
  `listener` of the three classes above).
- Embedding spaces, and vectors read from the JSON of a model server with bounds and a defined rounding (`EmbeddingSpace`,
  `EmbeddingVector`).
- The origin of a chunk in twelve fields with one hash, and records of evidence and citations as canonical JSON with a schema
  (`ChunkLineage`, `EvidenceJson`, `CitationJson`, `schemas/`).
