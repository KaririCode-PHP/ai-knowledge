"""Diagnostic oracle against actual PostgreSQL vector binary representation."""
from pathlib import Path
import re
import sys

def require(condition, message):
    if not condition:
        raise AssertionError(message)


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
    log = Path(path).read_text()
    require(not re.search(r'\b(?:ERROR|FATAL|PANIC):', log), "database errors")
    require(re.search(r'(?<![\w.])17\.12 \(Debian 17\.12-0\+deb13u1\)', log), 'database version')
    versions = re.findall(r'\bextension_version = "([^"\r\n]*)"(?=\s|$)', log)
    require(versions == ["1.0.0"], "extension version")
    labels = re.findall(r'\btest = "([^"\r\n]*)"(?=\s|$)', log)
    require(labels == ["TRANSFER", "DOUBLE_ROUNDING", "SABOTAGE"], "test sequence")
    for label, fields in [('TRANSFER', ['total = "2004"', 'mismatches = "0"']), ('DOUBLE_ROUNDING', ['direct = "3f800001"', 'staged = "3f800000"']), ('SABOTAGE', ['mismatches = "1"'])]:
        portion = log.split(f'test = "{label}"')
        require(len(portion) == 2, label)
        for field in fields:
            section = portion[1].split('backend>', 1)[0].split('test = "', 1)[0]
            key, expected = field.split(' = ')
            values = re.findall(r'\b' + re.escape(key) + r' = ("[^"\r\n]*")(?=\s|$)', section)
            require(values == [expected], (label, field))
    print('PASS: 2004 actual vector_send bit patterns; direct rounding divergence reproduced; altered expectation detected.')
else:
    raise SystemExit("unknown mode")
