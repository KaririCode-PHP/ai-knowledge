"""Diagnostic oracle against actual PostgreSQL vector binary representation."""
from pathlib import Path
import re
import sys

def require(condition, message):
    if not condition:
        raise AssertionError(message)


VERSION = "17.12 (Debian 17.12-0+deb13u1)"
METADATA = {
    "text": r"\(typeid = 25, len = -1, typmod = -1, byval = f\)",
    "count": r"\(typeid = 20, len = 8, typmod = -1, byval = t\)",
}
GROUPS = (
    (
        ("version", rf"PostgreSQL {re.escape(VERSION)} on [^\"\r\n]+", "text"),
        ("extension_version", r"1\.0\.0", "text"),
    ),
    (("test", "TRANSFER", "text"), ("total", "2004", "count"), ("mismatches", "0", "count")),
    (("test", "DOUBLE_ROUNDING", "text"), ("direct", "3f800001", "text"), ("staged", "3f800000", "text")),
    (("test", "SABOTAGE", "text"), ("mismatches", "1", "count")),
)
CHECKPOINT_LOG = r"\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\.\d+ [^ ]+ \[\d+\] LOG:  "


def verify(log):
    """Validate the ordered rows of the pinned single-user backend transcript."""
    require(not re.search(r'\b(?:ERROR|FATAL|PANIC):', log), "database errors")
    lines = iter(log.lstrip("\n").removesuffix("\n").split("\n"))

    def expect(pattern, message):
        require(re.fullmatch(pattern, next(lines, "")), message)

    expect(re.escape(f"PostgreSQL stand-alone backend {VERSION}"), "database banner")
    for group in GROUPS:
        for index, (key, _, kind) in enumerate(group, 1):
            prompt = r"(?:backend> )+" if index == 1 else ""
            expect(rf"{prompt}\t {index}: {key}\t{METADATA[kind]}", f"{key} column")
        expect(r"\t----", "column boundary")
        for index, (key, value, kind) in enumerate(group, 1):
            expect(rf'\t {index}: {key} = "{value}"\t{METADATA[kind]}', f"{key} value")
        expect(r"\t----", "result boundary")

    # The final prompt is required to distinguish a complete capture from truncation.
    # With stderr captured, the observed backend writes its two shutdown checkpoint messages.
    tail = list(lines)
    require(bool(tail), "missing terminal prompt")
    if re.fullmatch(r"backend>[ \t]*", tail[0]):
        require(len(tail) == 1, "unexpected trailing output")
    else:
        require(len(tail) == 2, "incomplete shutdown or unexpected trailing output")
        require(re.fullmatch(r"backend> " + CHECKPOINT_LOG + r"checkpoint starting: shutdown immediate", tail[0]), "shutdown start")
        require(re.fullmatch(CHECKPOINT_LOG + r"checkpoint complete: [^\r\n]+", tail[1]), "shutdown complete")


if len(sys.argv) != 3:
    raise SystemExit("usage: check-pgvector-transfer.py generate|verify path")
command, path = sys.argv[1:]
if command == 'generate':
    entries = Path(path).read_text().splitlines()
    require(len(entries) == 2004, "incomplete corpus")
    print("CREATE EXTENSION vector;")
    print("SELECT version(), extversion AS extension_version FROM pg_extension WHERE extname='vector';")
    print("CREATE TABLE transfer (id integer PRIMARY KEY, coordinate vector(1), expected text);")
    values = []
    for i, row in enumerate(entries):
        little, decimal = row.split('\t')
        require(re.fullmatch(r'[0-9a-f]{8}', little), 'invalid bits')
        require(re.fullmatch(r'-?\d+(?:\.\d+)?(?:e[+-]?\d+)?', decimal, re.I), 'invalid decimal')
        network = bytes.fromhex(little)[::-1].hex()
        values.append(f"({i}, '[{decimal}]', '{network}')")
    for i in range(0, len(values), 100):
        print("INSERT INTO transfer VALUES " + ", ".join(values[i:i+100]) + ";")
    print("SELECT 'TRANSFER' AS test, count(*) AS total, count(*) FILTER (WHERE encode(substring(vector_send(coordinate) from 5 for 4),'hex') <> expected) AS mismatches FROM transfer;")
    print("SELECT 'DOUBLE_ROUNDING' AS test, encode(substring(vector_send('[1.0000000596046447753906250000000001]'::vector) from 5 for 4),'hex') AS direct, encode(substring(vector_send('[1]'::vector) from 5 for 4),'hex') AS staged;")
    print("UPDATE transfer SET expected='ffffffff' WHERE id=0;")
    print("SELECT 'SABOTAGE' AS test, count(*) FILTER (WHERE encode(substring(vector_send(coordinate) from 5 for 4),'hex') <> expected) AS mismatches FROM transfer;")
elif command == 'verify':
    verify(Path(path).read_text(encoding="utf-8"))
    print('PASS: ordered transfer diagnostic: 2004 patterns, direct rounding divergence and altered expectation; provenance and admission not established.')
else:
    raise SystemExit("unknown mode")
