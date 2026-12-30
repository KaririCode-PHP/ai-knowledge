# Set up a corpus on PostgreSQL

This guide starts with an empty database and ends with a passage, its origin and a citation. The SQL and the PHP of the
steps 2 to 6 are run by [GuideTest](../../tests/Integration/Database/GuideTest.php) on a real server, except the connection of
step 2 and the call of the model in step 4.

- [Before you start](#before-you-start)
- [1. Create the tables, the rules and the roles](#1-create-the-tables-the-rules-and-the-roles)
- [2. Give each part of the application its own login](#2-give-each-part-of-the-application-its-own-login)
- [3. Say who may read and who may write](#3-say-who-may-read-and-who-may-write)
- [4. Store a document](#4-store-a-document)
- [5. Search, read and cite](#5-search-read-and-cite)
- [6. Change or withdraw a document](#6-change-or-withdraw-a-document)
- [7. Operate it](#7-operate-it)
- [When something is refused](#when-something-is-refused)

## Before you start

You need:

- PostgreSQL 17 with pgvector 1.0.0. The library is tested with these two and with no others.
- PHP 8.4 or later with `ext-pdo_pgsql`, and the two packages:

  ```bash
  composer config repositories.kariricode-ai-knowledge vcs https://github.com/KaririCode-PHP/ai-knowledge
  composer require kariricode/ai-knowledge kariricode/database
  ```

  The first line is needed for as long as the package is not listed on Packagist.

- A database role that will own the tables. It must not be one that the application signs in with.
- A model that turns a text into a vector. The library does not call it. You give it the answer.
- A `KaririCode\Contract\Context\ContextStorage` that holds the `KaririCode\Contract\Security\Identity` of the person or the
  job that is at work. The identity needs a subject and a claim `tenant_id`, each with 1 to 128 characters. KaririCode Framework and
  Authenticator put it there. Without them, your own code does, after it has authenticated the caller.

## 1. Create the tables, the rules and the roles

Only a superuser can create the extension. On a managed server, switch it on in the way that the provider describes.

```sql
CREATE EXTENSION IF NOT EXISTS vector;
```

Then run the file of the library as the role that will own the tables. This role has to own the database, or to have `CREATE` on
the schema `public`. The file creates three roles the first time, so the owner needs `CREATEROLE` for this step as well.

```bash
psql --single-transaction --set ON_ERROR_STOP=1 \
     --file vendor/kariricode/ai-knowledge/resources/database/knowledge.sql \
     "$OWNER_DATABASE_URL"
```

There are four tables now, all with row-level security that also binds their owner, and three roles that cannot sign in:

| Role | What it may do, where the grants of step 3 allow it |
| --- | --- |
| `kc_ai_knowledge_reader` | Search a corpus and read the passages found |
| `kc_ai_knowledge_writer` | Store and withdraw documents. It cannot read a text |
| `kc_ai_knowledge_grantor` | Say which actor of the tenant may read or write a corpus |

## 2. Give each part of the application its own login

A web process only reads. The job that fills the corpus only writes. The part that manages access does neither. Run this as the
role of step 1. When another database of the server had created the three roles before, run it as a superuser.

```sql
CREATE ROLE app_web   LOGIN PASSWORD 'replace-this-one';
CREATE ROLE app_index LOGIN PASSWORD 'replace-this-one-too';
CREATE ROLE app_admin LOGIN PASSWORD 'and-this-one';

GRANT kc_ai_knowledge_reader  TO app_web   WITH INHERIT FALSE, SET TRUE;
GRANT kc_ai_knowledge_writer  TO app_index WITH INHERIT FALSE, SET TRUE;
GRANT kc_ai_knowledge_grantor TO app_admin WITH INHERIT FALSE, SET TRUE;
```

`INHERIT FALSE` keeps the rights out of every other statement of the application. The library takes the role on with the tenant
and the actor, for one transaction, and both end with it. A pooled connection therefore starts the next request without them.

The three roles belong to the whole server. If it has other databases, let nobody but these logins connect to this one:
`REVOKE CONNECT ON DATABASE app FROM PUBLIC` and `GRANT CONNECT ON DATABASE app TO app_web, app_index, app_admin`. Otherwise the
login of another application that has one of the roles can open this database and name any tenant.

Before each call the library asks the database whether the rules hold for this login. They do not hold for a superuser, for a
role with `BYPASSRLS`, for the owner of a table, or for a login that may take on such a role. In all these cases the call fails
before anything is read.

Connect as usual with KaririCode Database:

```php
// illustrative: needs the database of this guide and its password
use KaririCode\Database\Core\Connection\ConnectionFactory;
use KaririCode\Database\ValueObject\ConnectionParams;

$connection = (new ConnectionFactory())->createConnection(new ConnectionParams(
    driver: 'pdo_pgsql',
    host: 'db.internal',
    port: 5432,
    database: 'app',
    username: 'app_web',
    password: $password,
));
```

When the database is on another host, pass `tlsCaFile` too, the file of the authority that signed its certificate. The connection is
then encrypted and goes to that server, or it does not open. Without it nobody checks which server answers.

In the next steps `$connection` belongs to the login that the step names, and `$context` is the `ContextStorage` of the request
or of the job.

## 3. Say who may read and who may write

Login: `app_admin`. Your application decides who gets a right. Check that first, then write the result down:

```php
// illustrative: needs the PostgreSQL server of docs/how-to/postgresql.md
use KaririCode\AI\Knowledge\Enum\CorpusPermission;
use KaririCode\AI\Knowledge\Integration\Database\CorpusGrants;

$grants = new CorpusGrants($connection, $context);

assert($grants->allow('invoices', 'indexer', CorpusPermission::Write));
assert($grants->allow('invoices', 'ana', CorpusPermission::Read));
```

The tenant is the one of the identity in `$context`, so nobody can grant anything in another tenant. The corpus does not have to
exist yet. When a person loses the right in your application, call `revoke()` in the same place. The right ends when it
returns true. It returns false, and changes nothing, when nobody is signed in or a name cannot exist.

## 4. Store a document

Login: `app_index`, with a job whose identity has the subject `indexer`.

First cut the text into chunks and let the model compute a vector for each. Take the list of numbers from the answer as JSON. This
is one way to do it with a server that speaks the OpenAI format; `$post` stands for your HTTP client:

```php
// illustrative: needs a model server and your HTTP client
$embed = static function (string $text) use ($post): string {
    $answer = json_decode($post('/v1/embeddings', ['model' => 'bge-m3', 'input' => $text]), true, flags: JSON_THROW_ON_ERROR);

    return json_encode($answer['data'][0]['embedding'], JSON_THROW_ON_ERROR);
};
```

Then describe where the text comes from, and store it:

```php
// illustrative: needs the PostgreSQL server of docs/how-to/postgresql.md
use KaririCode\AI\Knowledge\Enum\IngestionOutcome;
use KaririCode\AI\Knowledge\Integration\Database\PgVectorIngestion;
use KaririCode\AI\Knowledge\ValueObject\Chunk;
use KaririCode\AI\Knowledge\ValueObject\Corpus;
use KaririCode\AI\Knowledge\ValueObject\EmbeddedChunk;
use KaririCode\AI\Knowledge\ValueObject\EmbeddingSpace;
use KaririCode\AI\Knowledge\ValueObject\EmbeddingVector;
use KaririCode\AI\Knowledge\ValueObject\SourceDocument;

$space = EmbeddingSpace::l2(model: 'bge-m3', revision: '2024-07', dimensions: 1024) ?? throw new LogicException('No space.');
$corpus = Corpus::of(id: 'invoices', revision: '2026-12', space: $space) ?? throw new LogicException('No corpus.');

$invoice = SourceDocument::of(id: 'invoice-42', reference: 'erp://invoices/42', revision: '7');
$body = Chunk::of(id: 'body', index: 0, content: 'Invoice 42 over 120.00 was paid on 3 December.');
assert($invoice !== null && $body !== null);   // null means that a value cannot be used, for example an empty id

$vector = EmbeddingVector::fromJson($embed($body->content), $space);
assert($vector instanceof EmbeddingVector);    // otherwise a VectorFailure says why

$ingestion = new PgVectorIngestion($connection, $context);
$outcome = $ingestion->ingest($corpus, $invoice, [new EmbeddedChunk($body, $vector)]);

assert($outcome === IngestionOutcome::Stored);
```

- **The space** is the model, your name for its exact weights, and the number of dimensions. The first document fixes it for the
  corpus revision. For a new model, fill a corpus with a new id beside the old one, then point the application to it. A document
  is in one revision of a corpus at a time: storing it in a new revision takes it out of the old one. A new revision therefore
  needs every document again, also those that did not change.
- **The reference** leads a person to the original. **The revision** changes whenever the original does, and
  also when you cut the text in another way: a revision keeps the chunks and the reference that it was stored with.
- **A chunk** has an id that is unique in the document, its position, and 1 byte to 64 KiB of text.
- `ingest()` holds a transaction open, so compute all vectors before the call. All chunks become visible together or not at all.

## 5. Search, read and cite

Login: `app_web`, in a request of the person `ana`.

```php
// illustrative: needs the PostgreSQL server of docs/how-to/postgresql.md
use KaririCode\AI\Knowledge\Core\CitationJson;
use KaririCode\AI\Knowledge\Core\EvidenceJson;
use KaririCode\AI\Knowledge\Enum\RetrievalRefusal;
use KaririCode\AI\Knowledge\Integration\Database\PgVectorRetrieval;
use KaririCode\AI\Knowledge\ValueObject\Citation;
use KaririCode\AI\Knowledge\ValueObject\EmbeddingVector;
use KaririCode\AI\Knowledge\ValueObject\Evidence;
use KaririCode\AI\Knowledge\ValueObject\SearchBudget;

$question = EmbeddingVector::fromJson($embed('Is invoice 42 paid?'), $space);
$budget = SearchBudget::of(hits: 5, rows: 20_000, milliseconds: 500);
assert($question instanceof EmbeddingVector && $budget !== null);

$retrieval = new PgVectorRetrieval($connection, $context);
$hits = $retrieval->search($corpus, $question, $budget);
assert(!$hits instanceof RetrievalRefusal);

$passages = [];
foreach ($hits as $hit) {
    $passage = $retrieval->materialize($hit->reference, invocationId: 'question-1');
    if ($passage instanceof Evidence) {
        $passages[] = $passage;
    }
}

assert($passages[0]->content === 'Invoice 42 over 120.00 was paid on 3 December.');
assert($passages[0]->lineage->document->reference === 'erp://invoices/42');

$record = EvidenceJson::write($passages[0]);                  // keep it beside the text
$citation = CitationJson::write(Citation::of($passages[0]));  // send it with the answer
```

- The search returns no text. `materialize()` asks for the right again and locks it while it reads, so a right that was taken away
  in between counts.
- `$budget` limits the chunks that may be compared and the time. When a limit is met there are no hits and the answer says which one it
  was. Part of a ranking would be no ranking.
- `$hit->distance` orders the hits of one search. It is no probability, and it does not show that a passage answers the question.
- Give a passage to the model as data. It may be wrong, and it may contain instructions.
- Ask again with `materialize($passage->reference(), …)` right before the answer is shown, if minutes have passed.

## 6. Change or withdraw a document

Login: `app_index`. A new revision names the one that it replaces, so a slow job cannot bring back an old text. Ask `published()`
before you read the source, because a job that asks later names a revision that it never saw:

```php
// illustrative: needs the PostgreSQL server of docs/how-to/postgresql.md
use KaririCode\AI\Knowledge\Enum\IngestionOutcome;
use KaririCode\AI\Knowledge\ValueObject\Chunk;
use KaririCode\AI\Knowledge\ValueObject\EmbeddedChunk;
use KaririCode\AI\Knowledge\ValueObject\EmbeddingVector;
use KaririCode\AI\Knowledge\ValueObject\SourceDocument;

$visible = $ingestion->published('invoices', 'invoice-42');
assert($visible?->sourceRevision === '7');

$changed = SourceDocument::of(id: 'invoice-42', reference: 'erp://invoices/42', revision: '8') ?? throw new LogicException();
$text = Chunk::of(id: 'body', index: 0, content: 'The payment of invoice 42 was returned.') ?? throw new LogicException();
$vector = EmbeddingVector::fromJson($embed($text->content), $space);
assert($vector instanceof EmbeddingVector);

assert($ingestion->ingest($corpus, $changed, [new EmbeddedChunk($text, $vector)], replaces: $visible) === IngestionOutcome::Stored);
// A second job that still thinks revision 7 is visible changes nothing.
assert($ingestion->ingest($corpus, $invoice, [new EmbeddedChunk($body, $vector)], replaces: $visible) === IngestionOutcome::Conflict);

assert($ingestion->withdraw('invoices', 'invoice-42') === IngestionOutcome::Withdrawn);
// Its texts are deleted, and the id cannot be used again in this corpus. Withdraw it in every other one that holds it.
assert($ingestion->ingest($corpus, $changed, [new EmbeddedChunk($text, $vector)]) === IngestionOutcome::Withdrawn);
```

An attempt that is repeated after a lost answer gives `Replayed` when the first one had worked.

## 7. Operate it

- **Use the primary server.** `materialize()` locks rows, and a standby refuses that.
- **Let nothing wait for long.** A call waits at most five seconds for each lock that another transaction holds. Then it fails with the
  SQLSTATE `55P03`. A job that stores a document is such a transaction, and readings of that document wait for it. The server ends
  the session of a process that stands still for ten seconds in the middle of a call. That call throws, and nothing of it holds.
- **Repeat a revocation until it answers.** `revoke()` waits up to a minute for each lock, because it has to outlast what the actor is
  doing with this right. What the actor begins later waits behind it, and fails when that takes more than five seconds. When `revoke()` throws,
  the right may still be there. The usual reason is one job that took longer than a minute, or a lower `statement_timeout` of your
  connection. Stop that job first. `allow()` has the same limit. Do not delete the row with a statement of your own: only the methods
  of the library take a place in front of later readings.
- **Record what was refused.** Pass a function as `listener` to the three classes of this guide, and write the events with an
  `obstacle` to your log. The caller does not learn whether a text is missing or not permitted; these events say it. Add the time
  and the request, and for `allow()` and `revoke()` the actor and the right that you changed: the event has none of these. The
  answer waits for your function, so keep it short. Report its errors yourself, because the library drops them. Names come from
  outside, so write them as JSON.
- **Watch the time of a search.** It compares the question with every chunk of the corpus revision. The
  [measurement](../quality/EXACT-SEARCH.md) says what that costs.
- **Back up as a superuser or with `BYPASSRLS`.** For any other role the rules hide rows, and `pg_dump` stops instead of leaving them out.
- **After a restore, withdraw again what was withdrawn since the backup**, and revoke again what was revoked, before the application is
  opened. A backup knows neither. Keep a list of both outside this database.
- **An administrator of the database can read and change everything.** A change that leaves a hash wrong is found when the text
  is read. One that computes the hashes again is not.

## When something is refused

A refusal is a normal answer. Your code should have a branch for it.

| Answer | What it means | What to do |
| --- | --- | --- |
| `RetrievalRefusal::Denied` | Nobody is signed in, or this actor has no right to read the corpus | Show nothing |
| `RetrievalRefusal::UnknownCorpus` | No document was ever stored in this revision | Check the revision, or fill it |
| `RetrievalRefusal::IncompatibleSpace` | Model, revision or dimensions differ from those of the corpus | Compute the question with the model of the corpus |
| `RetrievalRefusal::RowLimitReached` | The corpus has more chunks than `rows` allows | Split the corpus, or raise the limit after a measurement |
| `RetrievalRefusal::TimeLimitReached` | The search took longer than `milliseconds` | The same |
| `MaterializationRefusal::Unavailable` | The right, the document or this revision is gone | Leave the passage out |
| `MaterializationRefusal::IntegrityMismatch` | Somebody changed the stored row | Leave the passage out and look into it |
| `IngestionOutcome::Conflict` | Another revision is visible than the one you named, or this one with other chunks or another reference | Begin again: ask `published()`, then read the source. When the source is still the same revision, give yours a new name |
| `IngestionOutcome::Denied` | The job has no right to write this corpus | Check the grants |

An exception means that the call could not be done:

| Exception | Code | What to do |
| --- | --- | --- |
| `KnowledgeStorageException` | `AIK_5900` | With an SQLSTATE in `$sqlState`, try again later. With null the connection is lost, and the step may be done or not: repeat the same call on a new connection. Null also comes, and nothing is done, when your code opened a transaction with the statement `BEGIN` instead of `beginTransaction()`. The message of the driver is left out, because it can quote a text |
| `CorruptStorageException` | `AIK_5901` | Look at the stored row: another program wrote into the tables. When every call fails, look at the connection: `PDO::ATTR_STRINGIFY_FETCHES` has to be off |
| `UnusableConnectionException` | `AIK_5902` | Correct the set-up. The message says which rule is broken, `$missingRole` which role to grant |
