"""Exercise evidence checkers with fabricated input. No database is invoked."""
import subprocess
import sys
from pathlib import Path
from tempfile import TemporaryDirectory

ROOT = Path(__file__).resolve().parent


def check(script, *args, valid=False):
    for options in ([], ["-O"]):
        result = subprocess.run([sys.executable, *options, script, *args],
                                capture_output=True, text=True, timeout=10)
        if valid:
            if result.returncode or "PASS" not in result.stdout:
                raise AssertionError(result.stderr)
        elif not result.returncode or "AssertionError" not in result.stderr:
            raise AssertionError((script, result.stdout, result.stderr))


with TemporaryDirectory() as temp:
    root = Path(temp)
    pg = ROOT / "check-pgvector-transfer.py"
    example = """17.12 (Debian 17.12-0+deb13u1)
extension_version = "1.0.0"
test = "TRANSFER"
total = "2004"
mismatches = "0"
backend>
test = "DOUBLE_ROUNDING"
direct = "3f800001"
staged = "3f800000"
backend>
test = "SABOTAGE"
mismatches = "1"
backend>
"""
    log = root / "example"
    log.write_text(example)
    check(pg, "verify", log, valid=True)
    for bad in ("", example + "ERROR: abort", example.split("backend>")[0],
                example.replace("17.12 (", "117.12 ("),
                example.replace('total = "2004"', 'total = "2004"junk'),
                example.replace("2004", "2003"), example.replace("1.0.0", "0.8.0"),
                example.replace("3f800001", "3f800000"), example + example,
                example + 'extension_version = "0.8.0"',
                example.replace('test = "TRANSFER"', 'other_test = "TRANSFER"'),
                example.replace('test = "DOUBLE_ROUNDING"', 'test = "OTHER"'),
                example.replace('test = "SABOTAGE"', 'other_test = "SABOTAGE"'),
                example.replace('mismatches = "0"', 'mismatches = "2"\nmismatches = "0"')):
        log.write_text(bad)
        check(pg, "verify", log)

print("PASS synthetic positive and 14 negative transfer logs in normal and optimized Python")
