#!/usr/bin/env python3
"""Offline smoke tests for the trusted release-time Chromium ELF graph parser.

This test never loads Chromium, follows an URL, or performs a network request.
"""
import importlib.util
import pathlib

root = pathlib.Path(__file__).resolve().parents[2]
source = root / "scripts" / "package-browser-libs.py"
spec = importlib.util.spec_from_file_location("mcp_browser_packager", source)
assert spec is not None and spec.loader is not None
module = importlib.util.module_from_spec(spec)
spec.loader.exec_module(module)

needed = module.elf_needed(pathlib.Path("/bin/ls"))
assert "libc.so.6" in needed, needed
assert all("/" not in name for name in needed), needed

graph = {
    "chrome-headless-shell": ["libgcrypt.so.20"],
    "libgcrypt.so.20": ["libgpg-error.so.0"],
    "libgpg-error.so.0": ["libc.so.6"],
    "libc.so.6": [],
}
assert module.shortest_linkage_chain(
    graph, "chrome-headless-shell", "libgpg-error.so.0"
) == ["chrome-headless-shell", "libgcrypt.so.20", "libgpg-error.so.0"]
assert module.shortest_linkage_chain(graph, "chrome-headless-shell", "libother.so.0") == []
print("Offline ELF DT_NEEDED parser and shortest-chain smoke passed")
