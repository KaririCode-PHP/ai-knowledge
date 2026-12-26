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
    # Synthetic transcript with the pinned backend's actual column and row framing.
    text = "(typeid = 25, len = -1, typmod = -1, byval = f)"
    count = "(typeid = 20, len = 8, typmod = -1, byval = t)"
    example = f"""PostgreSQL stand-alone backend 17.12 (Debian 17.12-0+deb13u1)
backend> backend> \t 1: version\t{text}
\t 2: extension_version\t{text}
\t----
\t 1: version = "PostgreSQL 17.12 (Debian 17.12-0+deb13u1) on synthetic fixture"\t{text}
\t 2: extension_version = "1.0.0"\t{text}
\t----
backend> \t 1: test\t{text}
\t 2: total\t{count}
\t 3: mismatches\t{count}
\t----
\t 1: test = "TRANSFER"\t{text}
\t 2: total = "2004"\t{count}
\t 3: mismatches = "0"\t{count}
\t----
backend> \t 1: test\t{text}
\t 2: direct\t{text}
\t 3: staged\t{text}
\t----
\t 1: test = "DOUBLE_ROUNDING"\t{text}
\t 2: direct = "3f800001"\t{text}
\t 3: staged = "3f800000"\t{text}
\t----
backend> backend> \t 1: test\t{text}
\t 2: mismatches\t{count}
\t----
\t 1: test = "SABOTAGE"\t{text}
\t 2: mismatches = "1"\t{count}
\t----
backend>
"""
    log = root / "example"
    log.write_text(example)
    check(pg, "verify", log, valid=True)
    # Both stdout-only and the captured stdout/stderr shutdown form are valid.
    checkpoint = "2026-12-25 20:06:52.431 -03 [18] LOG:  checkpoint "
    shutdown = example.removesuffix("backend>\n") + (
        f"backend> {checkpoint}starting: shutdown immediate\n"
        f"{checkpoint}complete: wrote 213 buffers (1.3%)\n"
    )
    log.write_text(shutdown)
    check(pg, "verify", log, valid=True)
    invalid = (
        "", example + "ERROR: abort", example.split("backend>")[0],
        example.replace("17.12 (", "117.12 ("),
        example.replace("stand-alone backend 17.12", "stand-alone backend 117.12"),
        example.replace('"PostgreSQL 17.12 (', '"PostgreSQL 117.12 ('),
        example.replace('total = "2004"', 'total = "2004"junk'),
        example.replace('total = "2004"', 'total = "2004" junk'),
        example.replace('total = "2004"', 'other-total = "2004"'),
        example.replace('total = "2004"', 'invalid = "bogus"\n\t 2: total = "2004"'),
        example.removesuffix("backend>\n"),
        example.replace('\t----\nbackend>', '\t----\vbackend>', 1),
        example.replace('\t 2: total\t', '\t 2: wrong\t'),
        example.replace(f'total = "2004"\t{count}', f'total = "2004"\t{text}'),
        example.replace('total = "2004"', 'total = "2003"'),
        example.replace("1.0.0", "0.8.0"),
        example.replace("3f800001", "3f800000"), example + example,
        example + 'extension_version = "0.8.0"',
        example.replace('test = "TRANSFER"', 'other_test = "TRANSFER"'),
        example.replace('test = "DOUBLE_ROUNDING"', 'test = "OTHER"'),
        example.replace('test = "SABOTAGE"', 'other_test = "SABOTAGE"'),
        example.replace('mismatches = "0"', 'mismatches = "2"\nmismatches = "0"'),
        shutdown.rsplit("\n", 2)[0] + "\n",
        shutdown + "unexpected output\n",
    )
    for bad in invalid:
        log.write_text(bad)
        check(pg, "verify", log)

print(f"PASS 2 synthetic positive and {len(invalid)} negative transfer logs in normal and optimized Python")
