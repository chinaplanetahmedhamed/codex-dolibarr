#!/usr/bin/env python3
"""Exercise both staff layouts using only source files in a temporary directory."""
from pathlib import Path
from tempfile import TemporaryDirectory
import os
import shutil
import subprocess

ROOT = Path(__file__).resolve().parents[2]
CC = Path("custom/chinaplanetcustomercenter")
OPS = Path("custom/chinaplanetoperations")
RETIRED = {CC / "admin" / name for name in ("operations.php", "financial_portfolio.php")}
PHP = os.environ.get("PHP_BINARY", "php")


def verify_paths(root, paths):
    check = """function dol_buildpath($path,$type){return '/custom'.$path;}
require 'custom/chinaplanetcustomercenter/lib/finance_center.lib.php';
echo cpfc_statement_path(45,true,true),PHP_EOL,cpfc_statement_path(),PHP_EOL;"""
    output = subprocess.check_output([PHP, "-r", check], cwd=root, text=True)
    if output.splitlines() != paths:
        raise RuntimeError("Incorrect staff destination: " + output)


def main():
    verify_paths(ROOT, [
        "/custom/chinaplanetcustomercenter/admin/financial_portfolio.php?view=account&socid=45&lang=ar_SA#receive",
        "/custom/chinaplanetcustomercenter/admin/financial_portfolio.php#clients",
    ])
    with TemporaryDirectory() as directory:
        staging = Path(directory)
        for module in (CC, OPS):
            for source in (ROOT / module).rglob("*"):
                path = source.relative_to(ROOT)
                if source.is_file() and path not in RETIRED:
                    target = staging / path
                    target.parent.mkdir(parents=True, exist_ok=True)
                    shutil.copyfile(source, target)
        test = staging / "deploy/tests/test_m148_retired_centers.php"
        test.parent.mkdir(parents=True)
        shutil.copyfile(ROOT / "deploy/tests/fixtures/m148_retired_centers.php", test)
        subprocess.run([PHP, str(test)], cwd=staging, check=True)
        verify_paths(staging, [
            "/custom/chinaplanetoperations/tasks/account.php?customer=45&lang=ar_SA",
            "/custom/chinaplanetoperations/tasks/boards.php?view=wallets",
        ])
    print("PASS M154 staff routes, customer scope, language and legacy compatibility")


if __name__ == "__main__":
    main()
