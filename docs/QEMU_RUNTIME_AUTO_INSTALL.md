# Automatic Chromium/QEMU runtime (development gate)

## Intended beta.143 behavior

The WordPress plugin does not own the browser binary lifecycle. After a code-only
plugin update, `QemuRuntimeAutoInstaller` detects the **exact** expected
Chromium159/CDP guest ABI and authenticated installed runtime. If the persistent
module is missing or outdated, WordPress schedules a background cron job.

1. Choose only the fixed, official, immutable release asset and independently
   pinned SHA-256. A request cannot supply a URL, SHA, path, arbitrary executable
   or command.
2. Transfer a small HTTPS `Range` chunk per cron invocation; require `206`,
   exact `Content-Range`, length and total, then append to a private partial
   download. This is resumable after a PHP request ends or a worker exits.
3. Before **each** extraction step, verify the entire official archive SHA-256
   and inspect ZIP traversal, symlinks, member types and size limits. Stream
   at most 16 MiB of decompressed bytes per cron invocation, resume an
   interrupted `.partial` member from disk, and require its CRC32 to match
   the member CRC authenticated by the pinned ZIP SHA-256 *before* recording
   SHA-256 metadata or signing any installed binary.
4. Sign the completed manifest with the WordPress site's auth salt and
   atomically activate the entire runtime directory. The runtime resolver
   re-hashes the files and rejects an unsealed, missing or tampered module.
5. Keep the module in a private sibling of WordPress document root, not in
   `wp-content/uploads` or the plugin directory. Subsequent code-only
   plugin updates can leave this immutable module untouched.
6. If a previously installed module fails verification, quarantine it once
   and begin a clean installation. A corrupted downloaded archive is discarded,
   never executed or treated as installed.

The standard `get-status` ability exposes `runtime_module` with
`phase`, `downloaded_bytes`, `download_total_bytes`,
`files_installed`, `current_file_bytes`, `runtime_abi` and sanitized `error_code`.
There is no manual file-upload or separate Chromium-update action.

## Current immutable source and future optimization

At the time this code was authored, **the only published, signed-off
downloadable runtime source is the full official beta.142 release ZIP**
(195,546,649 bytes); we extract solely its Chromium/QEMU members. We have
separately built experimental ~175 MB runtime and ~20 MB plugin ZIPs in CI
(PR #226), but those are not yet immutable published release assets. When the
official runtime-only asset is published, pin *its own* digest and guest ABI
in a coordinated installer update, then switch the download to ~175 MB.

## Hard release gates

Do **not** release a 20 MB beta.143 on the strength of the unit tests alone.
Before requesting a user to update beta.140, prove on Hostinger that:

- GitHub redirects support `Range: bytes=...` with WordPress
  `wp_safe_remote_get`, including retries and partial interruption.
- The private directory is writable **outside the web-accessible root**,
  WordPress cron progresses without blocking ordinary site requests,
  available disk space suffices and ZipArchive can stream the guest disk.
- The exact SHA-256, full manifest, mode bits and rehashing pass;
  a real nonwhite Chromium screenshot works after persistent activation.
- The upgrade does not lose WordPress/plugin connectivity. Without a
  pre-update migration bridge, removing beta.140's bundled browser can cause
  a *temporary screenshot outage* while the module downloads. Never claim
  zero downtime without a separately verified bootstrap/migration step.
- On blocked networking, unavailable disk, missing ZipArchive or a failed
  integrity check, the installer must remain fail-closed and report a
  neutral status instead of executing untrusted bytes.

The module is versioned by pinned SHA + guest ABI, **not** by the WordPress
plugin version alone. New features that change guest CDP require an explicit
new pinned source; ordinary PHP/API updates should reuse the existing module.
