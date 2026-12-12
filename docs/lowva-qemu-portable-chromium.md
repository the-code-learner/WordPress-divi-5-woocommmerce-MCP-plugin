# Portable Chromium low-VA QEMU research gate

Previous Actions run 49005499806 demonstrated 6/6 real screenshots and
JavaScript CSS pixel changes with unmodified Chromium 159 under a 2GiB host
RLIMIT_AS. These runs used the GitHub runner's system QEMU installation.

This experiment instead packages the actual QEMU executable, its ldd ELF
dependency closure and private matching glibc loader into a relocatable
directory and verifies a version probe in a clean environment. A second
test boots the same offline guest with *the packaged QEMU launcher* and
requires screenshot PNG, JS-mutated green pixel and clean guest exit under
the 2GiB host virtual address limit. Binaries and guest images are never
uploaded as artifacts, installed on WordPress or included in releases.

Open questions before Hostinger deployment: QEMU binary distribution size;
safe same-origin frontend asset transport into a guest with networking
disabled; WordPress updater size/disk quota; host QEMU executable policy;
PHP request timeouts; real Divi page visual fidelity; run-to-run stability.
Do not silently enable guest unrestricted networking or bypass sandbox.

Normal Go/PHP fallback remains independent; E/B/C/F builds are unchanged.
