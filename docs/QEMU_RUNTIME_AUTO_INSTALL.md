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

## Immutable runtime-only source (beta.143 migration)

The plugin downloads the SHA-256 pinned **175,172,105-byte** module
`mcp-qemu-chromium159-runtime-v1.zip` from the official v1.4.0-beta.142
GitHub release. The reproducible canonical asset was built *twice* in CI
from the immutable, verified full beta.142 ZIP and has digest:

`f6a878021ba976e32e36eef0238d7a4a16095cb4a1514f4b67a536f4b18f8e69`

The sidecar has relative runtime paths and the fixed
`chromium159-cdp-fullpage-v1` guest ABI. The inspector rejects any
archive whose exact digest, size, member names, regular-file permissions
or required binaries disagree. A protected main workflow attaches it
once and never overwrites an existing release file. The code-only
plugin ZIP will be a separate ~20 MB asset on beta.143.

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
