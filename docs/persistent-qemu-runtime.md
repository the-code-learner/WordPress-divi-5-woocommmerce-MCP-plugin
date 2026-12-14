# Persistent Chromium/QEMU runtime: staged migration

Status: **phase 1 implementation only** in the feature branch for issue #224.
Do **not** release a slim plugin ZIP or remove the bundled browser from an
existing Hostinger installation until phase 2 is complete and verified.

## Why this change

The published beta.142 ZIP was 195,546,649 bytes. A normal WordPress
`Plugin_Upgrader::upgrade()` replaces the plugin directory, including
`browser/qemu-chromium159/guest-root.qcow2`, the guest kernel/initramfs,
QEMU private loader/modules and host relay executables, even when only PHP
changed. The user observed a WordPress 503 during the beta.142 update, and
the host subsequently recovered to beta.140. There is no verified cause for
that 503; see #222 and #196. Large synchronous MCP upgrades remain unsafe
to retry blindly.

## Phase 1: hardened read-only runtime locator

`src/Divi/QemuRuntimeStore.php` now centralizes the runtime root for both
the real screenshot engine and all QEMU host preflight probes. Its fixed
external candidate is the *sibling* of the canonical WordPress document root:

    <parent-of-wordpress-root>/.divi5-mcp-runtime/bundles/<pinned-archive-sha256>/

That location is derived by PHP from canonical ABSPATH, **never** from a
request parameter, a WordPress option or a URL. It must not be a symlink.
The installer must separately confirm that the hosting configuration does
not expose its parent through a second document root/alias; this cannot be
proven by PHP path comparison alone.

The candidate is accepted only if `runtime-manifest.json` contains:
- schema version 1 and fixed guest ABI `chromium159-cdp-fullpage-v1`;
- the SHA-256 of the known official *whole beta.142 release ZIP*, currently
  `327ab05639e2cd59f3c69ba15fc4c745a460116a9e7fa762199f47a13118c120`;
- an exact SHA-256 and length for **every** installed file, including the
  disk, QEMU shared libraries, firmware and helper binaries;
- a site-specific HMAC made **only after independent official archive digest
  verification** by the future privileged installer.

Every runtime file is rehashed before use. Unlisted files, missing files,
unexpected links, wrong ABI/ZIP identity, bad signatures and modified bytes
fail closed. The code **does not expose** external paths or authentication
secrets to MCP. Without a trusted external bundle it falls back to the
existing in-plugin runtime unchanged. This branch **does not** create the
private directory, write a manifest, copy binaries, remove old files, launch
a background task or publish a slim release.

### Important protocol detail

Chromium remains 159, but the guest disk contains the CDP screenshot helper,
so a Chromium159 disk from beta.140 may **not** provide beta.142 full-page
capture. The pinned **guest ABI** must be checked separately from the browser
version. Supporting multiple future runtime revisions requires a documented
allowlist of verified archive digests and ABIs, never just a matching binary
filename.

## Phase 2: installer and slim release (not implemented)

1. Build and independently test a separate, official versioned runtime ZIP
   from the exact trusted QEMU/Chromium distribution, with a SHA-256 pinned
   to an immutable GitHub release. Keep a small plugin ZIP for PHP and MCP.
2. Provide an **admin-only, durable, resumable** download/extract/verify job
   that does not keep a single MCP HTTP request open for 195 MB. Check free
   disk, quota, path access, private HTTP denial, symlinks, executable flags,
   temp storage and per-file checksums. Create the site-specific HMAC only
   after the archive's publisher checksum and runtime inventory pass.
3. Stage into a new temporary non-web directory, validate the entire
   immutable version, then atomically move it into the fixed versioned
   location. Never replace or delete a working runtime until another version
   is proven; protect concurrent installs with an exclusive lock.
4. Only after one runtime is installed and checked on Hostinger may an
   official slim plugin ZIP be published. If no compatible runtime exists,
   report `qemu_package_unavailable` and **never** present an approximation
   as a genuine Chromium screenshot.
5. Ideally split the large immutable Chromium disk from the small evolving
   guest CDP helper/initramfs, preserving a verified protocol contract.
   That reduces future screenshot updates without redownloading Chromium.

## Hostinger acceptance

- Verify site/WordPress availability and actual installed beta; do not infer
  upgrade success from WordPress or MCP 503/transport errors.
- Prove a true runtime-cache hit between two PHP-only plugin versions:
  no transfer of the guest disk, same SHA-256, same successful QEMU startup.
- Check authenticated 390px viewport **and full-page** Chromium PNG of Divi
  QA draft #259 and visually reject all-white images (known regression).
- Separately test heavy WooCommerce Shop #211 and private draft #231 through
  the existing signed same-origin relay. No network interface in guest,
  arbitrary target URLs, publicly accessible runtime files, or OAuth
  permission bypasses.

Tracking: #224, #222, #185.

## Experimental verified archive inspection (phase 2 prerequisite)

`QemuRuntimeArchive::inspect_official()` is a new **read-only internal gate**.
It checks the fixed official beta.142 full ZIP digest embedded in
`QemuRuntimeStore`, refuses ZIP traversal, duplicate entries and symlinks,
limits member count and uncompressed bytes, and requires all 11 critical
Chromium/QEMU files before returning an inventory. It neither downloads nor
unpacks the ZIP, launches a process, exposes an MCP ability or declares a
runtime ready. Synthetic archive tests exercise corruption and unsafe entry
cases with a private test-only digest override; production callers cannot
supply their own "trusted" hash. This guard must run before any future
streaming extractor or site-specific manifest HMAC is issued.

This **does not unblock an update from beta.140 yet**. The next step is a
privileged durable chunk downloader, secure streamed extractor, private
storage/web-access preflight, exclusive lock and atomic promotion with a
post-install live Chromium verification. Keep the existing bundled fallback
until those gates are demonstrated on Hostinger.
