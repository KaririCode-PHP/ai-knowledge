# Security Policy

This repository contains proposed design and verification material, not a released
runtime implementation. Report weaknesses in the official specifications privately
through [GitHub security advisories](https://github.com/KaririCode-PHP/ai-knowledge/security/advisories/new)
or [security@kariricode.org](mailto:security@kariricode.org).
Do not submit credentials, customer information, or production dumps.

Application teams are responsible for their integration and operations. This
policy is not an additional warranty, a service-level commitment, incident
response for third-party systems, or permission to test any system. It does
not change the applicable license or legal obligations.

No runtime version is supported yet. No ASVS level is declared; a draft schema
is not certification. Runtime releases require independent evidence, the
official security gate and the release-admission process.

## K1 proposed threat model

K1 assumes an authenticated control plane and untrusted document/model inputs.
A dedicated PostgreSQL role without ownership or RLS bypass, explicit scoped
queries, transaction-local context, and authorization at the materialization
boundary are independent planned controls. A pooled connection must not retain
tenant context across invocations. Revocation and tombstones require concurrent
tests at the declared authorization linearization point. Unknown authority,
non-finite distances, incompatible spaces and exhausted budgets fail closed
or produce explicitly incomplete results without relaxing access.
See the [entry gate and adversarial tests](docs/quality/K1-ENTRY-GATE.md).
All runtime controls remain NOT_RUN.
