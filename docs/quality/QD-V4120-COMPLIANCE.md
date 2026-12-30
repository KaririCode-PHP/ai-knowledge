# QD-V4120-COMPLIANCE: kariricode/ai-knowledge

Quality record of version 0.1.0 against KaririCode Specification 4.12.0 (§29.4).
The gates ran on 2026-12-30 on revision [`58ff0e328`](https://github.com/KaririCode-PHP/ai-knowledge/commit/58ff0e328c4f6746a54698c76a0fd294cdc510ab),
with PHP 8.4.29, the official KaririCode DevKit 1.15.0 (`kcode.phar`, SHA-256
`27d68088e0d467b7c1f2a3349dab10608198415d88ef086192c7b56169a1bc9a`) and the tools locked in `devkit.lock`.
The commits after it add these results, the day of the release and one word in the README, and change nothing else.

- **Status: PASS** (G1, G4 and G5)

**Standards:** Specification 4.12.0; ARFA 1.3 level 1; ASVS 5.0 level 2 (`composer.json`, `extra.kariricode`).

G6, the security gate of §24, is decided from the receipt of the exact commit of the release (§24.7), so its
result cannot be in this file: the GitHub release publishes the receipt and the SHA-256 of its `SHA256SUMS`.

## Gates (§29.1)

| Check | Command | Budget | Measured | Result |
|---|---|---|---|---|
| Static analysis | `composer phpstan` | level max, no error, no baseline | no error | pass |
| Code style | `composer cs-check` | no file to fix (`@PER-CS3x0`) | 0 of 86 files | pass |
| Complexity | `composer complexity` | budgets of §13, cognitive complexity included | 126 methods within the budgets, 0 accepted | pass |
| Algorithmic cost | `composer perf-audit` | no finding outside the baseline (§13.3) | 41 files, 0 findings, 0 accepted | pass |
| Instruction counts | `composer perf-cachegrind` | each lane within 1% of its baseline (§13.4) | question: 60,386,406 opcache (-0.00%), 45,839,363 jit (+0.00%) instructions per steady pass | pass |
| Unit tests | `composer test` | every suite passes; no failure, warning, deprecation or risky test | 397 tests, 3,696 assertions | pass |
| Coverage | `kcode test --coverage` | §19.5: 90% of the domain, 80% overall | lines: 99.10% (552 of 557), domain 97.83% (180 of 184); branches: 98.17% (430 of 438); counted on a copy of `src/` in which the 8 unqualified calls of functions such as `substr()` have a leading backslash, because PHP 8.4 compiles each of them to two paths and the second one, a function of that name in the namespace, does not exist | pass |
| Mutation | `composer mutation` | MSI and covered-code MSI at least 80% (§19.4) | covered-code MSI 98%, 593 mutants, 11 not detected | pass |
| Conformance | `composer test-conformance` | the rules of §29.2 pass | 27 tests, 1,605 assertions, part of the suite above | pass |
| Type coverage | `composer psalm` | error level 1, no error, no baseline | no error | pass |
| Security | `composer security` | no advisory, no secret, the fail-closed suite passes (§24) | no advisory in the project and toolchain locks, 0 secrets, 316 fail-closed tests | pass |
| Specification | `kcode spec:check` | nothing failed | 7 checks passed, 1 warning | pass |
| Examples (§17.3) | `kcode docs:examples:run` | every example that is not illustrative runs | 18 run, 12 illustrative | pass |

The one warning of `kcode spec:check` says that DevKit 1.15.0 checks against Specification 4.11.0. Neither 4.11.1 nor
4.12.0 changed a check of that command.

## Reproduction

[CI run 52844973439](https://github.com/KaririCode-PHP/ai-knowledge/actions/runs/52844973439) ran every check above except coverage and the instruction counts,
which CI does not repeat. Coverage ran on the same revision in a container beside PostgreSQL 17 with pgvector, with PCOV for lines and Xdebug for branches, PHP 8.4.27: `kcode test --coverage`, and PHPUnit with `--path-coverage`. Xdebug 3.4.5 had one correction there, a bounds check that it lacks when a generator resumes and without which it can end the process.
The instruction counts ran in a container without network, with Valgrind 3.24.0 and PHP 8.4.29, the build of the baseline.

## Not automated

An independent reviewer decided these gates on 2026-12-30, on revision
`bff2e1eecccc7ac22371bba4146c296f1a0a9439`. The reviewer is an AI agent (Claude) that wrote
none of the changes, apart from the wording of the corrections and the one test that it asked for. Another
such agent had reviewed the library in depth before.

| Gate | Decision | What it rests on |
|---|---|---|
| G2, the content: C1–C5 of §17.1, the README rules of §17.2, and whether each document serves its kind (§17.6) | Accepted | README, CHANGELOG, SECURITY, CONTRIBUTING, AGENTS, the five decision records, the PostgreSQL guide and KC-AI-012 were read against the code. The package as Composer delivers it was installed in an empty project, where all examples of the README and steps 1 to 6 of the guide ran on PostgreSQL 17 with the results that they promise. |
| G3: a manual review for P0 issues | Accepted, no P0 | On PostgreSQL 17 a writer, an administrator and readers on reused connections worked at the same time for two tenants, in two runs on this revision and two on the one before it, and in three of them sessions were ended at random: of about 21,000 texts and 20,000 searches none came without the right, from another tenant or corpus, from an old revision or after a withdrawal. A line that breaks after the COMMIT was tried on this revision. A revocation behind running jobs and behind a process that stands still, a person without the right, odd vectors, names and records, and connections with other settings were tried on the one before, which differs in one line of code, and gave no other result. |
| G4: the declared levels have evidence | Accepted | README, SECURITY.md, composer.json and KC-AI-012 declare ARFA 1.3 level 1 and ASVS 5.0 level 2, and the levels in the map equal the text of the standard for all 253 requirements of levels 1 and 2. For V8.3.2, V8.4.1, V13.2.2, V14.2.7, V15.2.2, V15.4.2, V16.3.2 and V16.5.3, 24 controls were taken out one at a time, and the tests that the map names noticed each of them. The server gives the three roles exactly the rights of knowledge.sql and refused all 46 other statements that were tried. |

The decision covers the commits after that revision as well: they add three corrections of ADR-005 and one
test, all in the reviewer's own words, this record and the day of the release. One word came later, from the review of
`kariricode/ai-platform`: the README asks for a 64-bit PHP, because the library counts nanoseconds in an integer. Nothing else
changed.

The review before this one had asked for 13 corrections. They are made, and one of them waits for the maintainer:
[ADR-005](../adr/ADR-005-no-stable-type-yet.md), which says that no type is stable yet, is still a proposal. The README makes
the same statement to the people who use the library.

Tried, and it held: a writer, an administrator and readers that worked for two tenants at the same time on reused connections,
while the server ended sessions at random; a revocation behind running jobs, and behind a process that stands still in its
transaction; a line that breaks right after the `COMMIT`; vectors, names and records with unusual values; connections with
other settings; and 46 statements that the three roles have no right to. The roles lack 29 rights on the tables. Each was given
to its role, one at a time, and the tests now notice every one. Parts of this ran on the revision before, which differs in one
line of code.

`kariricode/database` 5.2.0 still requires Contract 2.x. An application that uses both gets a 2.x version of it today,
although this library accepts 3.0 as well.

The review ran on PHP 8.4 with PostgreSQL 17. It did not cover PHP 8.5, which the CI run above covers, nor a standby, a
replica, a connection pooler or a real embedding model. It took static analysis, the coverage and the mutation score from the
results above.
