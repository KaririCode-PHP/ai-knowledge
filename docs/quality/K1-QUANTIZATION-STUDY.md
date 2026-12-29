# K1 explicit quantization diagnostic

Date: 2026-12-25. Scope: the accepted ADR-003 numeric transfer rule, not
runtime admission. Governing requirements: KC-AI-012-R01 and R03, including
K1-01, K1-06 and K1-07. Source provenance and the stored coordinate are
distinct representations.

## Observed results

Serializer main revision
`785c2a01d157df4b8453a850ebc91971fcbb9939` (not a signed release) exposes
the observed-number API. A separate research harness exercises exact decimal
limits before floating-point conversion: 1,984 cases, 440 accepted and
1,544 rejected, identical in PHP 8.4.29 and 8.5.14. Seven deliberate changes
to the harness were detected. This is not a complete adapter test.

The transfer diagnostic generates deterministic midpoint, neighboring and
zero inputs, validates source bounds using that same API, then explicitly
quantizes the PHP binary64 value to binary32. The canonical text is generated
from the quantized value using Serializer, with signed zero normalized for
storage. The two PHP versions produced identical transfer rows; native C
`strtof` matched all 2,004 patterns.

Actual PostgreSQL 17.12 (Debian 17.12-0+deb13u1) and pgvector 1.0.0
(source revision `5ffa949c3f286ec8fe3b37ec4c17dd24d2522afc`) were run in a
disposable single-user database:

| Diagnostic | Observed result |
| --- | --- |
| Stored coordinates via vector_send | 2,004 compared; zero mismatches |
| Decimal midpoint neighbor | Direct bits 3f800001; staged bits 3f800000 |
| Deliberately corrupted expected bits | Exactly one mismatch |

The decimal token `1.0000000596046447753906250000000001` is above the exact
binary32 midpoint. Its correctly rounded binary64 value equals the midpoint.
The second round chooses the even binary32 significand, so direct binary32
rounding and staged rounding differ. Neither path is necessarily a parser
defect. ADR-003 selects the second path, explicitly; the source token remains
unchanged for provenance.

Transfer rows SHA-256:
`8aee5895e1241fdfa763a3b5552307eb280b2f606e23b97909d9b8b272cb1d49`.
Raw single-user output SHA-256:
`b7f7fc7e7b0452b183b229f2696d21d1526b02347d5ae1349c0decba6f408b04`.
These identify the observed diagnostic artifacts, not runtime release evidence.

## Reproduction

Use the pinned Serializer source and its autoloader, PHP 8.4 and 8.5 built
for the intended IEEE rounding environment, C17 compiler, and the verified
version-pinned PostgreSQL/pgvector installations above. Use a fresh disposable
database, never a production database. Python is used only to generate exact
decimal midpoint fixtures and check PostgreSQL's single-user diagnostic
output independently of PHP.

The scripts left the repository after
[this commit](https://github.com/KaririCode-PHP/ai-knowledge/blob/ee757a8f576b1deafc65774a073acead5e685b91/tests/research). From a checkout of it:

```bash
python3 tests/research/generate-k1-transfer.py /tmp/k1-transfer-input.txt
/path/to/php84 tests/research/k1-quantization.php /path/to/vendor/autoload.php < /tmp/k1-transfer-input.txt > /tmp/k1-transfer84.tsv
/path/to/php85 tests/research/k1-quantization.php /path/to/vendor/autoload.php < /tmp/k1-transfer-input.txt > /tmp/k1-transfer85.tsv
cmp /tmp/k1-transfer84.tsv /tmp/k1-transfer85.tsv
cc -std=c17 -O2 -fno-fast-math -Wall -Wextra -Werror tests/research/k1-transfer.c -o /tmp/k1-transfer
/tmp/k1-transfer < /tmp/k1-transfer84.tsv
python3 tests/research/check-pgvector-transfer.py generate /tmp/k1-transfer84.tsv > /tmp/k1-transfer.sql
```

Initialize a separate empty PostgreSQL cluster using its matching initdb and
run the generated SQL through its single-user backend, with pgvector
installed in that PostgreSQL distribution. Capture stdout and stderr to
`/tmp/k1-transfer.log`. The generated SQL creates the extension, inserts
synthetic coordinates and intentionally changes one expected bit pattern.
Verify the captured output (normal, non-optimized Python execution):

```bash
python3 tests/research/check-pgvector-transfer.py verify /tmp/k1-transfer.log
```

The verifier checks the pinned single-user backend banner and version row,
ordered column metadata and values, row boundaries, and terminal output.
It rejects extraneous rows and incomplete captures. A structurally complete
transcript is not proof of origin or an independently verified runtime.
The verifier is tied to the observed PostgreSQL package and extension
versions. A different build or protocol requires a separate observed record,
not relabeling the old one. The production test must fail closed on any
stored representation mismatch. This script is a research oracle, not
production code or a source of authority.

## Remaining boundaries

- The signed Serializer 4.0.0 dependency is now locked. PHP 8.4.29
  reproduction of all 2,004 transfer rows and independent C comparison
  passed with the identical previously recorded digest. PHP 8.5 rerun
  remains pending. The signed registry-bearing Exception prerequisite
  remains open.
- Full range, score, ordering and dimension tests on the actual adapter,
  ordinary authenticated sessions with independent tenant/RLS controls,
  transaction reuse, concurrent revocation, tombstones and scan budgets are
  NOT_RUN in this diagnostic. Single-user PostgreSQL proves neither RLS nor
  role isolation.
- Applicable DevKit security, quality, ARFA, ASVS, performance and candidate
  CI gates remain required before runtime admission. No runtime level or
  production readiness is claimed.
