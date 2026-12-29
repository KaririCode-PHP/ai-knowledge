# KaririCode AI Knowledge

[![CI](https://github.com/KaririCode-PHP/ai-knowledge/actions/workflows/ci.yml/badge.svg)](https://github.com/KaririCode-PHP/ai-knowledge/actions/workflows/ci.yml)
[![PHP](https://img.shields.io/badge/PHP-%5E8.4-777BB4)](composer.json)
[![License](https://img.shields.io/badge/license-MIT-green)](LICENSE)
[![Status](https://img.shields.io/badge/status-K1%20research%20draft-orange)](#limits)
[![ARFA](https://img.shields.io/badge/ARFA-1.3%20target-blue)](#conformance)
[![ASVS](https://img.shields.io/badge/ASVS-5.0%20target-blue)](SECURITY.md)
[![Spec](https://img.shields.io/badge/Spec-4.11.0%20target-blue)](https://github.com/KaririCode-PHP/specification/tree/21e853c481838ea8af80ad32eec144f4d2c2951b)

Tenant-scoped retrieval, versioned provenance and explicit citation support for the KaririCode AI ecosystem.

**Unreleased K1 research and package-preparation candidate.** The intended namespace is `KaririCode\AI\Knowledge`. The v0.3.0 design is under verification; the candidate contains internal vector and lineage primitives, but no public Knowledge retrieval API, installed storage adapter, or released Composer package.

## Contents

- [Overview](#overview)
- [Features](#features)
- [Requirements](#requirements)
- [Installation](#installation)
- [Usage](#usage)
- [Limits](#limits)
- [Architecture](#architecture)
- [Ecosystem](#ecosystem)
- [Conformance](#conformance)
- [Compatibility](#compatibility)
- [Development](#development)
- [Documentation](#documentation)
- [Security](#security)
- [Contributing](#contributing)
- [Changelog](#changelog)
- [License](#license)

## Overview

The approved design targets the following capabilities; this is not an implemented feature list:

- Document, chunk, corpus and embedding lineage.
- Mandatory authenticated tenant filtering and access rechecks.
- Separate embedding spaces and deletion/tombstone enforcement.
- Evidence and citation records distinguish structural provenance from independently verified support.

The current branch contains the PSR-4 library manifest, locked dependencies,
schemas, conformance checks, executable research and internal K1 primitives. The accepted K1 storage
and retrieval decision is [ADR-003](docs/adr/ADR-003-k1-storage-and-retrieval-domain.md).
Research has exercised real PostgreSQL and pgvector bit transfer and
authorization boundaries with synthetic data; those experiments do not
instantiate a production Knowledge adapter. The opt-in
[local inference experiment](tests/research/local-inference/README.md)
also uses separate draft Platform, MCP and Agent sources, not a published
Knowledge API.

## Features

- Internal K1 vector preparation: bounded strict JSON observation, two-stage
  binary32 quantization, canonical storage text, and original-source digest.
  See [the implementation evidence](docs/quality/K1-VECTOR-PRIMITIVE.md).
- Internal lineage checks bind the authenticated tenant, configured L2 space
  and actual source bytes to the twelve ADR-002 fields. The input to
  `ChunkLineage::verify` is a flat JSON object with those fields and
  `provenance_hash` (32 KiB maximum). A mismatch returns null. Pass original
  numeric tokens. Re-encoding decoded numbers could hide a fractional index.
  The hash does not prove authorization, source authenticity or factual support.
- Research-only authorized exact retrieval: see the
  [K1 entry gate](docs/quality/K1-ENTRY-GATE.md) for the remaining requirements.

## Requirements

- PHP ^8.4 and Composer for the locked candidate and deterministic local
  dependency examples.
- [KaririCode Specification 4.11.0](https://github.com/KaririCode-PHP/specification/tree/21e853c481838ea8af80ad32eec144f4d2c2951b), ARFA 1.3 and OWASP ASVS 5.0 as prospective admission standards.
- [KaririCode Contract](https://github.com/KaririCode-PHP/contract) 2.17.2,
  [Exception](https://github.com/KaririCode-PHP/exception/releases/tag/v3.0.1) 3.0.1 and
  [Serializer](https://github.com/KaririCode-PHP/serializer/releases/tag/v5.0.0)
  5.0.0 as selected by the current Composer lock. The published Serializer
  now supplies exact observed-number support.
- Python 3.10+ for specification fixtures only; no production dependency is introduced.

## Installation

There is no admitted release or supported Packagist installation command.
To examine the development candidate in [PR #9](https://github.com/KaririCode-PHP/ai-knowledge/pull/9),
clone its working branch and install the committed Composer lock:

```bash
git clone --branch work/ai-integration https://github.com/KaririCode-PHP/ai-knowledge.git
cd ai-knowledge
composer install --no-interaction --no-plugins --no-scripts
```

This installs the reviewed dependency set for the local research and
conformance checks. It does not provide a Knowledge retrieval API, a vector
database, a provider model, or an application service.

## Usage

### Deterministic numeric research quickstart

This example uses the **published Serializer API**, not an implemented Knowledge
type. It demonstrates the accepted K1 numeric boundary: preserve the exact
source lexeme, compare the source against the integer bound before rounding,
and observe the staged binary64-to-binary32 transfer. It makes no provider
calls, requires no database and changes no credentials.

Save the following complete program as `quickstart.php` in the candidate
repository root after Composer installation, and run
`php -d zend.assertions=1 quickstart.php`.

```php
<?php

declare(strict_types=1);

require_once 'vendor/autoload.php';

use KaririCode\Serializer\Core\CanonicalJson;
use KaririCode\Serializer\Core\StrictJsonReader;

$source = '1.0000000596046447753906250000000001';
$read = StrictJsonReader::readObserved(
    json: $source,
    maxInputBytes: 512,
    maxObservationWork: 1,
);

assert(count($read->numbers) === 1);
assert($read->numbers[0]->lexeme === $source);
assert($read->numbers[0]->compareToInteger(-18_014_398_509_481_984) >= 0);
assert($read->numbers[0]->compareToInteger(18_014_398_509_481_984) <= 0);
assert(is_float($read->value));

$bits = pack('g', $read->value);
$coordinate = unpack('gcoordinate', $bits)['coordinate'];

assert(bin2hex($bits) === '0000803f');
assert(CanonicalJson::of($coordinate) === '1');

$outOfRange = StrictJsonReader::readObserved(
    json: '18014398509481985.0',
    maxInputBytes: 512,
    maxObservationWork: 1,
);
assert($outOfRange->numbers[0]->compareToInteger(18_014_398_509_481_984) > 0);

echo bin2hex($bits), ' ', CanonicalJson::of($coordinate), PHP_EOL;
```

Expected output: `0000803f 1`. The original decimal is not replaced with
the canonical storage value. The out-of-range observation is explicitly
detected; no row is persisted. See the [quantization study](docs/quality/K1-QUANTIZATION-STUDY.md)
and [K1 entry gate](docs/quality/K1-ENTRY-GATE.md) for the measured transfer
evidence and remaining acceptance criteria.

### Schema and lineage fixtures

The [retrieval evidence](schemas/evidence.json) and [citation](schemas/citation.json) fixtures derive their digests from synthetic source data and lineage. An unverified citation cannot establish a claim, and an external document cannot grant authority. The fixture oracle checks hashes, JSON shape and documented negative cases.

```bash
python3 -m venv .venv
source .venv/bin/activate
python3 -m pip install -r tests/requirements.txt
python3 tests/validate_schemas.py
```

These commands exercise synthetic development fixtures without a provider account
or production credentials.

## Limits

- No public Knowledge retrieval API, storage adapter, vector index, ingestion
  or RAG implementation exists in the candidate. Retrieval through the opt-in
  research SQL is not a materialization API.
- The research fixtures do not establish production concurrency safety,
  tenant authorization at the actual runtime boundary, retrieval recall,
  citation support, performance admission or certified ASVS/ARFA levels.
- Source hashes establish integrity, not factual truth or causal faithfulness.
  Unverified citations remain unverified. See the [accepted lineage
  canonicalization decision](docs/adr/ADR-002-lineage-canonicalization.md).
- The published Exception 3.0.1 registry includes AIK 5900–5999.
  Package entry still requires runtime and owner-policy evidence. See [K1 entry gate](docs/quality/K1-ENTRY-GATE.md).

## Architecture

Planned runtime boundary: trusted context → tenant and ACL filter → provider-independent retrieval → source authorization recheck → evidence and citation. AI Platform owns the embedding capability; storage adapters stay outside the domain.

Existing ecosystem contracts are reused before new abstractions are proposed.
Expected validation and authorization failures are domain Results; exceptional
failures follow the official Contract exception families. No model-generated
content grants permission, and no configuration secret has a default.

## Ecosystem

- [KaririCode AI Platform](https://github.com/KaririCode-PHP/ai-platform)
- [KaririCode MCP](https://github.com/KaririCode-PHP/mcp)
- [KaririCode AI Agent](https://github.com/KaririCode-PHP/ai-agent)
- [KaririCode Framework](https://github.com/KaririCode-PHP/framework)
- [KaririCode DevKit](https://github.com/KaririCode-PHP/devkit)

The four AI components are optional. Framework and Contract do not take
mandatory dependencies on them.

## Conformance

| Standard | Status |
| --- | --- |
| Specification 4.11.0 | Current target; previous 4.9.0 manifest declaration retained pending verification; runtime admission pending |
| ARFA 1.3 | No level declared |
| ASVS 5.0 | No level declared |
| Draft fixture checks | See [local verification](docs/quality/DRAFT-VALIDATION.md) |
| Runtime quality, security and performance | NOT_RUN: there is no production runtime source |
| Signed Serializer dependency | PASS of the entry prerequisite; see [K1 entry gate](docs/quality/K1-ENTRY-GATE.md) |
| Full local engineering quality | BLOCKED by the cross-project opt-in research scripts referencing unpublished APIs and separate undeclared dependencies; see [admission plan](docs/quality/ADMISSION.md) |

See the [admission plan](docs/quality/ADMISSION.md) and [K1 package entry
record](docs/quality/K1-PACKAGE-ENTRY.md). The candidate CI pins signed DevKit
1.14.0 with Specification 4.11.0; the signed [Specification 4.10.3](https://github.com/KaririCode-PHP/specification/releases/tag/v4.10.3)
is available for the forthcoming runtime review. The retained manifest
declaration has not been promoted. Documentation and schema validation
are not runtime certification.

## Compatibility

Draft schemas may change before the first approved release. No public PHP API,
wire-format compatibility promise or release tag exists. Future compatibility
is governed by Semantic Versioning and Specification §32.

## Development

Use the signed, admitted [DevKit 1.14.0](https://github.com/KaririCode-PHP/devkit/releases/tag/v1.14.0).
Follow its consumer provenance verification and the exact pinned values in
the [CI workflow](.github/workflows/ci.yml); do not execute an unverified PHAR.
Then run the applicable draft checks locally before pushing:

```bash
composer validate --strict
composer install --no-interaction --no-plugins --no-scripts
composer audit --locked --abandoned=fail --no-plugins --no-scripts
kcode --no-docker docs:lint
kcode --no-docker secret:scan
kcode --no-docker docs:examples:run --json
composer security:preflight     # ordinary audit and secret checks, not full G6
python3 tests/validate_schemas.py
```

The [CI workflow](.github/workflows/ci.yml) verifies the draft checks on PHP
8.4 and 8.5. The [K1 package-entry record](docs/quality/K1-PACKAGE-ENTRY.md)
separates configuration checks from runtime, independent security and
release admission. Run the full `kcode quality` gate as well; its current research-script
blockers are recorded, not suppressed. Full runtime gates apply when
implementation begins.

## Documentation

- [KC-AI-012 — AI Knowledge](docs/spec/KC-AI-012.md)
- [ADR-001 — Exact search first](docs/adr/ADR-001-exact-search-first.md)
- [ADR-003 — K1 storage and retrieval domain](docs/adr/ADR-003-k1-storage-and-retrieval-domain.md)
- [K1 database boundary research](docs/quality/K1-DATABASE-BOUNDARIES.md)
- [K1 quantization study](docs/quality/K1-QUANTIZATION-STUDY.md)
- [Negative cases](tests/negative-cases.md)
- [Traceability](tests/traceability.csv)
- [Synthetic source fixture](tests/fixtures/source.txt)
- [Portfolio index](https://github.com/KaririCode-PHP/ai-platform/blob/main/docs/architecture/PORTFOLIO.md)
- [Admission plan](docs/quality/ADMISSION.md)
- [Local draft validation](docs/quality/DRAFT-VALIDATION.md)

## Security

Report vulnerabilities privately as described in [SECURITY.md](SECURITY.md).
No runtime ASVS claim is made.

## Contributing

Follow [AGENTS.md](AGENTS.md), the KaririCode Specification and Conventional
Commits. Open a focused pull request with evidence; do not bypass gates or
claim results that were not executed.

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## License

[MIT](LICENSE).
