# KaririCode AI Knowledge

[![CI](https://github.com/KaririCode-PHP/ai-knowledge/actions/workflows/ci.yml/badge.svg)](https://github.com/KaririCode-PHP/ai-knowledge/actions/workflows/ci.yml)
[![PHP](https://img.shields.io/badge/PHP-%5E8.4-777BB4)](composer.json)
[![License](https://img.shields.io/badge/license-MIT-green)](LICENSE)
[![Status](https://img.shields.io/badge/status-specification%20draft-orange)](#limits)
[![ARFA](https://img.shields.io/badge/ARFA-1.3%20target-blue)](#conformance)
[![ASVS](https://img.shields.io/badge/ASVS-5.0%20target-blue)](SECURITY.md)
[![Spec](https://img.shields.io/badge/Spec-4.10.0%20target-blue)](https://github.com/KaririCode-PHP/specification/tree/2e04f0f1a913da6c5cb54253953eaa80fae3eb3e)

Tenant-scoped retrieval, versioned provenance and explicit citation support for the KaririCode AI ecosystem.

**Specification draft v0.3.0.** Intended namespace: `KaririCode\AI\Knowledge`. No PHP API or Composer package has been released.

## Contents

- [Overview](#overview)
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

The proposed component defines the following capabilities:

- Document, chunk, corpus and embedding lineage.
- Mandatory authenticated tenant filtering and access rechecks.
- Separate embedding spaces and deletion/tombstone enforcement.
- Evidence and citation records distinguish structural provenance from independently verified support.

## Requirements

- PHP ^8.4 for the planned implementation and local DevKit checks.
- [KaririCode Specification 4.10.0](https://github.com/KaririCode-PHP/specification/tree/2e04f0f1a913da6c5cb54253953eaa80fae3eb3e), ARFA 1.3 and OWASP ASVS 5.0 as prospective admission standards.
- [KaririCode Contract](https://github.com/KaririCode-PHP/contract) for applicable shared abstractions.
- Python 3.10+ for specification fixtures only; no production dependency is introduced.

## Installation

This repository holds design artifacts. It is not published on Packagist, and
there is no runtime installation command yet. To examine the draft:

```bash
git clone https://github.com/KaririCode-PHP/ai-knowledge.git
cd ai-knowledge
```

The K1 package preparation defines the intended PSR-4 namespace and locks
the reviewed KaririCode dependencies. It contains no runtime implementation
and is not available as a released package.

## Usage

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

No storage adapter, vector index, RAG implementation or retrieval quality benchmark exists. Source hashes establish integrity, not truth, and the fixture serialization is not a production interoperability decision. See the
[accepted lineage canonicalization decision](docs/adr/ADR-002-lineage-canonicalization.md). This is not a certified implementation.

## Architecture

Trusted context → tenant and ACL filter → provider-independent retrieval → source authorization recheck → evidence and citation. AI Platform owns the embedding capability; storage adapters stay outside the domain.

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
| Specification 4.10.0 | Current target; previous 4.9.0 manifest declaration retained pending verification; runtime admission pending |
| ARFA 1.3 | No level declared |
| ASVS 5.0 | No level declared |
| Draft fixture checks | See [local verification](docs/quality/DRAFT-VALIDATION.md) |
| Runtime quality, security and performance | NOT_RUN |

See the [admission plan](docs/quality/ADMISSION.md). Documentation and schema
validation are not runtime certification.

## Compatibility

Draft schemas may change before the first approved release. No public PHP API,
wire-format compatibility promise or release tag exists. Future compatibility
is governed by Semantic Versioning and Specification §32.

## Development

Use the verified official DevKit and Composer, then run the same draft checks
locally before pushing:

```bash
composer validate --strict
composer install --no-interaction --no-plugins --no-scripts
composer audit --locked --abandoned=fail --no-plugins --no-scripts
kcode --no-docker docs:lint
kcode --no-docker secret:scan
kcode --no-docker docs:examples:run --json
kcode --no-docker security
python3 tests/validate_schemas.py
```

The [CI workflow](.github/workflows/ci.yml) verifies the draft checks on PHP
8.4 and 8.5. The [K1 package-entry record](docs/quality/K1-PACKAGE-ENTRY.md)
separates configuration checks from runtime, independent security and
release admission. Full runtime gates apply when implementation begins.

## Documentation

- [KC-AI-012 — AI Knowledge](docs/spec/KC-AI-012.md)
- [ADR-001 — Exact search first](docs/adr/ADR-001-exact-search-first.md)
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
