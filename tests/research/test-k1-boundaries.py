"""Synthetic controls for the log verifier, not actual PostgreSQL execution."""

import subprocess
import sys
from pathlib import Path
from tempfile import TemporaryDirectory

VALID = {
    "rls": """PostgreSQL 17.12 on test
vector|1.0.0
PASS authenticated role and unset scope
00000000-0000-0000-0000-000000000001
PASS tenant A, omitted/wrong predicate, vector retrieval, insert refusal
PASS scope cleared on commit
00000000-0000-0000-0000-000000000002
PASS tenant B and rollback reuse
not-a-uuid

PASS malformed and empty denied
00000000-0000-0000-0000-000000000001
PASS savepoint release retains scope until outer rollback
PASS explicit tenant predicate independently; omitted-filter sabotage visible
00000000-0000-0000-0000-000000000001

PASS authenticated concurrent session 00000000-0000-0000-0000-000000000001
PASS scope cleared in overlapping session
00000000-0000-0000-0000-000000000002

PASS authenticated concurrent session 00000000-0000-0000-0000-000000000002
PASS scope cleared in overlapping session
PASS BYPASSRLS sabotage exposes all rows
psql:/synthetic/controls.sql:11: ERROR:  unsafe application role or RLS
PASS unsafe role refused by harness
PASS restored non-bypass role
00000000-0000-0000-0000-000000000001
PASS non-local scope sabotage persists across commit
00000000-0000-0000-0000-000000000002
PASS RLS scope is not application authorization
""",
    "revocation": """PostgreSQL 17.12 on test
vector|1.0.0
PASS authenticated non-owner reader
PASS distinct database sessions
PASS initial authorized candidate
PASS revocation committed before materialization denies bytes
PASS candidate after grant restoration
PASS tombstone committed before materialization denies bytes
PASS locked materialization linearization
PASS grant revocation cannot overtake locked read
PASS tombstone cannot overtake locked read
PASS foreign explicit predicate denied by RLS
PASS next read denies stale grant and source revisions
PASS omitted lock sabotage exposes buffered stale bytes
PASS reused connection has no tenant scope after commit
PASS reader cannot alter grant authority
PASS reader cannot alter grant revision
PASS reader cannot alter content
PASS reader cannot remove tombstone
PASS inert lock permission cannot change its value
""",
    "ranking": """PostgreSQL 17.12 on test
vector|1.0.0
PASS real Database authenticated reader
PASS exact L2 and stable tie, exclude foreign/corpus/model/tombstone
PASS non-positive candidate budget refused
PASS budget exhaustion cannot claim qualified top-k
PASS same connection separate tenant result
PASS all scope cleared after successful transaction
PASS actual 16000-dimensional maximum-bound distance finite
PASS real PostgreSQL cancellation classified incomplete
PASS timeout rollback clears scope
PASS reuse after timeout remains isolated
PASS out-of-bound sabotage fails finite-distance oracle
Observed unsafe arithmetic: NON_FINITE
""",
}
COUNTS = {"rls": 16, "revocation": 18, "ranking": 11}
SCRIPT = Path(__file__).resolve().with_name("check-k1-boundaries.py")


def execute(options, profile, path, contents, valid=False):
    path.write_bytes(contents.encode("utf-8"))
    result = subprocess.run(
        [sys.executable, *options, SCRIPT, profile, path],
        capture_output=True, text=True, timeout=10,
    )
    if valid:
        if result.returncode or f"{COUNTS[profile]} ordered research observations" not in result.stdout:
            raise RuntimeError(result.stderr)
    elif result.returncode == 0 or "FAIL:" not in result.stderr:
        raise RuntimeError(f"Invalid log accepted: {profile}")


def main():
    total = 0
    with TemporaryDirectory() as temp:
        path = Path(temp) / "fixture.log"
        for options in ([], ["-O"]):
            for profile, valid in VALID.items():
                execute(options, profile, path, valid, valid=True)
                execute(options, profile, path, valid.replace("\n", "\r\n"), valid=True)
                execute(options, profile, path, valid.removesuffix("\n"), valid=True)
                lines = valid.splitlines(keepends=True)
                corruptions = [
                    *(valid.replace("\n", sep, 1) for sep in ("\r", "\v", "\f", "\x1c", "\x1d", "\x1e", "\x85", "\u2028", "\u2029")),
                    "", valid + valid, valid + "ERROR: unrelated failure\n",
                    valid.replace("17.12", "17.11"), valid.replace("1.0.0", "0.8.0"),
                    valid.replace("PASS", "FAIL", 1),
                    *("".join(lines[:i] + lines[i + 1:]) for i in range(len(lines))),
                    *("".join(lines[:i] + [lines[i]] + lines[i:]) for i in range(len(lines))),
                ]
                if profile == "rls":
                    corruptions += [valid.replace("unsafe application role or RLS", "some other failure")]
                if profile == "ranking":
                    corruptions += [valid.replace("NON_FINITE", "FINITE")]
                    execute(options, profile, path, valid.replace("NON_FINITE", "OVERFLOW"), valid=True)
                for bad in corruptions:
                    execute(options, profile, path, bad)
                    total += 1
    print(f"PASS: {total} synthetic rejection controls across normal and optimized Python")


if __name__ == "__main__":
    main()
