#!/usr/bin/env python3
"""Offline documentation consistency checker (no network, user data or WP calls).

Run: python3 scripts/check-documentation-consistency.py
Checks only checked-in source files. Historical beta notes remain historical;
latest-release assertions have an explicit, limited machine-validated scope.
"""
from datetime import datetime, timezone
from pathlib import Path
import re
import sys
from urllib.parse import unquote, urlsplit

ROOT = Path(__file__).resolve().parents[1]
DOC_FILES = (
    sorted(ROOT.glob("*.md"))
    + sorted(ROOT.glob("docs/**/*.md"))
    + sorted(ROOT.glob(".github/**/*.md"))
)
LINK = re.compile(r"!?\[[^\]\n]*\]\(([^)\n]+)\)")
LEDGER = re.compile(
    r"^\|\s*(\d{4}-\d\d-\d\d \d\d:\d\d:\d\d)\s*\|\s*"
    r"\[\`(v\d+\.\d+\.\d+(?:-beta\.\d+)?)\`\]\(",
    re.MULTILINE,
)
ERRORS = []


def fail(message):
    ERRORS.append(message)


def read(path):
    if not path.is_file():
        fail("Missing file: " + path.relative_to(ROOT).as_posix())
        return ""
    return path.read_text(encoding="utf-8")


def release_ledger():
    text = read(ROOT / "docs" / "release-history.md")
    found = LEDGER.findall(text)
    if not found:
        fail("Release history has no timestamped, linked release rows")
        return ""
    names = [name for _, name in found]
    if len(set(names)) != len(names):
        fail("Duplicated release tag in release-history.md")
    times = [datetime.strptime(stamp, "%Y-%m-%d %H:%M:%S").replace(
        tzinfo=timezone.utc) for stamp, _ in found]
    if times != sorted(times, reverse=True):
        fail("Release-history rows are not newest-first by published UTC timestamp")
    footer = re.search(r"\*\*Total:\s*(\d+)\s+published plugin releases\.\*\*", text)
    if not footer:
        fail("Missing explicit total in release-history.md")
    elif int(footer.group(1)) != len(found):
        fail("Release-history count does not equal actual rows: "
             f"{footer.group(1)} != {len(found)}")
    if not all(name.startswith("v") for name in names):
        fail("Malformed release tags")
    print(f"release_history_entries={len(found)}")
    return names[0] if names else ""


def plugin_version():
    source = read(ROOT / "src" / "Version.php")
    header = read(ROOT / "divi-5-woocommerce-mcp.php")
    wp = read(ROOT / "readme.txt")
    rx = re.search(r"public const NUMBER = '([^']+)';", source)
    hv = re.search(r"^\s*\* Version:\s*(\S+)$", header, re.MULTILINE)
    wv = re.search(r"^Stable tag:\s*(\S+)$", wp, re.MULTILINE)
    if not rx or not hv or not wv:
        fail("Version metadata missing in PHP constant, plugin header or readme.txt")
        return
    versions = {rx.group(1), hv.group(1), wv.group(1)}
    if len(versions) != 1:
        fail("Version metadata mismatch among PHP/plugin-header/readme.txt")
    print("plugin_version_metadata=" + rx.group(1))


def markdown_links():
    count = 0
    for doc in DOC_FILES:
        text = read(doc)
        in_fence = False
        for line_num, line in enumerate(text.splitlines(), start=1):
            # Conventional Markdown fenced source code is not actual linking.
            if re.match(r"^\s*\x60\x60\x60", line):
                in_fence = not in_fence
                continue
            if in_fence:
                continue
            for match in LINK.finditer(line):
                link = match.group(1).strip().split(" ", 1)[0].strip("<>")
                if not link or link.startswith("#"):
                    continue
                try:
                    parsed = urlsplit(link)
                except ValueError:
                    fail(f"Invalid Markdown link in {doc.relative_to(ROOT)}:{line_num}")
                    continue
                if parsed.scheme or link.startswith("/") or parsed.netloc:
                    continue
                target_path = unquote(parsed.path)
                if not target_path:
                    continue
                target = (doc.parent / target_path).resolve()
                if not target.is_relative_to(ROOT.resolve()):
                    fail(f"Path escapes repository in {doc.relative_to(ROOT)}:{line_num}")
                elif not target.exists():
                    fail(f"Broken relative link: {doc.relative_to(ROOT)}:"
                         f"{line_num} -> {link}")
                else:
                    count += 1
    print(f"checked_relative_markdown_links={count}")


def current_status(newest_tag):
    readme = read(ROOT / "README.md")
    plain = read(ROOT / "readme.txt")
    changelog = read(ROOT / "CHANGELOG.md")
    if newest_tag not in readme:
        fail("Top README lacks the most recent published tag " + newest_tag)
    if newest_tag.lstrip("v") not in changelog:
        fail("CHANGELOG lacks the most recent published release")
    if "all " + str(len(LEDGER.findall(read(
            ROOT / "docs" / "release-history.md")))) + " GitHub plugin releases" not in plain:
        fail("WordPress readme.txt still reports an outdated release count")
    for path in ("docs/chromium-compatibility-status.md",
                 "docs/documentation-index.md",
                 "SECURITY.md"):
        if not (ROOT / path).is_file():
            fail("Missing current-status/security guide: " + path)
    # Strong assertions about the honest separation of output types.
    if "CSS-subset" not in readme or "SIGTRAP" not in readme:
        fail("Top README no longer distinguishes browser failure and subset PNGs")


def main():
    newest = release_ledger()
    plugin_version()
    markdown_links()
    current_status(newest)
    if ERRORS:
        for message in ERRORS:
            print("documentation_consistency_error=" + message, file=sys.stderr)
        print(f"documentation_consistency=failed count={len(ERRORS)}")
        return 1
    print("documentation_consistency=passed")
    return 0


if __name__ == "__main__":
    sys.exit(main())
