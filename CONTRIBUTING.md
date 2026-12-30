# Contributing to kariricode/ai-knowledge

## Setup

```bash
composer install     # the runtime, from composer.lock
kcode init           # the tools pinned in devkit.php, into .kcode/
```

[KaririCode Devkit](https://github.com/KaririCode-PHP/devkit) (`kcode`) installs the tools and runs them with the
configuration of this repository. Install the release that [`.github/workflows/ci.yml`](.github/workflows/ci.yml) pins by
version and SHA-256. Mutation testing needs pcov or Xdebug.

The integration tests need a PostgreSQL server that you can throw away. They create and drop databases there, and they leave
the roles `kc_ai_test_app` and `kc_ai_knowledge_*` behind. Never name a server that anybody else uses.

```bash
docker run --detach --rm --name ai-knowledge-postgres --publish 127.0.0.1:5432:5432 \
    --env POSTGRES_PASSWORD=owner pgvector/pgvector:1.0.0-pg17
export KNOWLEDGE_PG_HOST=127.0.0.1 KNOWLEDGE_PG_PASSWORD=owner
```

Without `KNOWLEDGE_PG_HOST` they are skipped. In CI a skipped test is a failure.

## Gates (KaririCode Specification 4.12.0 §29.1)

| Command | Passes when |
|---|---|
| `composer cs-check` | no file has to be fixed (PER Coding Style, `@PER-CS3x0`) |
| `composer phpstan` | level max on `src` and `tests`, no error, cognitive complexity up to 15 in a method |
| `composer psalm` | level 1, no error |
| `composer complexity` | cyclomatic complexity up to 10, nesting up to 3, parameters up to 4. `tools/complexity-baseline.json` is empty and stays empty |
| `composer perf-audit` | no finding of the KC-PERF rules |
| `composer test` | every suite is green. Risky tests, warnings, notices and deprecations fail |
| `composer mutation` | at least 80% of the mutants are found, of all and of those that are covered |
| `composer docs-check` | the documents pass the linter, their links and their examples work |
| `composer check` | all of the above, in the order of CI |
| `kcode --no-docker spec:check` | the package fits the specification: its manifest, its configuration and its documents |
| `composer security` | valid manifest, no advisory in both locks, no secret in the tree, the refusals are green |

The workflow does not run these. They are run before a release:

| Command | Passes when |
|---|---|
| `kcode test --coverage` | the tests reach at least 90% of the lines of the domain, and at least 80% of all in `src` (§19.5) |
| `composer perf-cachegrind` | reading the vector of a question, and making the evidence and the citation of ten passages with their records, take at most 1% more instructions than `tools/quality/devkit-instructions.json` says (§13.4). Sending the vector to the database and the calls to it are not counted. It needs Valgrind |
| `kcode security:scan` | the other checks of §24.2 have no finding |

The numbers of instructions belong to one build of PHP 8.4.29, the one of the Docker image `php:8.4.29-cli-trixie`, with
Valgrind installed in it. CI installs another build and does not run this check.
With another version the result is "undecided", and another build of the same version needs another number of instructions
for the same work. Take new numbers with that build only.

`python3 tests/validate_schemas.py` checks the schemas and the example records without PHP. It needs the packages of
`tests/requirements.txt`.

## Rules

- Begin with [KC-AI-012](docs/spec/KC-AI-012.md). A change of what the library promises changes the specification, its table
  `tests/traceability.csv` and the tests together. `TraceabilityTest` compares them.
- `src/ValueObject`, `src/Enum`, `src/Core` and `src/Contract` know no SQL, no PDO and no framework. `src/Integration` is the only
  place that uses `kariricode/database`. `StructureTest` checks it.
- No public method takes a tenant or an actor to decide about access. Both come from the context of the request, in every
  call. `ApiSurfaceTest` checks it.
- Every SQL statement is a constant, names the tenant and the corpus, and binds its values. `CodingRulesTest` checks the first
  and the last, `PredicatesTest` the second, with the row policies switched off. `RowSecurityTest` does the opposite.
- What can happen in a correct program is a value: `null` from a factory, or a case of an enum. An exception means that the
  database did not answer or is not set up as it should be.
- An exception has one final class for each failure, fixed sentences in named constructors and typed data. It never carries an
  id, a text, a vector or a message of the driver.
- A value object does not write itself. `Core/EvidenceJson` and `Core/CitationJson` do.
- A correction comes with a test that fails without it. A test of a refusal is in the group `fail-closed`.
- At most four parameters in a method, and names for the arguments from three on. No `*Interface`, `*Manager` or `*Helper`.

## Codes

`kariricode/exception` keeps 5900 to 5999 with the prefix `AIK` for this library.

| Code | Exception | Family |
|---|---|---|
| 5900 | `KnowledgeStorageException` | Runtime |
| 5901 | `CorruptStorageException` | Runtime |
| 5902 | `UnusableConnectionException` | Configuration |

## Decisions

Decisions are in `docs/adr/` (context, decision, consequences, alternatives, references). An accepted record is not edited. A
later one replaces or refines it.
