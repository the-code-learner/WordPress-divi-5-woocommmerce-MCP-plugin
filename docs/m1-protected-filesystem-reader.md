# M1 protected filesystem reader: first vertical slice

**Status:** development branch stacked on M0 site identity. This is not a
production-ready universal filesystem manager, and no deployment occurs here.

## Available read-only Abilities

All new tools are in the existing `divi5-woocommerce-mcp/` namespace:

| Ability | Contract | Requirement |
| --- | --- | --- |
| `fs-capabilities` | `root=uploads`, root availability, explicit read/write availability and size limits | Authenticated WP user with `read` |
| `fs-list` | Paginated listing of safe directories/files, max 100 results and at most 10,000 retained names | `manage_options` + exact `expected_site_id` |
| `fs-stat` | Type, size and bounded SHA-256 | Same |
| `fs-read-text` | UTF-8 chunks up to 64 KiB, byte offsets and checksums | Same |
| `fs-read-chunk` | Base64 media chunks up to 256 KiB, offsets and checksums | Same |

The filesystem feature flag is **disabled by default**. An administrator
must enable **Settings > MCP Bridge > Protected filesystem reads** before
any file read can succeed. Disabling it takes effect on the next request,
including direct execute callbacks.

Use `site-describe` to obtain the target `site_id`. Every filesystem read
requires `expected_site_id` in JSON Schema and checks the same site ID,
`manage_options` and the live opt-in flag in the execute callback. Passing a valid ID is **not**
sufficient: WordPress user permissions are independently checked each time.

### Conservative file policy

The root is the local `wp_get_upload_dir()['basedir']`, but only if its
real path is inside the canonical WordPress `ABSPATH`. All read requests
accept **uploads-relative paths** (for example `2026/12/example.jpg`),
never absolute server paths.

- Deny traversal (`..`), dotfiles, hidden paths, backslashes, embedded control
  characters, URL/path wrappers, percent-encoded paths, unexpected separators
  and detected symlinks.
- Deny names indicating credentials, secrets, backups, database exports,
  tokens, sessions or private material. Never read Core, plugins, themes,
  `wp-config.php`, `.env` or WordPress root files in this first slice.
- Text: `.txt`, `.md`, `.csv`, `.json`, `.xml`.
- Binary: `.png`, `.jpg`, `.jpeg`, `.gif`, `.webp`, `.avif`, `.pdf`,
  `.mp3`, `.mp4`, `.webm`. ZIP/PHP/SVG are not exposed.
- Max total file size: 25 MiB. Server-side SHA-256 checks before and after
  each read detect ordinary mid-transfer mutations; clients should verify
  the returned full-file checksum across chunks.
- Unexpected storage setups (including uploads roots outside ABSPATH,
  symlinked mounts and unavailable upload directories) fail closed.

This is a defense-in-depth policy, **not a proof against all filesystem races**:
PHP's regular file APIs cannot guarantee an atomic no-follow open across
hostile concurrent local processes. Broader file access, stronger file-handle
identity, upload/download links and write operations require additional M1
work and threat-model review.

## Transfer / UX limitations

The current binary mode uses inline Base64, which depends on MCP client
output limits. It does not silently assume ChatGPT supports arbitrary
attachment-to-Ability file upload, streaming resources or signed URLs.

Upload sessions, chunk upload commits, HTTPS import with SSRF filtering,
MCP resources and signed download URLs are **not implemented yet**.
All filesystem operations in this slice are read-only and no uploaded or
remote files are modified.

## Release and tests

The unit tests cover path traversal, sensitive names, extension boundaries,
directory-prefix confusion, mandatory site preconditions and direct
unauthorized callbacks. GitHub CI and disposable WordPress integration tests
must pass before merging; a real multi-client OAuth + filesystem end-to-end
transfer exercise is still required for M1 acceptance.

No live WordPress site or hosting filesystem is modified by this work.
