#!/usr/bin/env python3
"""Check the two JSON schemas and the two example records without the library.

The records are computed here a second time, in another language, from the text and the fields that they describe. The
PHP tests compare the library with the same files. So a reader of a record needs nothing but the schema, SHA-256 and
canonical JSON.
"""

from __future__ import annotations

import hashlib
import json
from datetime import datetime
from pathlib import Path

from jsonschema import Draft202012Validator, FormatChecker
from jsonschema.exceptions import ValidationError

ROOT = Path(__file__).resolve().parents[1]
FORMATS = FormatChecker()


@FORMATS.checks("date-time", raises=ValueError)
def is_a_real_time(value: object) -> bool:
    """jsonschema checks this format only where one more package is installed."""
    return not isinstance(value, str) or datetime.fromisoformat(value.replace("Z", "+00:00")) is not None


def canonical(value: object) -> str:
    """RFC 8785 for what the records hold: ASCII names, texts, integers, booleans and null."""
    return json.dumps(value, ensure_ascii=False, sort_keys=True, separators=(",", ":"))


def sha256(text: bytes | str) -> str:
    return hashlib.sha256(text if isinstance(text, bytes) else text.encode("utf-8")).hexdigest()


def expected_records() -> dict[str, dict[str, object]]:
    lineage: dict[str, object] = {
        "tenant_id": "acme",
        "source_ref": "erp://invoices/42/cópia",
        "source_revision": "7",
        "corpus_id": "invoices",
        "corpus_revision": "2026-12",
        "document_id": "invoice-42",
        "chunk_id": "body",
        "chunk_index": 4,
        "content_digest": sha256((ROOT / "tests/fixtures/source.txt").read_bytes()),
        "embedding_model": "bge-m3",
        "embedding_revision": "2024-07",
        "embedding_dimensions": 1024,
    }
    provenance = "sha256:" + sha256(canonical(lineage))
    identity = sha256(canonical(["acme", "question-1", provenance]))
    shared = dict(lineage, evidence_id="ev_" + identity, invocation_id="question-1")

    return {
        "evidence": dict(
            shared,
            provenance_hash=provenance,
            trust_level="untrusted",
            retrieval_scope="read:invoices",
            captured_at="2026-12-29T12:00:00Z",
        ),
        "citation": dict(
            shared,
            citation_id="cit_" + identity,
            support_status="unverified",
            verification_method="none",
            verification_ref=None,
            faithfulness_caveat=True,
        ),
    }


# What a schema has to refuse, for each of the two records and for one of them.
REFUSED_BY_BOTH: dict[str, dict[str, object]] = {
    "a text as the index": {"chunk_index": "4"},
    "a negative index": {"chunk_index": -1},
    "an index above 2^53 - 1": {"chunk_index": 2**53},
    "half a dimension": {"embedding_dimensions": 1.5},
    "no dimension": {"embedding_dimensions": 0},
    "too many dimensions": {"embedding_dimensions": 16_001},
    "a short digest": {"content_digest": "0123456789abcdef"},
    "no source revision": {"source_revision": None},
    "an unknown member": {"score": 0.9},
}
REFUSED: dict[str, dict[str, dict[str, object]]] = {
    "evidence": {
        "a hash without its algorithm": {"provenance_hash": "0" * 64},
        "a trusted text": {"trust_level": "trusted"},
        "a day that does not exist": {"captured_at": "2026-02-30T12:00:00Z"},
        "a time without a zone": {"captured_at": "2026-12-29T12:00:00"},
    },
    "citation": {
        "a verified claim": {"support_status": "verified"},
        "a method": {"verification_method": "llm_judge"},
        "a review": {"verification_ref": "review-1"},
        "no caveat": {"faithfulness_caveat": False},
    },
}


def main() -> None:
    for name, expected in expected_records().items():
        schema = json.loads((ROOT / f"schemas/{name}.json").read_text(encoding="utf-8"))
        Draft202012Validator.check_schema(schema)
        validator = Draft202012Validator(schema, format_checker=FORMATS)

        record = (ROOT / f"tests/fixtures/{name}.example.json").read_text(encoding="utf-8")
        if record != canonical(expected) + "\n":
            raise SystemExit(f"FAIL {name}: the example is not {canonical(expected)}")
        validator.validate(expected)

        for label, change in (REFUSED_BY_BOTH | REFUSED[name]).items():
            try:
                validator.validate(dict(expected, **change))
            except ValidationError:
                continue
            raise SystemExit(f"FAIL {name}: the schema accepts {label}")
        for member in expected:
            if validator.is_valid({key: value for key, value in expected.items() if key != member}):
                raise SystemExit(f"FAIL {name}: the schema accepts a record without {member}")
        print(f"PASS {name}: the example, {len(REFUSED_BY_BOTH) + len(REFUSED[name])} wrong records, {len(expected)} missing members")


if __name__ == "__main__":
    main()
