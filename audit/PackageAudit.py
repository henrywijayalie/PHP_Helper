"""Compare the checked-out RC manifest with the integrated hub without building a ZIP."""
import ast
import json
from pathlib import Path, PurePosixPath
import re
import subprocess


def audit(root):
    builder = ast.parse((root / "tools/build_release.py").read_text(encoding="utf-8"))
    assignment = next(node for node in builder.body if isinstance(node, ast.Assign)
                      and any(isinstance(t, ast.Name) and t.id == "runtime" for t in node.targets))
    manifest = set(ast.literal_eval(assignment.value))
    example_filter = next(node for node in builder.body if isinstance(node, ast.FunctionDef) and node.name == "customer_example")
    prefixes = next(ast.literal_eval(node.args[0]) for node in ast.walk(example_filter)
                    if isinstance(node, ast.Call) and isinstance(node.func, ast.Attribute)
                    and node.func.attr == "startswith" and isinstance(node.args[0], ast.Tuple))
    hub = (root / "helper.php").read_text(encoding="utf-8")
    required = set(re.findall(r"require_once __DIR__ \. '/([^']+)'", hub))
    tracked = set(subprocess.check_output(["git", "ls-files", "-z"], cwd=root).decode().split("\0")) - {""}
    missing = sorted(required - manifest)
    vendor_pdf = sorted(file for file in tracked if file.startswith("PdfHelper/vendor/fpdf/") and not file.endswith("UPSTREAM.md"))
    sensitive_extensions = {".lic", ".pem", ".key", ".log", ".pfx", ".p12"}
    flags = [str(path) for name in sorted(tracked) if
             (path := PurePosixPath(name)).suffix.lower() in sensitive_extensions
             or any(part == ".env" or part.startswith(".env.") and part != ".env.example" for part in path.parts)]
    return {"required_modules": len(required), "missing_runtime": missing,
            "missing_pdf_resources": [file for file in vendor_pdf if file not in manifest],
            "absent_runtime_demos": [path for path in ("examples/csv-demo", "examples/pdf-demo")
                                     if not (path + "/").startswith(prefixes)],
            "sensitive_path_matches": len(flags), "release_built": False}


if __name__ == "__main__":
    result = audit(Path(__file__).resolve().parent.parent)
    print(json.dumps(result, indent=2))
    raise SystemExit(bool(result["missing_runtime"] or result["sensitive_path_matches"]))
