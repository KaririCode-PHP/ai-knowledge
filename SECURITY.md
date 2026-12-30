# Security Policy: kariricode/ai-knowledge

Part of the KaririCode Framework. Security baseline: OWASP ASVS 5.0, level 2 (`extra.kariricode.asvs` in
`composer.json`), with three requirements of level 3 that decide who may still read a text (V8.3.2, V14.2.7, V15.4.2).
KaririCode Specification V4.12.0 §12, §20–§24 and §32.

## Policy boundaries

This policy covers official KaririCode releases and this repository's published material. An upstream flaw is in scope even
if it was first found in an application. Use synthetic data in reports. Do not send credentials, customer data or production
dumps.

Application teams review their integrations and operate their own deployments. This policy does not offer incident response
for third-party systems, a fixed service level, or any additional warranty. It does not change the applicable license,
separate written agreements, or rights and obligations under applicable law. This policy is not permission to test any
system.

## Reporting a vulnerability

E-mail [security@kariricode.org](mailto:security@kariricode.org) with a description, the affected version and a minimal
reproduction. Do not open a public issue for a vulnerability.

## Risk-based remediation targets

For supported releases, a confirmed vulnerability in this package, in a runtime dependency or in the tools that build a
release is corrected within these calendar days, counted from the day its severity is confirmed (ASVS 5.0 V15.1.1):

| Priority | Remediation target |
|---|---|
| Critical or actively exploited | Immediate triage; within 7 days |
| High | Within 30 days |
| Medium | Within 90 days |
| Low | Within 180 days |

They are targets, not guarantees. Specification §24.6 applies as well: a report is acknowledged within 7 days and triaged
within 14, in private, and disclosure is coordinated. A stricter deadline of another policy comes first. An exception records
its reason, the mitigation, an owner and an expiry date.

Without a vulnerability, a runtime dependency and a tool that builds a release are updated with the next release, at the latest
after 180 days.

## Supported Versions

| Version | Status |
|---|---|
| 0.1.x | Supported. Experimental: a correction may change the API |

## Threat Model

The library keeps texts that not everybody may read, and hands them to an application that gives them to a language model
and shows them to a person. What it protects is one rule: nobody gets a text without a right to it at that moment, or
learns that it exists.

Trusted are the code of the application, the identity in the context of the request, the database server and its
administrator. Not trusted are the question and its vector, every reference to a text, the texts themselves, and records of
evidence and citations that come back from outside.

```
identity ─► context of the request ─► tenant and actor, for every call again
                                              │
question ─► vector ─► search() ───────────────┤  one transaction with a role that has no rights of its own
                                              │  1. is there a grant?   2. row policies   3. scan within the budget
                      hits: references, no text
                                              │
reference ─► materialize() ───────────────────┤  one transaction again
                                              │  1. grant and document locked   2. digest and hash computed again
                      evidence, marked untrusted ─► your application ─► model, person
```

| Threat | Control in this package | What remains with you | ASVS 5.0 |
|---|---|---|---|
| Texts of another tenant | The tenant comes from the claim `tenant_id` of the identity, and no method that searches, reads or stores takes one. Every statement names the tenant, and the row policies of the database ask for it again. They bind the owner of the tables too | Verify the token before the identity enters the context. The claim is as true as its issuer | V8.4.1, V8.3.1 |
| A person without a right, or with a guessed reference | A search, a reading and a storing each ask for the grant by name. A reference gives no right. Whether a text is missing or not permitted is not said | Decide who gets a grant, and check that person before you call `CorpusGrants` | V8.2.1, V8.2.2 |
| A right that was taken away, or a document withdrawn, after the search | Reading a text checks the grant and the document again and locks both. A revocation or a withdrawal came before and is seen, or waits until the text was read. Readings that start after it wait behind it, so they cannot hold it back. A process that stands still for ten seconds in the middle of a call loses its session, and a revocation waits for a minute | A text that you already hold stays readable. Ask for it again before you show an answer that took long. Repeat a revocation that failed, because the right may still be there | V8.3.2, V15.4.2 |
| A pooled connection that keeps the tenant of the last request | Role, tenant and actor are set for one transaction and end with it. A call inside an open transaction is refused | Nothing | V8.4.1 |
| A database login that can step over the policies | Before every call the library asks whether the login is a superuser, has `BYPASSRLS`, owns the tables or may take on such a role, and whether the policies are on. Otherwise it refuses to work. Reading, writing and granting are three roles | Give each login only the role that it needs. A web server needs to read. The roles belong to the whole server, so let only these logins connect to the database | V13.2.2 |
| SQL injection | Every statement is a constant, and every value is a bound parameter | Nothing | V1.2.4 |
| A text that should be gone comes back | A withdrawal deletes the texts and keeps the id closed. A new revision deletes the old one in the same transaction. A late job that asked `published()` before it read the source gets a conflict | Withdraw a document in every corpus that holds it when its source is deleted. After a restore from a backup, repeat the withdrawals and the revocations since then before you open the application | V14.2.7 |
| A text or a record that somebody changed | The digest of the text and the hash over its origin are computed again before a text, a record or a citation is accepted. A record is read in its own tenant only | The hashes are no signature. Whoever can write to the table, or hands you a text with its record, can compute them again. Before you rely on a record from outside, ask `materialize()` with the `reference()` of its evidence. The administrator of the database can do everything | V1.2.3, V2.2.3, V11.2.1, V11.4.1, V11.4.3, V15.3.5 |
| A search that takes too much | Every search has a limit of chunks and of milliseconds, without a default. A corpus above the limit is not searched, and a search that met a limit returns no hits. A statement waits five seconds for a lock, and the change of a right a minute | The number of searches at the same time. The [measurement](docs/quality/EXACT-SEARCH.md) says what one costs | V15.1.3, V15.2.2 |
| Vectors of two models in one corpus | The space is a part of the corpus revision, and another one is refused. Dimensions, numbers and distances have bounds, and the database has to return the bits that it was sent | Change the name of the revision when the model changes behind the same name | V1.4.2, V2.2.1, V2.2.3 |
| Inner details in a failure | The messages are fixed. What varies is a code, an SQLSTATE or the name of a role. The message of the driver is left out, because it can quote a text | Show your users a message of your own | V16.5.1, V16.2.5 |
| A step that ends half done | One transaction holds each step, so it is done completely or not at all. A failure is an exception and never an empty result | When the connection breaks after the COMMIT was sent, the step is done although the call failed. Repeat the same call on a new connection | V2.3.3, V16.5.2, V16.5.3 |

These are outside of what the library can do:

- **Instructions inside a text.** A document can tell the model to do something. The library marks every text `untrusted` and
  prevents nothing. Give the text to the model as data, and let no model decide what is executed.
- **Whether a text supports an answer.** A citation proves that the text exists and was not changed. It is `unverified`, and
  no method raises that.
- **A log.** The library writes none. It tells the `listener` that you pass how each call ended, and for a refusal the reason that
  the caller does not get. Write these events down: they name persons and documents, and hold no text. The event `QueryExecuted`
  of `kariricode/database` carries the bound values, and with them the texts: do not log these.
- **Rights for a single document.** A grant opens a whole corpus. Use one corpus for each group of readers.

## ASVS 5.0

The controls above map to these tests. A conformance test checks that each of them exists.

| Requirement | Control | Tests |
|---|---|---|
| V1.2.4 | Constant statements, bound values | `CodingRulesTest::everyStatementIsAConstant`, `NameTest::nothingElseIsAName` |
| V1.4.2 | Numbers with bounds | `SearchBudgetTest::thereIsNoSearchWithoutALimit`, `ChunkTest::nothingElseIsAChunk`, `EmbeddingVectorTest::theLargestCoordinateIsTwoToThePowerOf54` |
| V1.5.2 | A record is one flat JSON object with known members, and nothing in it names a type | `FlatRecordTest::onlyOneFlatObjectIsARecord`, `EvidenceJsonTest::aChangedRecordIsRefused` |
| V2.2.1, V2.2.3 | Vectors and spaces | `EmbeddingVectorTest::everythingElseIsRefusedWithItsReason`, `RetrievalTest::aCorpusInAnotherSpaceIsRefused`, `RetrievalTest::aQuestionInAnotherSpaceDoesNotReachTheDatabase`, `RetrievalTest::aDistanceThatIsNotFiniteEndsTheSearch`, `IngestionTest::everyVectorHasToBeInTheSpaceOfTheCorpus`, `IngestionTest::aCorpusRevisionKeepsTheSpaceOfItsFirstDocument`, `GuardTest::aVectorThatTheDatabaseChangesIsNotStored`, `GuardTest::aQuestionThatTheDatabaseChangesFindsNothing` |
| V1.2.3, V2.2.3, V15.3.5 | Changed rows, records and citations | `MaterializationTest::aRowThatSomebodyChangedIsNotHandedOut`, `EvidenceJsonTest::aQuotationMarkStaysInItsName`, `EvidenceJsonTest::aChangedRecordIsRefused`, `EvidenceJsonTest::aRecordWithAnotherTextIsRefused`, `EvidenceJsonTest::aRecordIsReadInItsOwnTenantOnly`, `CitationJsonTest::aCitationOfOtherEvidenceIsRefused` |
| V2.3.3, V16.5.2, V16.5.3 | Whole steps or none | `GuardTest::aFailureOfTheDatabaseSaysItsCodeAndNothingElse`, `IngestionTest::anAttemptThatReplacesAnotherRevisionThanTheVisibleOneChangesNothing`, `ConcurrencyTest::theSecondOfTwoJobsWithNewRevisionsIsTooLate`, `ConcurrencyTest::twoJobsThatStoreDifferentTextsDoNot`, `ConcurrencyTest::aWithdrawalWinsAgainstAJobThatStoresTheDocumentAtTheSameTime`, `ConcurrencyTest::aLockThatNobodyGivesBackIsAFailure` |
| V8.2.1, V8.2.2 | The grant, by name | `RetrievalTest::whoeverMayNotReadTheCorpusIsRefused`, `ConcurrencyTest::aStrangerDoesNotWaitForADocument`, `PredicatesTest::whoeverHasNoGrantIsRefused`, `MaterializationTest::aReferenceIsNoRight`, `MaterializationTest::aReferenceThatNoSearchReturnedGivesNothing`, `IngestionTest::whoeverMayNotWriteToTheCorpusChangesNothing` |
| V8.3.1 | The tenant and the actor come from the context | `ApiSurfaceTest::nobodyTellsTheStorageWhoIsAsking`, `CallerTest::withoutBothThereIsNoCaller`, `RetrievalTest::theContextIsAskedInEveryCall` |
| V8.3.2, V15.4.2 | A right that ends | `ConcurrencyTest::aChangeThatCameFirstIsSeen`, `ConcurrencyTest::aChangeThatComesLaterWaitsUntilTheTextWasRead`, `ConcurrencyTest::aReadingThatComesLaterWaitsBehindAChange`, `ConcurrencyTest::theChangesOfTheLibraryWaitForTheReadingsBeforeThem`, `ConcurrencyTest::aJobThatComesLaterWaitsBehindARevocation`, `ConcurrencyTest::aReadingHoldsBackNothingButTheEndOfItsRight`, `ConcurrencyTest::aRevocationOfTheLibraryWaitsForAReader`, `ConcurrencyTest::aReadingThatHangsDoesNotHoldBackTheEndOfItsRight`, `ConcurrencyTest::aWithdrawalOfTheLibraryWaitsForAReader`, `MaterializationTest::theAccessIsCheckedAgain`, `RetrievalTest::aRightThatWasTakenAwayIsGone` |
| V8.4.1 | One tenant, twice | `PredicatesTest::aSearchStaysInItsTenantAndCorpus`, `PredicatesTest::aChangeStaysInItsTenant`, `RowSecurityTest::aStatementWithoutAConditionSeesTheRowsOfItsCallerOnly`, `RowSecurityTest::noRowOfAnotherScopeIsChanged`, `RowSecurityTest::thePoliciesBindTheOwnerOfTheTablesToo`, and `ConnectionReuseTest` for a pooled connection |
| V11.2.1, V11.2.3, V11.4.1, V11.4.3 | SHA-256 of PHP, with 128 bits against collisions | `ChunkTest::theDigestCoversTheBytesOfTheText`, `EvidenceJsonTest::theRecordIsTheOneThatAnotherProgramComputes` |
| V13.2.2 | Logins and roles | `GuardTest::aSuperuserIsRefused`, `GuardTest::aLoginThatCouldGetAroundTheRulesIsRefused`, `GuardTest::aLoginWithoutTheRoleIsToldWhichOneIsMissing`, `GuardTest::aTableWithoutItsRulesIsRefused`, `GuardTest::anOpenTransactionIsRefused`, `RowSecurityTest::theDatabaseRefusesEveryOtherStatement`, `GrantsTest::nobodyChangesARight` |
| V14.2.7 | Deleted texts | `IngestionTest::aWithdrawnDocumentKeepsItsIdAndNothingElse`, `IngestionTest::aWithdrawnDocumentDoesNotComeBack`, `IngestionTest::aWithdrawalHoldsForADocumentThatIsStoredLater`, `IngestionTest::aNewRevisionReplacesTheWholeOldOne`, `MaterializationTest::aHitOfTheOldTextDoesNotGiveTheNewOne` |
| V15.1.3, V15.2.2 | The budget of a search | `SearchBudgetTest::thereIsNoSearchWithoutALimit`, `RetrievalTest::aCorpusWithMoreChunksThanTheBudgetIsNotSearchedInPart`, `RetrievalTest::aSearchThatRunsOutOfTimeHasNoHits`, `ConcurrencyTest::aLockThatNobodyGivesBackIsAFailure` |
| V16.2.1, V16.3.2 | Refusals that can be recorded: who, what and why. Your listener adds when and where | `ObservationTest::onlyTheListenerLearnsWhyACallWasRefused`, `ObservationTest::everyCallIsToldWithItsNamesAndItsEnd`, `ObservationTest::aNameThatCannotExistIsLeftOut` |
| V16.2.5, V16.5.1 | Failures | `GuardTest::aFailureOfTheDatabaseSaysItsCodeAndNothingElse`, `FailureTest::whatVariesIsDataAndNotText`, `ExceptionShapeTest::theSentenceOfARuleDoesNotVary` |

The refusals among them are in the group `fail-closed`, which `composer security` runs on its own.

### The other requirements of levels 1 and 2

Every requirement of levels 1 and 2 is in the table above or in this one. `AsvsMapTest` finds one that is missing or in
both.

| Requirements | Where they belong |
|---|---|
| V15.1.1, V15.1.2, V15.2.1 | In this document and in CI: [the times for a correction](#risk-based-remediation-targets), the inventory and the audits of the [supply chain](#supply-chain) |
| V1.1, V1.2.1, V1.2.2, V1.3.1, V1.3.3–V1.3.5 | Yours: how a passage is cleaned and escaped before a page, a header or an address shows it. The library gives it to you as it was stored |
| V1.3.6, V13.1.1, V13.2.4, V13.2.5, V15.3.2 | Yours: which systems your servers may reach. The library uses the connection that you pass and opens none |
| V2.1, V2.2.2 | Yours: the rules for your own data, checked on the server. The rules of the library are the preconditions in the docblocks of its types and the two files in `schemas/`, and it relies on no check of a browser |
| V2.3.1, V2.3.2, V2.3.4, V2.4.1 | Yours: the steps, the limits and the scarce things of your business, and how often one person may search. A budget limits one search and not their number |
| V8.1, V8.2.3 | Yours: who gets which grant. A grant opens a whole corpus, and the library knows no right to a part of a document |
| V11.1 | Yours: the inventory and the life of your keys. The library has no key, and SHA-256 is its only algorithm |
| V11.2.2 | In a release of the library: the hash of an origin names its algorithm (`sha256:`), so another one can be told apart. There is no key and nothing to encrypt again |
| V12.1.1, V12.1.2, V12.2, V12.3 | Yours: TLS in front of your application and on the way to the database |
| V13.2.1, V13.2.3, V13.3, V13.4 | Yours: the passwords of the logins, the store of your secrets, and the settings of your servers |
| V14.1, V14.2.1–V14.2.4 | Yours: which texts are sensitive, where a passage goes, and how long a copy is kept. The library keeps no copy outside of its tables |
| V15.2.3 | Yours: install with `--no-dev`. The package brings neither its tests nor its tools |
| V15.3.1, V15.3.3, V15.3.4, V15.3.7 | Yours: the fields, the parameters and the caller's address in your own requests and responses |
| V16.1, V16.2.2–V16.2.4, V16.3.1, V16.3.3, V16.3.4, V16.4 | Yours: your log. The library writes none and tells your listener how each call ended |
| V1.2.5–V1.2.9, V1.3.2, V1.3.7–V1.3.11 | Not applicable: the library starts no program, runs no text as code, and builds no pattern, format, template, mail, LDAP, XPath, LaTeX, JNDI or memcache text from data |
| V1.4.1, V1.4.3 | Not applicable: PHP manages the memory |
| V1.5.1 | Not applicable: it reads no XML |
| V3, V14.3, V15.3.6 | Not applicable: it has no page, no cookie and no code for a browser |
| V4, V5 | Not applicable: it answers no HTTP request, and it takes, opens and serves no file |
| V6, V7, V9, V10, V12.1.3 | Not applicable: it has no account, password, session, access token, OAuth role or client certificate. Who asks comes from your authentication |
| V11.3, V11.4.2, V11.4.4, V11.5.1, V11.6.1 | Not applicable: it encrypts and signs nothing, stores no password, derives no key and draws no random value |
| V17 | Not applicable: it has no WebRTC |

## Supply Chain

- Runtime dependencies are `kariricode/contract`, `kariricode/exception` and `kariricode/serializer`. `kariricode/database` is
  suggested. The library opens no file and no network connection of its own.
- `composer.lock` is committed and resolved from Packagist, with no path repository and no quality tool in `require-dev`.
- `composer security` validates the manifest, audits the lock and the lock of the tools (`.kcode/composer.lock`) for
  advisories, scans the tree for secrets and runs the tests of the refusals.
- `composer sbom` writes a CycloneDX 1.5 document (`kcode sbom`). CI keeps it as a build artifact.
- The tools are pinned in `devkit.php`. CI installs the kcode release that `.github/workflows/ci.yml` names, after it checked
  the signature of its tag, its SHA-256 and its attestation. Every action is pinned by its full commit SHA, and the test
  database by the digest of its image. Pull requests get a dependency review.
- Release tags are signed by the maintainer (Specification V4.12.0 §32).

## Hardening checklist for applications

- Use three logins: one that reads, one that fills a corpus, one that grants. None of them owns the tables.
- Let nothing but your authentication write an identity into the context, and give a persistent worker a context that is
  emptied after each request.
- Check your own policy before you call `CorpusGrants`. Whoever reaches it can open every corpus of the tenant.
- Put texts for different groups of readers into different corpora.
- Set the budget of a search from your measurements, and limit how often one person may search.
- Give the passages to the model as data, and check its answer before somebody relies on it.
- Ask for a passage again before you show an answer that took long to produce.
- Treat `AIK_5901` and `MaterializationRefusal::IntegrityMismatch` as an incident: somebody or something changed a row.
- Keep evidence records as confidential as the texts. They name the tenant, the document and its origin.
- Practise a restore, with the withdrawals and the revocations that have to be repeated.
