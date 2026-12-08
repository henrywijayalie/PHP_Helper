"""Run the pinned regression suites and independent tests for one PHP executable."""
import argparse
import json
from pathlib import Path
import re
import subprocess

ROOT = Path(__file__).resolve().parent.parent
SCRIPTS = {
    "hub": "HelperHubTest.php",
    "query": "QueryHelperTest.php",
    "log": "LogHelper/LogHelperTest.php",
    "utilities": "Utilities/UtilitiesTest.php",
    "env": "EnvHelper/EnvHelperTest.php",
    "session": "SessionHelper/SessionHelperTest.php",
    "component": "ComponentHelper/ComponentHelperTest.php",
    "csv": "CsvHelper/CsvHelperTest.php",
    "pdf": "PdfHelper/PdfHelperTest.php",
    "independent": "audit/IndependentTest.php",
}


def capture(command):
    return subprocess.run(command, cwd=ROOT, stdout=subprocess.PIPE, stderr=subprocess.PIPE, timeout=180)


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--php", default="php")
    parser.add_argument("--portable", action="store_true")
    parser.add_argument("--out", type=Path, required=True)
    parser.add_argument("--require", default="sqlite,mysql,pgsql")
    args = parser.parse_args()
    command = [args.php]
    if args.portable:
        command += ["-n", "-d", f"extension_dir={Path(args.php).resolve().parent / 'ext'}", "-d", "extension=pdo_mysql"]
    command += ["-d", "extension=pdo_sqlite", "-d", "extension=pdo_pgsql"]
    engine = capture(command + ["-r", "echo PHP_VERSION, PHP_EOL, implode(',',PDO::getAvailableDrivers());"])
    if engine.returncode:
        raise SystemExit(engine.returncode)
    version, drivers = engine.stdout.decode().splitlines()[-2:]
    print(json.dumps({"php": version, "available_pdo": drivers.split(","),
                      "engine_stderr": engine.stderr.decode(errors="replace")}))
    args.out.mkdir(parents=True, exist_ok=True)
    tracked = capture(["git", "ls-files", "-z", "*.php"]).stdout.decode().split("\0")
    files = [name for name in tracked if name and not name.startswith(("audit/", "LicenseHelper/", "examples/license-"))]
    failures = []
    for name in files:
        result = capture(command + ["-l", name])
        if result.returncode:
            failures.append(name)
    print(json.dumps({"suite": "lint", "pass": len(files) - len(failures), "fail": len(failures), "file_failures": failures}))
    failed = bool(failures)
    for label, file in SCRIPTS.items():
        extra = ["--require=" + args.require, "--json"] if label == "query" else []
        result = capture(command + [file, *extra])
        (args.out / (label + ".stdout")).write_bytes(result.stdout)
        (args.out / (label + ".stderr")).write_bytes(result.stderr)
        lines = result.stdout.decode("utf-8", errors="replace").splitlines()
        row = {"suite": label, "exit": result.returncode}
        failed |= result.returncode != 0
        if label in {"query", "independent"}:
            status = {}
            for line in lines:
                if not line.startswith("{"):
                    continue
                item = json.loads(line)
                name = item["driver"] if label == "query" else item["helper"]
                status.setdefault(name, {})
                status[name][item["status"]] = status[name].get(item["status"], 0) + 1
            row["groups"] = status
        else:
            summary = re.search(r"PASS (\d+)(?: \|)? FAIL (\d+)", lines[-1] if lines else "")
            row["pass"] = int(summary[1]) if summary else sum(line.startswith(("PASS:", "PASS ")) for line in lines)
            row["fail"] = int(summary[2]) if summary else sum(line.startswith(("FAIL:", "FAIL ")) for line in lines)
        print(json.dumps(row), flush=True)
    return int(failed)


if __name__ == "__main__":
    raise SystemExit(main())
