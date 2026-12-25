#!/usr/bin/env python3
"""Validate draft JSON contracts and synthetic fixtures; never claim runtime admission."""

from __future__ import annotations

import csv
import hashlib
import json
from decimal import Decimal, InvalidOperation
from math import isfinite
import re
from datetime import datetime
from pathlib import Path

from jsonschema import Draft202012Validator, FormatChecker
from jsonschema.exceptions import ValidationError

ROOT = Path(__file__).resolve().parents[1]
LINEAGE_FIELDS = (
    "tenant_id",
    "source_ref",
    "source_revision",
    "corpus_id",
    "corpus_revision",
    "document_id",
    "chunk_id",
    "chunk_index",
    "content_digest",
    "embedding_model",
    "embedding_revision",
    "embedding_dimensions",
)


def unique_object(pairs: list[tuple[str, object]]) -> dict[str, object]:
    result: dict[str, object] = {}
    for key, value in pairs:
        if key in result:
            raise ValueError(f"Duplicate JSON key: {key}")
        result[key] = value
    return result


def reject_constant(value: str) -> None:
    raise ValueError(f"Invalid JSON numeric constant: {value}")


def finite_number(value: str) -> int | Decimal:
    # Preserve decimal precision through the schema checks. Binary floating-point
    # rounding can otherwise turn an out-of-range score or fraction into a valid
    # endpoint or integer. Retain the existing finite-representation range guard.
    try:
        number = Decimal(value)
    except InvalidOperation as error:
        raise ValueError("JSON number outside supported decimal representation") from error
    if not isfinite(float(number)):
        raise ValueError("JSON number outside supported finite representation")
    # Draft 2020-12 treats exact integral numbers (including 3.0 and 3e0) as
    # integers. jsonschema does not recognize an integral Decimal as an integer.
    return int(number) if number == number.to_integral_value() else number


def require_utf8_strings(payload: object) -> None:
    """Reject decoded UTF-16 surrogates before canonical UTF-8 serialization."""
    pending = [payload]
    while pending:
        value = pending.pop()
        if isinstance(value, str):
            try:
                value.encode("utf-8")
            except UnicodeEncodeError as error:
                raise ValueError("JSON string contains a non-scalar Unicode code point") from error
        elif isinstance(value, dict):
            pending.extend(value.keys())
            pending.extend(value.values())
        elif isinstance(value, list):
            pending.extend(value)


def strict_json(raw: str) -> object:
    payload = json.loads(
        raw, object_pairs_hook=unique_object, parse_constant=reject_constant, parse_float=finite_number
    )
    require_utf8_strings(payload)
    return payload


def date_time_checker() -> FormatChecker:
    """Require calendar-valid timestamps with an explicit RFC 3339 offset."""
    checker = FormatChecker()

    @checker.checks("date-time", raises=ValueError)
    def calendar_date_time(value: object) -> bool:
        if not isinstance(value, str):
            return True  # the schema independently checks the type
        if re.fullmatch(
            r"[0-9]{4}-[0-9]{2}-[0-9]{2}[Tt][0-9]{2}:[0-9]{2}:[0-9]{2}"
            r"(?:\.[0-9]+)?(?:[Zz]|[+-](?:[01][0-9]|2[0-3]):[0-5][0-9])",
            value,
        ) is None:
            return False
        # The fixture contract intentionally uses representable PHP/Python calendar
        # timestamps, not leap-second instants. Never silently skip format checking.
        parsed = datetime.fromisoformat(value.upper().replace("Z", "+00:00"))
        return parsed.tzinfo is not None

    return checker


def load(relative_path: str) -> object:
    return strict_json((ROOT / relative_path).read_text(encoding="utf-8"))


def fail_shape(
    label: str, validator: Draft202012Validator, payload: dict[str, object]
) -> None:
    try:
        validator.validate(payload)
    except ValidationError:
        print(f"PASS {label}")
        return
    raise SystemExit(f"FAIL {label}: malformed shape accepted")


def fail_parse(label: str, raw: str) -> None:
    try:
        strict_json(raw)
    except ValueError:
        print(f"PASS {label}")
        return
    raise SystemExit(f"FAIL {label}: malformed JSON accepted")


def require(condition: bool, label: str) -> None:
    if not condition:
        raise SystemExit(f"FAIL {label}")
    print(f"PASS {label}")


def main() -> None:
    validators = {}
    fixtures = {}
    for name in ("evidence", "citation"):
        schema = load(f"schemas/{name}.json")
        Draft202012Validator.check_schema(schema)
        validator = Draft202012Validator(schema, format_checker=date_time_checker())
        fixture = load(f"tests/fixtures/{name}.example.json")
        validator.validate(fixture)
        validators[name] = validator
        fixtures[name] = fixture
        print(f"PASS {name} schema and positive fixture")

    evidence = fixtures["evidence"]
    citation = fixtures["citation"]
    require(
        evidence["evidence_id"] == citation["evidence_id"]
        and evidence["invocation_id"] == citation["invocation_id"]
        and all(evidence[field] == citation[field] for field in LINEAGE_FIELDS),
        "synthetic fixture lineage consistency",
    )
    source_bytes = (ROOT / "tests/fixtures/source.txt").read_bytes()
    require(
        evidence["content_digest"] == hashlib.sha256(source_bytes).hexdigest(),
        "synthetic source digest",
    )
    envelope = json.dumps(
        {field: evidence[field] for field in LINEAGE_FIELDS},
        ensure_ascii=False,
        sort_keys=True,
        separators=(",", ":"),
    ).encode("utf-8")
    require(
        evidence["provenance_hash"] == "sha256:" + hashlib.sha256(envelope).hexdigest(),
        "synthetic fixture provenance digest",
    )

    for name, fixture, validator in (
        ("evidence", evidence, validators["evidence"]),
        ("citation", citation, validators["citation"]),
    ):
        fail_shape(f"NEG-08-K1 {name} numeric string", validator, dict(fixture, chunk_index="15"))
        fail_shape(f"NEG-08-K1 {name} fractional dimensions", validator, dict(fixture, embedding_dimensions=1.5))
        fail_shape(f"NEG-08-K1 {name} zero dimensions", validator, dict(fixture, embedding_dimensions=0))
        fail_shape(f"KNOW-NEG-01 {name} missing revision", validator, {key: value for key, value in fixture.items() if key != "source_revision"})
        fail_shape(f"KNOW-NEG-01 {name} null revision", validator, dict(fixture, source_revision=None))
        fail_shape(f"KNOW-NEG-01 {name} malformed content digest", validator, dict(fixture, content_digest="0123456789abcdef"))
        fail_shape(f"strict {name} unknown property", validator, dict(fixture, extra_field=True))

    fail_shape("KNOW-NEG-01 malformed provenance digest", validators["evidence"], dict(evidence, provenance_hash="sha256:9f86d081884c7d659a2feaa0c55ad015"))
    fail_shape("strict evidence invalid timestamp", validators["evidence"], dict(evidence, captured_at="2026-99-99"))
    fail_shape("strict evidence invalid offset", validators["evidence"], dict(evidence, captured_at="2026-12-22T10:15:01+01:99"))
    fail_shape("KNOW-NEG-02 trusted content", validators["evidence"], dict(evidence, trust_level="trusted"))

    citation_validator = validators["citation"]
    fail_shape("KNOW-NEG-03 no verification method", citation_validator, dict(citation, support_status="verified"))
    fail_shape("KNOW-NEG-03 null review reference", citation_validator, dict(citation, support_status="verified", verification_method="human"))
    verified_shape = dict(
        citation,
        support_status="verified",
        verification_method="nli",
        verification_ref="synthetic-review-ref",
        faithfulness_caveat=True,
    )
    citation_validator.validate(verified_shape)
    print("PASS structurally valid synthetic review reference (no review performed)")
    fail_shape("KNOW-NEG-03 absent review reference", citation_validator, {key: value for key, value in verified_shape.items() if key != "verification_ref"})
    fail_shape("KNOW-NEG-04 absent caveat", citation_validator, {key: value for key, value in verified_shape.items() if key != "faithfulness_caveat"})
    fail_shape("KNOW-NEG-04 false caveat", citation_validator, dict(verified_shape, faithfulness_caveat=False))
    fail_shape("strict citation score above one", citation_validator, dict(citation, score=1.1))

    # Serialize a synthetic mutation, then insert the exact JSON number token.
    # Using a Python float here would erase the defect before strict_json sees it.
    for name, field, token in (
        ("citation", "score", "1.0000000000000001"),
        ("citation", "score", "-1e-999"),
        ("evidence", "chunk_index", "1e-999"),
        ("evidence", "embedding_dimensions", "3.0000000000000001"),
        ("citation", "embedding_dimensions", "2.9999999999999999"),
    ):
        raw = (ROOT / f"tests/fixtures/{name}.example.json").read_text(encoding="utf-8")
        mutation = dict(json.loads(raw), **{field: "__numeric_token__"})
        payload = strict_json(json.dumps(mutation).replace('"__numeric_token__"', token))
        fail_shape(f"KNOW-NEG-05 {name} {field} exact {token}", validators[name], payload)

    for token in ("3.0", "3e0"):
        raw = (ROOT / "tests/fixtures/evidence.example.json").read_text(encoding="utf-8")
        mutation = dict(json.loads(raw), embedding_dimensions="__numeric_token__")
        payload = strict_json(json.dumps(mutation).replace('"__numeric_token__"', token))
        validators["evidence"].validate(payload)
        print(f"PASS exact integral JSON number {token}")

    # Unicode scalar values must survive canonical UTF-8 serialization without
    # substitution. The parser must reject malformed escapes before schema checks.
    for label, raw in (
        ("lone high surrogate", r'{"tenant_id":"\uD800"}'),
        ("lone low surrogate", r'{"source_ref":"\uDC00"}'),
        ("reversed surrogate pair", r'{"tenant_id":"\uDC00\uD800"}'),
        ("surrogate in key", r'{"\uD800":"value"}'),
        ("surrogate in array", r'{"nested":[{"items":["\uDBFF"]}]}'),
        ("top-level surrogate", r'"\uDFFF"'),
    ):
        fail_parse(f"KNOW-NEG-11 {label}", raw)

    for name in ("evidence", "citation"):
        raw = (ROOT / f"tests/fixtures/{name}.example.json").read_text(encoding="utf-8")
        # Preserve the original JSON source; do not round scores via serialization.
        parsed = json.loads(raw)
        for field in ("tenant_id", "source_ref", "source_revision", "document_id", "chunk_id", "embedding_model"):
            invalid = dict(parsed, **{field: "\ud800"})
            fail_parse(f"KNOW-NEG-11 {name} {field}", json.dumps(invalid))

        unicode_payload = dict(parsed, source_ref="doc://tenant_alpha/policies/ação-😀")
        literal = strict_json(json.dumps(unicode_payload, ensure_ascii=False))
        escaped = strict_json(json.dumps(unicode_payload, ensure_ascii=True))
        require(literal == escaped, f"KNOW-NEG-11 {name} paired escapes and UTF-8 agree")
        validators[name].validate(literal)
        require(literal["source_ref"].encode("utf-8") == escaped["source_ref"].encode("utf-8"),
                f"KNOW-NEG-11 {name} scalar bytes agree")

    fail_parse("KNOW-NEG-05 duplicate tenant", '{"tenant_id":"tenant_a","tenant_id":"tenant_b"}')
    for token in ("NaN", "Infinity", "-Infinity", "1e999"):
        fail_parse(f"KNOW-NEG-05 {token}", '{"score":' + token + '}')

    with (ROOT / "tests/traceability.csv").open(encoding="utf-8", newline="") as trace:
        entries = list(csv.DictReader(trace))
    require(
        len(entries) == len({entry["test"] for entry in entries})
        and all(
            entry["status"] in {"NOT_RUN", "SCHEMA_TEST"}
            and entry["oracle"]
            and entry["requirement"].startswith("KC-AI-012-R")
            for entry in entries
        ), "traceability consistency"
    )
    require(
        all(
            any(
                entry["requirement"] == f"KC-AI-012-R{number:02d}"
                and entry["status"] == "NOT_RUN"
                for entry in entries
            )
            for number in range(1, 6)
        ), "runtime requirements remain NOT_RUN"
    )
    print("PASS specification checks; runtime and independent admission NOT_RUN")


if __name__ == "__main__":
    main()
