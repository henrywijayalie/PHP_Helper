"""Verify generated benchmark PDFs and render the first and last page for inspection."""
import argparse
import json
from pathlib import Path
import re
import fitz


def check(document, size):
    entries = []
    for page in document:
        text = page.get_text()
        lines = text.splitlines()
        assert "Audit ledger" in lines and "Fixture only" in lines
        assert "Identifier" in lines and "Item description" in lines and "Amount" in lines
        assert f"Page {page.number + 1}" in lines
        entries.extend(re.findall(r"^AUD\d{5}$", text, re.M))
    expected = [f"AUD{index:05}" for index in range(1, size + 1)]
    assert entries == expected, (size, len(entries), entries[:2], entries[-2:])
    return len(entries)


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("fixtures", type=Path)
    parser.add_argument("--render", type=Path)
    args = parser.parse_args()
    for count in (100, 1000, 10000):
        with fitz.open(args.fixtures / f"pdf-{count}.pdf") as doc:
            print(json.dumps({"rows": check(doc, count), "pages": len(doc)}))
            if count == 100 and args.render:
                args.render.mkdir(parents=True, exist_ok=True)
                for label, index in [("first", 0), ("last", len(doc) - 1)]:
                    doc[index].get_pixmap(dpi=100).save(args.render / f"pdf-{label}.png")


if __name__ == "__main__":
    main()
