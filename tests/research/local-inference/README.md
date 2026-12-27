# Local inference and replay experiment

This opt-in development experiment uses synthetic data, a local model and
a disposable database. No network provider, production credentials, real
tools, billable dispatch, or runtime admission are involved.

## Reproduction

Place the four worktrees in sibling directories named ai-knowledge,
ai-platform, ai-agent and mcp. Install locked Composer dependencies including
development dependencies in ai-platform. The experiment loads the existing
Agent SQLite proof fixtures and MCP codec from source. Run on Linux x86-64
with PHP 8.4, PDO SQLite, mbstring, Python 3.10+, GNU timeout and psql 17.
Use the official checksummed DevKit for each repository's separate gates.

Provide a new isolated PostgreSQL 17 cluster on IPv4 loopback. Install
pgvector 1.0.0 and create the vector extension in the disposable postgres
database. Use PGHOST=127.0.0.1, PGPORT and PGUSER with a local setup role
that can create roles and tables. Do not use an existing application cluster.
The transaction creates a non-owner role and forces RLS. The session switches
to that role before every search and rolls back all fixture data.
The single-user backend bypasses isolation and cannot substitute for this run.

Use llama.cpp b6000, the official Ubuntu x64 ZIP with SHA-256
66244356dd242ae3a2510929ec4a840db65a3f9e7ad712918dbf02a266badfa5.
Verify the archive before extracting the executable and accompanying shared
libraries. Use Qwen/Qwen2.5-0.5B-Instruct-GGUF at revision
9217f5db79a29953eb74d5343926648285ec7e67, qwen2.5-0.5b-instruct-q4_k_m.gguf.
The driver checks the CLI and model digests. No model files are distributed.

Run from this directory with the extracted libraries on LD_LIBRARY_PATH.

    python3 -O run.py /absolute/path/llama-cli /absolute/path/model.gguf

## Scope of the evidence

The SQL uses fixed synthetic vectors with a deliberate tie, a nearer foreign
row and an incompatible space. A scan over budget emits no winner. The driver
requires the entire ordered transcript before releasing the known synthetic
sentence. Single-session revocation and tombstone controls do not establish
concurrency safety. This does not produce embeddings or restore domain objects.

The grammar restricts the output to a number field without specifying 42.
The host knows the expected answer and checks it independently. It owns the
tool name and verifies the structured number before creating the MCP request.
The MCP reader and digest are exercised in process. No MCP server is started.
The Agent fixture uses a synthetic clock, identity and local cooperative
counter. A new connection must observe replay and conflicting reuse. One
reservation remains held for unknown cost. This is a successful trace, not
a general exactly-once claim or a transaction spanning the four components.
