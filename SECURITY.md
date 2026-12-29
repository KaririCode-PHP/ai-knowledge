# Security Policy: kariricode/ai-knowledge

Part of the KaririCode Framework. Security baseline: OWASP ASVS 5.0, target level 2, with three requirements of level 3
that decide who may still read a text (V8.3.2, V14.2.7, V15.4.2). KaririCode Specification V4.11.1 §12, §20–§24 and §32.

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
| A right that was taken away, or a document withdrawn, after the search | Reading a text checks the grant and the document again and locks both. A revocation or a withdrawal came before and is seen, or waits until the text was read. Readings that start after it wait behind it, so they cannot hold it back | A text that you already hold stays readable. Ask for it again before you show an answer that took long | V8.3.2, V15.4.2 |
| A pooled connection that keeps the tenant of the last request | Role, tenant and actor are set for one transaction and end with it. A call inside an open transaction is refused | Nothing | V8.4.1 |
| A database login that can step over the policies | Before every call the library asks whether the login is a superuser, has `BYPASSRLS`, owns the tables or may take on such a role, and whether the policies are on. Otherwise it refuses to work. Reading, writing and granting are three roles | Give each login only the role that it needs. A web server needs to read. The roles belong to the whole server, so let only these logins connect to the database | V13.2.2 |
| SQL injection | Every statement is a constant, and every value is a bound parameter | Nothing | V1.2.4 |
| A text that should be gone comes back | A withdrawal deletes the texts and keeps the id closed. A new revision deletes the old one in the same transaction. A late job gets a conflict | Withdraw a document in every corpus that holds it when its source is deleted. After a restore from a backup, repeat the withdrawals and the revocations since then before you open the application | V14.2.7 |
| A text or a record that somebody changed | The digest of the text and the hash over its origin are computed again before a text, a record or a citation is accepted. A record is read in its own tenant only | The hashes are no signature. Whoever can write to the table can compute them again, and the administrator of the database can do everything | V2.2.3 |
| A search that takes too much | Every search has a limit of chunks and of milliseconds, without a default. A corpus above the limit is not searched, and a search that met a limit returns no hits. A statement waits five seconds for a lock | The number of searches at the same time. The [measurement](docs/quality/EXACT-SEARCH.md) says what one costs | V15.1.3, V15.2.2 |
| Vectors of two models in one corpus | The space is a part of the corpus revision, and another one is refused. Dimensions, numbers and distances have bounds, and the database has to return the bits that it was sent | Change the name of the revision when the model changes behind the same name | V2.2.1, V2.2.3 |
| Inner details in a failure | The messages are fixed. What varies is a code, an SQLSTATE or the name of a role. The message of the driver is left out, because it can quote a text | Show your users a message of your own | V16.5.1, V16.2.5 |
| A step that ends half done | One transaction holds each step, so it is done completely or not at all. A failure is an exception and never an empty result | When the connection breaks after the COMMIT was sent, the step is done although the call failed. Repeat the same call on a new connection | V2.3.3, V16.5.3 |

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
| V2.2.1, V2.2.3 | Vectors and spaces | `EmbeddingVectorTest::everythingElseIsRefusedWithItsReason`, `RetrievalTest::aCorpusInAnotherSpaceIsRefused`, `RetrievalTest::aQuestionInAnotherSpaceDoesNotReachTheDatabase`, `RetrievalTest::aDistanceThatIsNotFiniteEndsTheSearch`, `IngestionTest::everyVectorHasToBeInTheSpaceOfTheCorpus`, `IngestionTest::aCorpusRevisionKeepsTheSpaceOfItsFirstDocument`, `GuardTest::aVectorThatTheDatabaseChangesIsNotStored`, `GuardTest::aQuestionThatTheDatabaseChangesFindsNothing` |
| V2.2.3 | Changed rows, records and citations | `MaterializationTest::aRowThatSomebodyChangedIsNotHandedOut`, `EvidenceJsonTest::aChangedRecordIsRefused`, `EvidenceJsonTest::aRecordWithAnotherTextIsRefused`, `EvidenceJsonTest::aRecordIsReadInItsOwnTenantOnly`, `CitationJsonTest::aCitationOfOtherEvidenceIsRefused` |
| V2.3.3, V16.5.3 | Whole steps or none | `IngestionTest::anAttemptThatReplacesAnotherRevisionThanTheVisibleOneChangesNothing`, `ConcurrencyTest::theSecondOfTwoJobsWithNewRevisionsIsTooLate`, `ConcurrencyTest::twoJobsThatStoreDifferentTextsDoNot`, `ConcurrencyTest::aWithdrawalWinsAgainstAJobThatStoresTheDocumentAtTheSameTime` |
| V8.2.1, V8.2.2 | The grant, by name | `RetrievalTest::whoeverMayNotReadTheCorpusIsRefused`, `PredicatesTest::whoeverHasNoGrantIsRefused`, `MaterializationTest::aReferenceIsNoRight`, `MaterializationTest::aReferenceThatNoSearchReturnedGivesNothing`, `IngestionTest::whoeverMayNotWriteToTheCorpusChangesNothing` |
| V8.3.1 | The tenant and the actor come from the context | `ApiSurfaceTest::nobodyTellsTheStorageWhoIsAsking`, `CallerTest::withoutBothThereIsNoCaller`, `RetrievalTest::theContextIsAskedInEveryCall` |
| V8.3.2, V15.4.2 | A right that ends | `ConcurrencyTest::aChangeThatCameFirstIsSeen`, `ConcurrencyTest::aChangeThatComesLaterWaitsUntilTheTextWasRead`, `ConcurrencyTest::aReadingThatComesLaterWaitsBehindAChange`, `ConcurrencyTest::theChangesOfTheLibraryWaitForTheReadingsBeforeThem`, `ConcurrencyTest::aRevocationOfTheLibraryWaitsForAReader`, `ConcurrencyTest::aWithdrawalOfTheLibraryWaitsForAReader`, `MaterializationTest::theAccessIsCheckedAgain`, `RetrievalTest::aRightThatWasTakenAwayIsGone` |
| V8.4.1 | One tenant, twice | `PredicatesTest::aSearchStaysInItsTenantAndCorpus`, `PredicatesTest::aChangeStaysInItsTenant`, `RowSecurityTest::aStatementWithoutAConditionSeesTheRowsOfItsCallerOnly`, `RowSecurityTest::noRowOfAnotherScopeIsChanged`, `RowSecurityTest::thePoliciesBindTheOwnerOfTheTablesToo`, and `ConnectionReuseTest` for a pooled connection |
| V13.2.2 | Logins and roles | `GuardTest::aSuperuserIsRefused`, `GuardTest::aLoginThatCouldGetAroundTheRulesIsRefused`, `GuardTest::aLoginWithoutTheRoleIsToldWhichOneIsMissing`, `GuardTest::aTableWithoutItsRulesIsRefused`, `GuardTest::anOpenTransactionIsRefused`, `RowSecurityTest::theDatabaseRefusesEveryOtherStatement`, `GrantsTest::nobodyChangesARight` |
| V14.2.7 | Deleted texts | `IngestionTest::aWithdrawnDocumentKeepsItsIdAndNothingElse`, `IngestionTest::aWithdrawnDocumentDoesNotComeBack`, `IngestionTest::aWithdrawalHoldsForADocumentThatIsStoredLater`, `IngestionTest::aNewRevisionReplacesTheWholeOldOne`, `MaterializationTest::aHitOfTheOldTextDoesNotGiveTheNewOne` |
| V15.1.3, V15.2.2 | The budget of a search | `SearchBudgetTest::thereIsNoSearchWithoutALimit`, `RetrievalTest::aCorpusWithMoreChunksThanTheBudgetIsNotSearchedInPart`, `RetrievalTest::aSearchThatRunsOutOfTimeHasNoHits`, `ConcurrencyTest::aLockThatNobodyGivesBackIsAFailure` |
| V16.2.1, V16.3.2 | Refusals that can be recorded | `ObservationTest::onlyTheListenerLearnsWhyACallWasRefused`, `ObservationTest::everyCallIsToldWithItsNamesAndItsEnd`, `ObservationTest::aNameThatCannotExistIsLeftOut` |
| V16.2.5, V16.5.1 | Failures | `GuardTest::aFailureOfTheDatabaseSaysItsCodeAndNothingElse`, `FailureTest::whatVariesIsDataAndNotText`, `ExceptionShapeTest::theSentenceOfARuleDoesNotVary` |

The refusals among them are in the group `fail-closed`, which `composer security` runs on its own.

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
- Release tags are signed by the maintainer (Specification V4.11.1 §32).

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
