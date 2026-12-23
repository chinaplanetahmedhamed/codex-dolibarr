#!/usr/bin/env python3
"""Compare the three local custom modules without booting Dolibarr or copying files."""
import argparse
from hashlib import sha256
from pathlib import Path
import sys

MODULES = ["custom/chinaplanet" + name for name in ("customercenter", "logistics", "operations")]
LEGACY = {MODULES[0] + "/admin/" + name for name in ("financial_portfolio.php", "operations.php")}


def digests(root):
    results = {}
    for module in MODULES:
        directory = root / module
        if not directory.is_dir() or directory.resolve() != directory:
            raise ValueError(f"Missing or linked module {module}")
        for f in directory.rglob("*"):
            key = f.relative_to(root).as_posix()
            if f.is_symlink():
                raise ValueError(f"Unexpected symlink {key}")
            if f.is_file() and f.name != ".DS_Store":
                results[key] = sha256(f.read_bytes()).digest()
    return results


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("web", type=Path, help="Local Dolibarr document root with the Boards layout")
    args = parser.parse_args()
    source = digests(Path(__file__).resolve().parents[2])
    web = digests(args.web.resolve(strict=True))
    if LEGACY.intersection(web):
        print("Unexpected retired staff endpoint in local web root", file=sys.stderr)
        return 1
    expected = {key: value for key, value in source.items() if key not in LEGACY}
    drift = sorted(k for k in expected.keys() | web.keys() if expected.get(k) != web.get(k))
    for key in drift:
        state = "runtime only" if key not in expected else "source only" if key not in web else "changed"
        print(state, key)
    print(f"{len(expected)} expected, {len(web)} in runtime, {len(drift)} differences")
    return int(bool(drift))


if __name__ == "__main__":
    sys.exit(main())
