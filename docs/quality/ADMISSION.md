# Admission plan

Development review target: Specification 4.11.0 (§§8, 17, 19, 24, 29–32),
ARFA 1.3 and OWASP ASVS 5.0. The previous manifest declaration remains 4.9.0
pending verification of the newer target. This is a plan, not a release quality
record. E-097 governs the separate portal scope, not this PHP component. E-098
permits an explicitly selected, admitted OpenGrep backend; this change supplies
no owner G6 policy, does not select a scanner or relax the existing gates.

| Gate | Required runtime outcome | Current scope |
| --- | --- | --- |
| Documentation | Complete spec, coherent contracts, valid examples and links | Draft artifacts can be checked |
| Quality | PHPUnit, coverage floors, PHPStan max, Psalm 1, PER-CS 3.0, complexity, conformance | Partial — full PHPStan passes locally with the isolated consumer |
| Mutation | Domain MSI and covered MSI at least 80% | Partial — vector and lineage primitives only; full K1 NOT_RUN |
| Performance | Algorithmic audit; measured lanes when required, reproducible benchmark | Partial — algorithmic audit of vector primitive only |
| Security | Official security scan and secret scan; applicable ASVS evidence | Runtime security NOT_RUN; document secret scan separately |
| Architecture | ARFA level reviewer and behavioral evidence, fail-closed admission | NOT_RUN; level not declared |
| Supply chain | Pinned tools/locks; verified PHAR; read-only CI; SHA-pinned actions; dependency audit, SBOM, admitted artifact provenance and signed tag | Draft CI verifies tool provenance and the package lock. Release admission remains NOT_RUN |

## Development CI provenance

The development workflow verifies the admitted DevKit 1.15.0 PHAR before
executing it: the versioned signed tag object, exact source commit, PHAR and
bundle digests, and the build attestation restricted to the official DevKit
main-branch CI workflow and GitHub-hosted runners. It uses a GitHub CLI 2.108.0
Linux amd64 archive pinned to the SHA-256 published in the official release
asset metadata, not an ambient verifier. The archive digest is the reviewed
bootstrap trust input, not a separate affirmation of CLI artifact attestation.
The [official DevKit release documentation](https://github.com/KaririCode-PHP/devkit/blob/bc3bd674e5ec4aa685ead489cbe4174bf8d12015/docs/RELEASES.md)
explains the consumer verification process. Runtime and DevKit dependency
locks and the existing development gates remain unchanged.

The pinned development toolchain targets Specification 4.11.0. The development
workflow verifies the exact published tag, source commit and PHAR and
attestation bundle digests. This strengthens engineering-tool provenance only.
It neither admits the component nor declares an ARFA/ASVS level, supplies the
independent G6 owner policy, or upgrades the retained 4.9.0 verification
declaration. The version warning remains explicit until verification is
completed.

The conformance test checks the CI bootstrap structure only. It is not a
runtime test or evidence of K1 adapter admission. The provenance-only change did not suppress the full `kcode quality` gate.
The 2026-12-27 signed Serializer 4.0.0 dependency refresh closes the missing
`StrictJsonReader::readObserved()` prerequisite and corrects the numeric
research harness static findings. On 2026-12-29, the [isolated consumer](../../tests/research/local-inference/README.md)
resolved the 254 PHPStan diagnostics in the probe without suppressions,
analysis-path changes or runtime dependencies. After setup the unmodified
root analysis command passed locally on PHP 8.4.29. At `22f9785` the unit and
conformance suites passed (25 tests, 111 assertions), and Infection detected
154 of 162 mutants with no uncovered or excluded mutations. This scope does
not establish full admission. See [K1 entry gate](K1-ENTRY-GATE.md).

Before admitting the runtime, configure the component's Composer manifest, root
tool configurations, committed lockfiles and actual DevKit scripts per §31.
For release, record individual check commands, budgets, measured values and
raw evidence in `docs/quality/QD-V490-COMPLIANCE.md`, including manual G2/G3
review. Use official commands discovered from the pinned DevKit, not invented
aliases. No gate, baseline or threshold may be relaxed to manufacture a pass.
