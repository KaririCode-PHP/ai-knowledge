# KaririCode AI Knowledge

[![CI](https://github.com/KaririCode-PHP/ai-knowledge/actions/workflows/ci.yml/badge.svg)](https://github.com/KaririCode-PHP/ai-knowledge/actions/workflows/ci.yml)
[![PHP](https://img.shields.io/badge/PHP-%5E8.4-777BB4)](composer.json)
[![License](https://img.shields.io/badge/license-MIT-green)](LICENSE)
[![Spec](https://img.shields.io/badge/Spec-4.12.0-blue)](https://github.com/KaririCode-PHP/specification/releases/tag/v4.12.0)

Finds passages of your own documents that this person may read, and says where each one comes from.

A language model knows nothing about your invoices, contracts and manuals. It can answer questions about them when your
application gives it the right passages, and that is where the work is: this person has to be allowed to read the passage, a
contract that was replaced yesterday must not come back, and whoever reads the answer wants to see its source. This library
keeps the passages and their vectors in PostgreSQL, finds the ones nearest to a question, and checks the right again at the
moment it hands out a text. Every text comes with a record of its origin that an answer can cite.

With it you build an assistant that answers from your own manuals, a search over contracts in which each customer finds only
their own, or an agent that looks up an invoice before it proposes a payment. It works in any PHP application that has
PostgreSQL with pgvector. It needs no framework, and it calls no model: you give it the vectors. The library is experimental
until 1.0, so a minor release may change its API.

## Contents

- [Overview](#overview)
- [Features](#features)
- [Requirements](#requirements)
- [Installation](#installation)
- [Usage](#usage)
- [Filling a corpus](#filling-a-corpus)
- [Who may read what](#who-may-read-what)
- [What a citation says](#what-a-citation-says)
- [Limits](#limits)
- [Architecture](#architecture)
- [Ecosystem](#ecosystem)
- [Errors](#errors)
- [Conformance](#conformance)
- [Compatibility](#compatibility)
- [Development](#development)
- [Documentation](#documentation)
- [Security](#security)
- [Contributing](#contributing)
- [Changelog](#changelog)
- [License](#license)

## Overview

Your application cuts a document into chunks and asks an embedding model for the vector of each one. The library stores
both, with the origin of the text. A question becomes a vector too, and the search compares it with every chunk of one
corpus. The result is a list of references with a distance, and no text. A second call hands out the text behind one of
them. It checks again that the person still has the right, that the document is still there in the same revision, and that
the text is the one that was found.

| You want to … | Use | See |
| --- | --- | --- |
| answer a question from your documents | a search, then the text of the nearest hits, given to your model as data | [Usage](#usage) |
| keep the documents of each customer apart | the tenant of the signed-in person, which no search and no reading takes as an argument | [Who may read what](#who-may-read-what) |
| open a corpus to some people only | a grant for one person and one corpus | [Who may read what](#who-may-read-what) |
| keep a corpus up to date from a job | revisions that name the one they replace | [Filling a corpus](#filling-a-corpus) |
| take a document out for good | a withdrawal: it deletes the text, and the id stays closed | [Filling a corpus](#filling-a-corpus) |
| change the embedding model | a new corpus beside the old one | [Filling a corpus](#filling-a-corpus) |
| show the source under an answer | a citation, and the reference to the original document | [What a citation says](#what-a-citation-says) |
| find out later which text the model was given | the evidence record | [Usage](#usage) |

What stays in your application: signing people in, deciding who gets a right, cutting the text, the two models, and checking
the answer before anybody relies on it. [kariricode/authenticator](https://github.com/KaririCode-PHP/authenticator) and
[kariricode/authorization](https://github.com/KaririCode-PHP/authorization) cover the first two.

## Features

- **Embedding spaces and vectors.** A space is a model, its revision and 1 to 16,000 dimensions. Vectors of two spaces are
  never compared. A vector is read from the JSON of the model server and refused when a number is missing or out of range,
  and the bits that are compared are the bits that the database holds (`EmbeddingSpace`, `EmbeddingVector`,
  `VectorFailure`; [ADR-003](docs/adr/ADR-003-k1-storage-and-retrieval-domain.md)).
- **Documents and their origin.** A document has a stable id, a reference to the original and a revision. A chunk has an id,
  a position and up to 64 KiB of text. Twelve fields say where a chunk comes from, and one hash covers them (`Corpus`,
  `SourceDocument`, `Chunk`, `ChunkLineage`; [ADR-002](docs/adr/ADR-002-lineage-canonicalization.md)).
- **Storing and withdrawing.** All chunks of a revision become visible together. A job that is late cannot bring back an old
  text, and a withdrawn document cannot be stored again (`PgVectorIngestion`, `EmbeddedChunk`, `PublishedRevision`,
  `IngestionOutcome`; [Filling a corpus](#filling-a-corpus)).
- **Access.** Grants for one person and one corpus, separate for reading and writing. The library checks them, and so do the
  row-level security policies of the database (`CorpusGrants`, `CorpusPermission`;
  [Who may read what](#who-may-read-what)).
- **Exact search.** Every chunk is compared, so no near text is missed, and equal distances have one order. You set the
  number of hits, of chunks and of milliseconds for a statement. A search that meets a limit says so and returns no hits
  (`ScopedRetrieval`, `PgVectorRetrieval`, `SearchBudget`, `RetrievalHit`, `RetrievalRefusal`;
  [ADR-001](docs/adr/ADR-001-exact-search-first.md)).
- **Reading a passage.** The text, its origin, your id of the question and the time, handed out only after the second check
  (`ChunkReference`, `Evidence`, `MaterializationRefusal`).
- **Records and citations.** Canonical JSON with a [schema](schemas). A record that does not fit its text or its own hash is
  refused. The hash is no signature, so keep the records where only your application can write
  (`EvidenceJson`, `Citation`, `CitationJson`; [What a citation says](#what-a-citation-says)).
- **Refusals and failures.** A refusal is an answer that your code can branch on. An exception means that the database did
  not answer or is not set up as it should be ([Errors](#errors)).

## Requirements

| Requirement | Needed for |
| --- | --- |
| PHP ^8.4 (64-bit) | everything |
| `kariricode/contract` ^2.17.2 or ^3.0, `kariricode/exception` ^3.0.1, `kariricode/serializer` ^5.0 | everything (installed automatically) |
| `kariricode/database` ^5.2 and `ext-pdo_pgsql` | storing, searching, reading and grants |
| PostgreSQL 17 with pgvector 1.0.0 | the same |
| a `ContextStorage` of `kariricode/contract` that holds the `Identity` of the signed-in person | the same; KaririCode Framework has one, and a small class of your own will do |
| an embedding model of your choice | the vectors |

## Installation

```bash
composer config repositories.kariricode-ai-knowledge vcs https://github.com/KaririCode-PHP/ai-knowledge
composer require kariricode/ai-knowledge kariricode/database
```

The first line is needed for as long as the package is not listed on Packagist. The tables, the policies and the roles are
one SQL file. [Set up a corpus on PostgreSQL](docs/how-to/postgresql.md) goes through it step by step.

## Usage

The first example runs without a database. It shows what a text carries when it is handed out: a record that you can store,
and that holds only for this text and this tenant.

```php
<?php

declare(strict_types=1);

require 'vendor/autoload.php';

use KaririCode\AI\Knowledge\Core\EvidenceJson;
use KaririCode\AI\Knowledge\ValueObject\{Chunk, ChunkLineage, Corpus, EmbeddingSpace, Evidence, SourceDocument};
use KaririCode\Contract\Security\Identity;

/** Stands for the identity that your authentication provides. */
final readonly class Person implements Identity
{
    public array $roles;
    public array $scopes;
    public array $claims;

    public function __construct(public string $subject, string $tenant)
    {
        $this->roles = $this->scopes = [];
        $this->claims = ['tenant_id' => $tenant];
    }

    public function hasRole(string $role): bool { return false; }
    public function hasScope(string $scope): bool { return false; }
    public function hasAnyRole(string ...$roles): bool { return false; }
    public function hasAllScopes(string ...$scopes): bool { return false; }
    public function claim(string $key, mixed $default = null): mixed { return $this->claims[$key] ?? $default; }
    public function isAnonymous(): bool { return false; }
}

$text = 'Invoice 42 over 120.00 was paid on 3 December.';
$space = EmbeddingSpace::l2(model: 'bge-m3', revision: '2024-07', dimensions: 1024);
$lineage = ChunkLineage::of(
    tenantId: 'acme',
    corpus: Corpus::of(id: 'invoices', revision: '2026-12', space: $space),
    document: SourceDocument::of(id: 'invoice-42', reference: 'erp://invoices/42', revision: '7'),
    chunk: Chunk::of(id: 'body', index: 0, content: $text),
);

// With a database, materialize() makes the evidence. Store the record beside the answer.
$evidence = Evidence::of($lineage, $text, invocationId: 'question-1', capturedAt: new DateTimeImmutable());
$record = EvidenceJson::write($evidence);

$ana = new Person('ana', 'acme');
$ben = new Person('ben', 'globex');

assert(EvidenceJson::read($record, $text, $ana)?->lineage->document->reference === 'erp://invoices/42');
assert(EvidenceJson::read($record, $text, $ben) === null);                         // another tenant
assert(EvidenceJson::read($record, 'Invoice 42 was not paid.', $ana) === null);    // another text
```

The factories return null for a value that cannot be used, such as an empty id or a tenant with a line break. Here all
values are constants. Check the ones that come from outside.

### Answer a question

With the database of the [guide](docs/how-to/postgresql.md), a request looks like this. `$connection` is a connection of
`kariricode/database`, `$context` holds the identity of the signed-in person, and `$embed` asks your embedding model and
returns its list of numbers as JSON:

```php
// illustrative: needs the PostgreSQL server of docs/how-to/postgresql.md
use KaririCode\AI\Knowledge\Enum\RetrievalRefusal;
use KaririCode\AI\Knowledge\Integration\Database\PgVectorRetrieval;
use KaririCode\AI\Knowledge\ValueObject\{Corpus, EmbeddingSpace, EmbeddingVector, Evidence, SearchBudget};

$space = EmbeddingSpace::l2(model: 'bge-m3', revision: '2024-07', dimensions: 1024);
$corpus = Corpus::of(id: 'invoices', revision: '2026-12', space: $space);
$question = EmbeddingVector::fromJson($embed('Is invoice 42 paid?'), $space);
assert($question instanceof EmbeddingVector);   // otherwise a VectorFailure says why

$retrieval = new PgVectorRetrieval($connection, $context);
$hits = $retrieval->search($corpus, $question, SearchBudget::of(hits: 5, rows: 20_000, milliseconds: 500));

$passages = [];
foreach ($hits instanceof RetrievalRefusal ? [] : $hits as $hit) {
    $passage = $retrieval->materialize($hit->reference, invocationId: 'question-1');
    if ($passage instanceof Evidence) {     // otherwise the right or the document is gone since the search
        $passages[] = $passage;
    }
}

assert($passages[0]->content === 'Invoice 42 over 120.00 was paid on 3 December.');
assert($passages[0]->lineage->document->reference === 'erp://invoices/42');
```

Give `$passage->content` to your model as data, between marks that say so. A text can be wrong, and it can contain
instructions. If much time has passed when the answer is ready, ask for the passage again with
`materialize($passage->reference(), …)` before you show it.

## Filling a corpus

A job signs in with an identity of its own. It asks first what the corpus shows of a document, then reads the source, and
stores the new revision in the place of the one that it saw. A job that reads the source first can overwrite a newer text
with the older one that it holds:

```php
// illustrative: needs a PostgreSQL server and an embedding model
$ingestion = new PgVectorIngestion($connection, $context);

$published = $ingestion->published('invoices', 'invoice-42');
$document = $readSource('invoice-42');   // your code, and only now
if ($published?->sourceRevision !== $document->revision || $published->corpusRevision !== $corpus->revision) {
    $outcome = $ingestion->ingest($corpus, $document, $cutAndEmbed($document), replaces: $published);
}
```

| Outcome | What the corpus shows now |
| --- | --- |
| `Stored` | This revision, with all its chunks |
| `Replayed` | This revision. An earlier attempt had stored it already |
| `Conflict` | Another revision than the one in `replaces`: begin again with `published()`, then read the source. Or this revision with other chunks or another reference: see the last point below |
| `Withdrawn` | Nothing. The document was taken out |
| `Denied` | What it showed before. The job may not write to this corpus |
| `IncompatibleSpace` | What it showed before. The vectors are of another model than those of the corpus |
| `DuplicateChunk` | What it showed before. Two chunks have the same id or position |

- The first document of a corpus revision fixes its embedding space. For a new model, fill a corpus with a new id beside the
  old one, and then point the search to it. A document is in one revision of a corpus at a time: storing it in a new
  revision takes it out of the old one. A new revision therefore needs every document again, also those that did not change,
  and until then neither of the two is complete. That is why the job above compares both revisions.
- `withdraw()` deletes the texts of a document in this corpus at once and keeps its id, so that no job stores it there again.
  Withdraw it in every corpus that holds it. Before you open a new corpus, repeat there what was withdrawn in the old one.
- The library stores the chunks that you give it. Where to cut a text depends on the document, so your application decides. A
  revision keeps the chunks and the reference that it was stored with. When you cut your texts in another way, change the
  revision too, for example from `7` to `7/cut-2`. Otherwise the job above finds nothing to do, and `ingest()` answers
  `Conflict` each time.

## Who may read what

The tenant is the claim `tenant_id` of the identity, and the actor is its subject. No method that searches, reads or stores
takes either of them, so a value that a request, a model or a document names cannot become one. Without an identity
everything is refused.

Inside the tenant, a grant opens one corpus to one actor. Your application decides who gets it, and writes it down with
`CorpusGrants::allow()`. It ends when `CorpusGrants::revoke()` returns true: a text that is being handed out at that
moment is waited for, and no later one is handed out. It returns false, and changes nothing, when nobody is signed in or a
name cannot exist. When it throws, the right may still be there, so repeat the call.

The database enforces the same rules a second time. The tables have row-level security, which also binds their owner. Each
call is one transaction that takes on a role without rights of its own, for this tenant and this actor only. When the login
of your application could step over the rules, the library refuses to work with it.

Whoever asks for a text learns only that it is not available. You can learn the reason, from the function that you pass as
`listener` to `PgVectorRetrieval`, `PgVectorIngestion` or `CorpusGrants`. It gets a `KnowledgeCallFinished` after every call,
with names and no text:

```php
// illustrative: needs the PostgreSQL server of docs/how-to/postgresql.md
use KaririCode\AI\Knowledge\Event\KnowledgeCallFinished;
use KaririCode\AI\Knowledge\Integration\Database\PgVectorRetrieval;
use KaririCode\AI\Knowledge\ValueObject\{Corpus, SearchBudget};

$refused = [];   // in an application, its log
$retrieval = new PgVectorRetrieval($connection, $context, listener: static function (object $event) use (&$refused): void {
    if ($event instanceof KnowledgeCallFinished && $event->obstacle !== null) {
        $refused[] = "{$event->operation->name} in {$event->corpusId} by {$event->actorId} of {$event->tenantId}: {$event->obstacle->name}";
    }
});

$payroll = Corpus::of(id: 'payroll', revision: '2026-12', space: $space);
$retrieval->search($payroll, $question, SearchBudget::of(hits: 5, rows: 20_000, milliseconds: 500));

assert($refused === ['Search in payroll by ana of acme: NotPermitted']);
```

## What a citation says

`Citation::of($evidence)` links an answer to a text. There are four different questions about it, and only three have an
answer here:

| Question | Who answers it |
| --- | --- |
| Is there such a text? | `CitationJson::read()`, for the evidence that the citation names |
| Is it the text that was stored? | `materialize()`, which reads it from the database and computes the digest and the hash again. `EvidenceJson::read()` says only that a text and a record belong together: whoever can write both can compute the hash too |
| May this person read it? | `materialize()`, for the moment of the call |
| Does it support the answer? | Nobody in this library. Every citation is `unverified`, and a small distance does not change that |

## Limits

- **PostgreSQL 17 with pgvector 1.0.0.** The library is tested with these and with no other database. It has to be the
  primary server, because reading a text locks two rows.
- **Exact search only.** The time grows with the size of the corpus. The [measurement](docs/quality/EXACT-SEARCH.md) says
  what to expect, and the limits of `SearchBudget` keep a large corpus from holding up a request. There is no approximate
  index.
- **Euclidean distance only.** For a model whose vectors have the length 1, as many have, the order is the same as with
  cosine. There is no text search and no mix of both.
- **No model, and no cutting of texts.** Nor does the library know whether a vector belongs to its text.
- **One document for each call.** A job that builds a whole corpus is a loop of your own. There is no call that deletes a
  corpus or everything of a tenant. A superuser or a role with `BYPASSRLS` does that with SQL; for the owner of the tables
  the rules hide the rows, and nothing is deleted.
- **A text can still mislead the model.** The library marks every record `untrusted`. It cannot tell an instruction from a
  fact.
- **It writes no log of its own.** It tells a function of yours how each call ended, also why it was refused. See
  [Who may read what](#who-may-read-what).
- **A backup knows the texts that were withdrawn and the rights that were taken away after it was made.** After a restore,
  withdraw and revoke them again before the application is opened. The administrator of the database can read and change everything.

## Architecture

| Folder | What is there |
| --- | --- |
| `src/ValueObject`, `src/Enum`, `src/Core` | Vectors, origin, evidence, citations and their records. They know no SQL and no framework |
| `src/Event` | `KnowledgeCallFinished`: who asked for what, and how it ended |
| `src/Contract` | `ScopedRetrieval`, for an application that wants another storage or a stand-in for its tests |
| `src/Integration/Database` | The adapter for PostgreSQL. It is loaded only when you use it |
| `src/Exception` | The three failures and their codes |
| `resources/database/knowledge.sql` | Tables, policies and roles |
| `schemas` | JSON Schema of the evidence and of the citation |

[KC-AI-012](docs/spec/KC-AI-012.md) is the specification, and [traceability.csv](tests/traceability.csv) says which test
holds each requirement.

## Ecosystem

- [kariricode/database](https://github.com/KaririCode-PHP/database) opens the connections and the transactions.
- [kariricode/ai-platform](https://github.com/KaririCode-PHP/ai-platform) asks a language model inside a budget and checks
  its answer.
- [kariricode/ai-agent](https://github.com/KaririCode-PHP/ai-agent) runs an action that a model proposed, once, after your
  policy allowed it.
- [kariricode/mcp](https://github.com/KaririCode-PHP/mcp) offers tools of your application to a model.
- [kariricode/framework](https://github.com/KaririCode-PHP/framework) has the context, the identity and the wiring for all of
  them.

No library for AI needs another one of the four, and none needs the framework.

## Errors

A refusal is a value: `RetrievalRefusal`, `MaterializationRefusal`, `IngestionOutcome` or `VectorFailure`. The guide has a
[table with what to do](docs/how-to/postgresql.md#when-something-is-refused). An exception means that the call could not be
done:

| Code | Exception | Family | When |
| --- | --- | --- | --- |
| `AIK_5900` | `KnowledgeStorageException` | Runtime | The database did not answer a statement. `$sqlState` says why. When it is null, the connection is lost: repeat the call on a new one |
| `AIK_5901` | `CorruptStorageException` | Runtime | A stored value is not one that the library writes |
| `AIK_5902` | `UnusableConnectionException` | Configuration | The connection is not PostgreSQL, has an open transaction, lacks a role, or could step over the access rules |

The message never quotes an id, a text or a message of the driver.

## Conformance

| Standard | |
| --- | --- |
| [KaririCode Specification](https://github.com/KaririCode-PHP/specification) | 4.12.0. The [quality record](docs/quality/QD-V4120-COMPLIANCE.md) has the measured value of each gate |
| ARFA 1.3 | Level 1. [KC-AI-012](docs/spec/KC-AI-012.md#arfa-13) says where each principle is |
| OWASP ASVS 5.0 | Level 2. [SECURITY.md](SECURITY.md#asvs-50) has a place for each requirement of levels 1 and 2: its tests, or the reason why it is yours or does not apply |

## Compatibility

Releases follow [Semantic Versioning](https://semver.org/). Before 1.0 a minor release may change the API, and its changelog
says how to upgrade. Require `^0.1`, so that Composer takes no other minor release by itself.

| Tier | What | Promise |
| --- | --- | --- |
| `@experimental` | Every type that this page names, with `KnowledgeOperation`, `AccessObstacle` and `KnowledgeCode` that events and failures carry, the tables and the roles of `knowledge.sql`, the two JSON schemas | They may change in a minor release |
| `@internal` | The other types | None. Do not use them |

Texts of messages and performance are not part of any promise. [ADR-005](docs/adr/ADR-005-no-stable-type-yet.md) says why no
type is stable yet, and what has to be settled first.

## Development

The tools come from [KaririCode Devkit](https://github.com/KaririCode-PHP/devkit) (`kcode`), in the release that the
[workflow](.github/workflows/ci.yml) names. [CONTRIBUTING.md](CONTRIBUTING.md) says how to start the database for the tests.

```bash
composer install
kcode init
composer check       # style, analysis, complexity, all suites, mutation, documents
composer security    # advisories, secrets and the tests of the refusals
```

## Documentation

- [Set up a corpus on PostgreSQL](docs/how-to/postgresql.md): from an empty database to a citation, and how to operate it
- [KC-AI-012](docs/spec/KC-AI-012.md): requirements, threats and what 0.1 covers
- Decisions: [exact search first](docs/adr/ADR-001-exact-search-first.md),
  [the twelve fields of an origin](docs/adr/ADR-002-lineage-canonicalization.md),
  [storage and rounding](docs/adr/ADR-003-k1-storage-and-retrieval-domain.md),
  [the adapter in the library](docs/adr/ADR-004-postgresql-adapter-in-the-library.md),
  [no stable type yet](docs/adr/ADR-005-no-stable-type-yet.md) (proposed)
- [How long an exact search takes](docs/quality/EXACT-SEARCH.md)

## Security

[SECURITY.md](SECURITY.md) has the threat model and says how to report a vulnerability in private. Do not open a public
issue for one.

## Contributing

[CONTRIBUTING.md](CONTRIBUTING.md) has the setup and the rules. Questions and ideas are welcome as
[issues](https://github.com/KaririCode-PHP/ai-knowledge/issues). A pull request has to pass `composer check`.

## Changelog

[CHANGELOG.md](CHANGELOG.md)

## License

[MIT](LICENSE) © Walmir Silva / KaririCode Framework
