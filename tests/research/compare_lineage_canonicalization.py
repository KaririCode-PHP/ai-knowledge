"""Diagnostic only: compare current draft lineage serialization to actual common owner."""
import hashlib
import json
import pathlib
import subprocess
import sys

from jsonschema import Draft202012Validator

draft, php, driver, autoload = sys.argv[1:]
root = pathlib.Path(draft)
sys.path.insert(0, draft + "/tests")
from validate_schemas import strict_json, LINEAGE_FIELDS

evidence = strict_json((root / "tests/fixtures/evidence.example.json").read_text())
schema = strict_json((root / "schemas/evidence.json").read_text())
validator = Draft202012Validator(schema)
variants = [
    ("baseline", {}),
    ("supplementary", {"source_ref": "doc://t/ação-😀"}),
    ("combining", {"source_ref": "doc://t/a\u0301"}),
    ("line-terminators", {"source_ref": "doc://t/a\u2028b\u2029"}),
    ("escaped", {"source_ref": 'doc://t/"x"\\\n'}),
    ("safe-max", {"chunk_index": 9007199254740991}),
    ("exact-nearby", {"chunk_index": 9007199254740994}),
    ("inexact-int", {"chunk_index": 9007199254740993}),
    ("canonical-large", {"chunk_index": 1152921504606847000}),
    ("large-noncanonical", {"chunk_index": 1152921504606846976}),
    ("exponent-threshold-below", {"chunk_index": 10**20}),
    ("exponent-threshold", {"chunk_index": 10**21}),
    ("overflow", {"chunk_index": 10**309}),
]
rows = []
inputs = []
for label, changes in variants:
    variant = dict(evidence, **changes)
    validator.validate(variant)
    env = {field: variant[field] for field in LINEAGE_FIELDS}
    canonical = json.dumps(env, ensure_ascii=False, sort_keys=True, separators=(",", ":"))
    inputs.append(canonical)
    rows.append({"case": label, "schema_accepts": True, "draft_hash": hashlib.sha256(canonical.encode()).hexdigest(), "draft_canonical": canonical})
proc = subprocess.run([php, driver, autoload], input="\n".join(inputs)+"\n", text=True, capture_output=True, check=True)
assert not proc.stderr, proc.stderr
results = [json.loads(line) for line in proc.stdout.splitlines()]
assert len(results) == len(rows)
node_driver = 'const fs=require("fs");for(const x of fs.readFileSync(0,"utf8").trimEnd().split("\\n")){const v=JSON.parse(x);const b=JSON.stringify(v);console.log(JSON.stringify({sha256:require("crypto").createHash("sha256").update(b).digest("hex")}));}'
# Node input already uses the lexically sorted ASCII member names required for this fixed envelope.
node_results = subprocess.run(["node", "-e", node_driver], input="\n".join(inputs)+"\n", text=True, capture_output=True, check=True)
js = [json.loads(line) for line in node_results.stdout.splitlines()]
for row, result, js_result in zip(rows, results, js, strict=True):
    row["serializer"] = result
    row["ecmascript_hash"] = js_result["sha256"]
    row["same"] = result["accepted"] and row["draft_hash"] == result["sha256"]
    if result["accepted"]:
        assert result["sha256"] == js_result["sha256"], row
assert all(row["same"] for row in rows[:7])
assert not rows[7]["serializer"]["accepted"]
assert rows[8]["same"]
assert not rows[9]["serializer"]["accepted"]
assert rows[10]["same"]
assert rows[11]["serializer"]["accepted"] and not rows[11]["same"]
assert not rows[12]["serializer"]["accepted"]
print(json.dumps(rows, indent=2, ensure_ascii=False))
