"""Check mirror-directory confinement with a Windows junction in a temporary fixture."""
import os
from pathlib import Path
import subprocess
import tempfile

PHP_FIXTURE = r"""<?php
require $argv[1];
$logger = LogHelper::register($argv[2], $argv[3]);
$written = $logger->error('synthetic logger fixture', $argv[2] . '/section/example.php', 1);
$outside = file_exists($argv[4] . '/error.log');
echo json_encode(['written'=>$written,'outside'=>$outside]), PHP_EOL;
exit($written || $outside ? 1 : 0);
"""


def main():
    source = Path(__file__).resolve().parent.parent / "LogHelper/LogHelper.php"
    with tempfile.TemporaryDirectory(prefix="issue1-log-") as directory:
        root = Path(directory)
        project, logs, outside = [root / name for name in ("project", "logs", "other")]
        (project / "section").mkdir(parents=True)
        logs.mkdir()
        outside.mkdir()
        junction = logs / "section"
        try:
            try:
                if os.name == "nt":
                    env = dict(os.environ, ISSUE1_JUNCTION=str(junction), ISSUE1_TARGET=str(outside))
                    subprocess.run(["powershell", "-NoProfile", "-Command",
                                    "New-Item -ItemType Junction -Path $env:ISSUE1_JUNCTION -Target $env:ISSUE1_TARGET | Out-Null"],
                                   env=env, capture_output=True, check=True)
                else:
                    junction.symlink_to(outside, target_is_directory=True)
                if junction.resolve() != outside.resolve():
                    raise OSError("Junction could not be resolved.")
            except (OSError, subprocess.CalledProcessError):
                print("NOT TESTED: test could not create the directory link")
                return 2
            test = root / "test.php"
            test.write_text(PHP_FIXTURE, encoding="ascii")
            return subprocess.run(["php", str(test), str(source), str(project), str(logs), str(outside)]).returncode
        finally:
            if junction.is_symlink():
                junction.unlink()
            elif junction.is_junction():
                junction.rmdir()


if __name__ == "__main__":
    raise SystemExit(main())
