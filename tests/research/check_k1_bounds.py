"""Diagnostic only: compare shape, official Serializer and proposed K1 limits."""
import json
from pathlib import Path
import subprocess
import sys

from jsonschema import Draft202012Validator

root = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(root / "tests"))
from validate_schemas import LINEAGE_FIELDS, strict_json

php, autoload = sys.argv[1:]
evidence = strict_json((root / "tests/fixtures/evidence.example.json").read_text())
schema = Draft202012Validator(strict_json((root / "schemas/evidence.json").read_text()))
cases = [
    ("chunk_index", 0),
    ("chunk_index", 2**53 - 1),
    ("chunk_index", 2**53),
    ("chunk_index", 2**53 + 1),
    ("embedding_dimensions", 1),
    ("embedding_dimensions", 16000),
    ("embedding_dimensions", 16001),
]
records = [dict(evidence, **{field: value}) for field, value in cases]
for record in records:
    schema.validate(record)
inputs = [{field: record[field] for field in LINEAGE_FIELDS} for record in records]
result = subprocess.run(
    [php, str(root / "tests/research/canonical-serializer.php"), autoload],
    input="".join(json.dumps(record, separators=(",", ":")) + "\n" for record in inputs),
    text=True,
    capture_output=True,
    check=True,
)
assert not result.stderr, result.stderr
outcomes = [json.loads(line)["accepted"] for line in result.stdout.splitlines()]
assert outcomes == [True, True, True, False, True, True, True]
storage = [
    0 <= record["chunk_index"] <= 2**53 - 1
    and 1 <= record["embedding_dimensions"] <= 16000
    for record in inputs
]
assert storage == [True, True, False, False, True, True, False]
for (field, value), canonical, admitted in zip(cases, outcomes, storage, strict=True):
    print(f"{field}={value}: shape=PASS, canonical={canonical}, proposed_storage={admitted}")
print("PASS 7 cases; proposed storage contract diagnostic, not runtime admission")
