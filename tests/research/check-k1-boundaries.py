"""Check the complete sequence of K1 research outcomes; not admission verification."""

import argparse
import re
from pathlib import Path

VERSION = re.compile(r"PostgreSQL 17\.12(?: \([^\r\n]+\))? on [^\r\n]+")
UNSAFE_ROLE = re.compile(
    r"psql:[^\r\n]+/controls\.sql:11: ERROR:  unsafe application role or RLS"
)
TENANT_A = "00000000-0000-0000-0000-000000000001"
TENANT_B = "00000000-0000-0000-0000-000000000002"

EXPECTED = {
    "rls": (
        "PASS authenticated role and unset scope",
        TENANT_A,
        "PASS tenant A, omitted/wrong predicate, vector retrieval, insert refusal",
        "PASS scope cleared on commit",
        TENANT_B,
        "PASS tenant B and rollback reuse",
        "not-a-uuid",
        "",
        "PASS malformed and empty denied",
        TENANT_A,
        "PASS savepoint release retains scope until outer rollback",
        "PASS explicit tenant predicate independently; omitted-filter sabotage visible",
        TENANT_A,
        "",
        f"PASS authenticated concurrent session {TENANT_A}",
        "PASS scope cleared in overlapping session",
        TENANT_B,
        "",
        f"PASS authenticated concurrent session {TENANT_B}",
        "PASS scope cleared in overlapping session",
        "PASS BYPASSRLS sabotage exposes all rows",
        UNSAFE_ROLE,
        "PASS unsafe role refused by harness",
        "PASS restored non-bypass role",
        TENANT_A,
        "PASS non-local scope sabotage persists across commit",
        TENANT_B,
        "PASS RLS scope is not application authorization",
    ),
    "revocation": (
        "PASS authenticated non-owner reader",
        "PASS distinct database sessions",
        "PASS initial authorized candidate",
        "PASS revocation committed before materialization denies bytes",
        "PASS candidate after grant restoration",
        "PASS tombstone committed before materialization denies bytes",
        "PASS locked materialization linearization",
        "PASS grant revocation cannot overtake locked read",
        "PASS tombstone cannot overtake locked read",
        "PASS foreign explicit predicate denied by RLS",
        "PASS next read denies stale grant and source revisions",
        "PASS omitted lock sabotage exposes buffered stale bytes",
        "PASS reused connection has no tenant scope after commit",
        "PASS reader cannot alter grant authority",
        "PASS reader cannot alter grant revision",
        "PASS reader cannot alter content",
        "PASS reader cannot remove tombstone",
        "PASS inert lock permission cannot change its value",
    ),
    "ranking": (
        "PASS real Database authenticated reader",
        "PASS exact L2 and stable tie, exclude foreign/corpus/model/tombstone",
        "PASS non-positive candidate budget refused",
        "PASS budget exhaustion cannot claim qualified top-k",
        "PASS same connection separate tenant result",
        "PASS all scope cleared after successful transaction",
        "PASS actual 16000-dimensional maximum-bound distance finite",
        "PASS real PostgreSQL cancellation classified incomplete",
        "PASS timeout rollback clears scope",
        "PASS reuse after timeout remains isolated",
        "PASS out-of-bound sabotage fails finite-distance oracle",
        re.compile(r"Observed unsafe arithmetic: (?:NON_FINITE|OVERFLOW)"),
    ),
}


def verify(profile, log):
    # Preserve empty psql fields. Only LF and CRLF delimit physical records.
    log = log.replace("\r\n", "\n")
    if re.search(r"[\r\v\f\x1c-\x1e\x85\u2028\u2029]", log):
        raise ValueError(f"{profile}: unexpected record separator")
    lines = log.removesuffix("\n").split("\n")
    expectations = (VERSION, "vector|1.0.0", *EXPECTED[profile])
    if len(lines) != len(expectations):
        raise ValueError(f"{profile}: incomplete or extraneous output")
    for index, (line, expected) in enumerate(zip(lines, expectations), 1):
        matched = expected.fullmatch(line) if isinstance(expected, re.Pattern) else expected == line
        if not matched:
            raise ValueError(f"{profile}: unexpected output at line {index}")
    return sum(isinstance(item, str) and item.startswith("PASS ") for item in EXPECTED[profile])


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("profile", choices=EXPECTED)
    parser.add_argument("log", type=Path)
    args = parser.parse_args()
    try:
        count = verify(args.profile, args.log.read_bytes().decode("utf-8"))
    except (ValueError, OSError) as error:
        parser.exit(1, f"FAIL: {error}\n")
    print(f"PASS: {args.profile}: {count} ordered research observations; provenance and admission not established.")


if __name__ == "__main__":
    main()
