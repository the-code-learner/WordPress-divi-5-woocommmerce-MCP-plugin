#!/usr/bin/env bash
# No Chromium compilation. Validate only research shim and Python classifier.
set -Eeuo pipefail
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT
cc -std=c11 -O2 -Wall -Wextra -Werror -fPIC -shared -pthread \
  scripts/chromium159-segv-window-diagnostic.c \
  -o "$tmp/libwindow-forensics.so" -ldl
cc -std=c11 -O2 -Wall -Wextra -Werror \
  scripts/chromium159-first-fault-ptrace.c -o "$tmp/ptrace-first-fault"
python3 -m py_compile scripts/chromium159-segv-forensics.py
python3 scripts/chromium159-segv-forensics.py --self-test |
  grep -Fxq 'chromium159_sigsegv_forensics_self_test=passed'
# The diagnostic is private to the disposable runner and must not expose site data.
python3 - <<'PY'
from pathlib import Path
src = Path('scripts/chromium159-segv-forensics.py').read_text()
c = Path('scripts/chromium159-segv-window-diagnostic.c').read_text()
w = Path('.github/workflows/chromium159-segv-forensics.yml').read_text()
assert 'chromium-prebuilt-hostinger-probe.py' in src
assert 'setup("official159"' in src
assert 'gdb' in src and 'info registers rip' in src
assert 'strace' in src and 'si_code' in src and 'si_addr' in src
assert 'chromium159-first-fault-ptrace.c' in src
assert 'parse_ptrace' in src and 'PTRACE_RESULT' in src
assert 'rip_window_provenance' in src and 'WINDOW_CALLER_RE' in src
assert 'rip_equals_rcx' in src
assert 'ptrace_stack_candidate' in Path('scripts/chromium159-first-fault-ptrace.c').read_text()
assert 'stack_chromium_executable_candidates' in src
assert 'equidistant_count' in src and 'nearest": None' in src
assert 'bounded_stack_callsite_disassembly' in src
assert 'candidate_only_not_confirmed_caller' in src
assert 'dladdr(caller' in c and 'caller_module=%s caller_offset=0x%zx' in c
assert '_, stderr = proc.communicate' in src
assert 'scripts/chromium159-first-fault-ptrace.c' in w
assert 'SIGSEGV' in src and 'FAULT_RE' in src
assert '2048, 4096' in src
assert 'inside_advertised_but_unmapped_interval' in src
assert 'divi_forensics_window base=0x%zx' in c
assert 'ftruncate(backing' in c and 'MAP_FAILED' in c
assert 'mmap' in c and 'WINDOW ((size_t)65536)' in c
assert 'timeout-minutes: 30' in w
assert 'no-browser-rebuild' in w
assert '"--no-sandbox"' not in src and '--no-sandbox' not in w
assert 'result.json' in w or 'results.json' in w
print('chromium159_sigsegv_offline_smoke=passed')
PY
