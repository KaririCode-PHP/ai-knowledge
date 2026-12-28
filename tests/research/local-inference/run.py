"""Run the opt-in synthetic integration proof against an isolated local cluster."""
import hashlib
import os
from pathlib import Path
import subprocess
import sys

HERE = Path(__file__).resolve().parent
CLI = "a33000208763902c4b65780ce8a060e213b978206c07175a4bed0fa3873ff4bd"
MODEL = "74a4da8c9fdbcd15bd1f6d01d621410d31c6fc00986f5eb687824e7b93d7a9db"


def verified(name, expected):
    path = Path(name).resolve(strict=True)
    digest = hashlib.sha256()
    with path.open("rb") as source:
        for block in iter(lambda: source.read(1024 * 1024), b""):
            digest.update(block)
    if digest.hexdigest() != expected:
        raise ValueError("Unexpected local inference artifact")
    return str(path)


def main():
    if len(sys.argv) != 3:
        raise SystemExit("Usage: python3 run.py /path/to/llama-cli /path/to/model.gguf")
    cli = verified(sys.argv[1], CLI)
    model = verified(sys.argv[2], MODEL)
    if os.environ.get("PGHOST") != "127.0.0.1" or not os.environ.get("PGPORT", "").isdigit():
        raise SystemExit("Use a disposable PostgreSQL cluster on IPv4 loopback")
    allowed = ("PATH", "LD_LIBRARY_PATH", "PGHOST", "PGPORT", "PGUSER", "PGPASSWORD")
    env = {key: os.environ[key] for key in allowed if key in os.environ}
    env["PGDATABASE"] = "postgres"
    sql = subprocess.run(
        ["psql", "-XqAtw", "-v", "ON_ERROR_STOP=1", "-f", str(HERE / "retrieve.sql")],
        check=True, capture_output=True, timeout=15, text=True, env=env,
    )
    rows = sql.stdout.splitlines()
    expected = [
        "1.0.0", "0", "0", "after-incomplete", "1", "after-stale",
        "Invoice 42 is paid.", "after-read", "after-actor-switch",
        "Invoice 42 is paid.", "after-actor-restore", "after-revocation", "after-tombstone",
    ]
    if rows != expected:
        raise SystemExit("Retrieval or isolation mismatch; inference refused")
    print("PASS tenant, actor switch and restore, scan limit, tie, stale revision, revocation and tombstone", flush=True)
    child = {k: os.environ[k] for k in ("PATH", "LD_LIBRARY_PATH", "PHPRC") if k in os.environ}
    for timing in ("late", "timely"):
        subprocess.run(
            ["php", str(HERE / "probe.php"), cli, model, timing], input=rows[6] + "\n",
            check=True, text=True, timeout=40, env=child,
        )


if __name__ == "__main__":
    main()
