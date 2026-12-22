# Research decisions and acceptance boundaries

Status: normative draft supplement; runtime admission remains NOT_RUN.

## Retrieval and attribution

Tenant isolation is mandatory; recall optimization is not an authorization mechanism. Use an exact authorized search as the reference oracle. Evaluate approximate retrieval by tenant cardinality and filter selectivity. Iterative HNSW scans, partial indexes and oversampling are adapter choices, not universal guarantees. Never relax ACLs to fill a result limit. Return explicit incompleteness when a scan budget is exhausted.

Separate structural linkage, integrity, semantic support and generation faithfulness. A verifier may establish support but cannot infer causal use of a source from entailment alone. Keep faithfulness unknown unless an independently justified method establishes it. Report citation precision and recall separately; do not treat an LLM judge as ground truth.

## Acceptance

Benchmark exact versus approximate recall at k, p95 latency, memory and returned count under representative selectivity (including 5% and 10%). Require zero unauthorized materializations across cache, reranking, deletion and revocation races. Include unsupported, partially supported and contradicted claims; report verifier disagreement and dataset provenance. Set performance thresholds only after a reproducible baseline.

## Sources

- [ALCE](https://aclanthology.org/2023.emnlp-main.398/)
- [Correctness is not Faithfulness in RAG Attributions](https://arxiv.org/abs/2412.18004)
- [pgvector](https://github.com/pgvector/pgvector)

Research findings motivate tests; they do not certify this implementation.
