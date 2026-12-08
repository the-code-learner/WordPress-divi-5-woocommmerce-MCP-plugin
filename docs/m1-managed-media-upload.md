# M1 experimental managed media upload — beta-only development

**Status: experimental branch stacked on PR #53 (protected uploads reader)
and PR #52 (site identity). Not merged, published, or installed on the
authorized Hostinger test site. Stable 1.3.0 remains unchanged.**

This slice adds **small public image files only** to a dedicated
\`wp-content/uploads/mcp-bridge-managed/\` directory, not arbitrary
filesystem management and not WordPress attachment/media-library records.

## Policy and four MCP tools

The WordPress administrator must explicitly enable a **separate** checkbox
under Settings > MCP Bridge > *Managed media uploads (experimental)*.
It is OFF by default, independent of protected filesystem reads.

Every MCP Ability permission callback and its direct PHP execute callback
recheck the **current WordPress user** for \`manage_options\` AND
\`upload_files\`, require the exact matching \`expected_site_id\`, and
require the live opt-in flag. Disabling the checkbox or downgrading an
administrator's capabilities blocks the next chunk or commit.

- \`fs-upload-start\`: filename, total bytes (1–4 MiB), exact whole-file
  SHA-256, site ID. Issues a random 128-bit \`upload_id\` for one user,
  one site and a 15-minute window.
- \`fs-upload-chunk\`: upload ID, strict Base64 data (1–64 KiB), exact
  sequential byte offset, SHA-256 of decoded chunk, site ID. A locked
  staging file enforces offsets and rejects ordinary duplicate/replay
  chunks. The client can retry by inspecting the last successful offset.
- \`fs-upload-commit\`: upload ID and site ID; checks completed length,
  full-file SHA-256 and \`getimagesize\` reported MIME/dimensions. Supports
  **PNG, JPEG (.jpg only), WebP**. Maximum 6000×6000 dimensions or
  16 million pixels. Installs via same-filesystem exclusive hard link,
  never replacing a preexisting destination. Deletes the transient
  session after success; a second commit fails.
- \`fs-upload-abort\`: revokes only the caller's uncommitted session and
  removes its stage. Does not delete final media.

Filenames are strictly alphanumeric with dashes/underscores and a single
lowercase extension. No slashes, dots apart from the final extension,
secret-like strings, PHP, SVG, ZIP, scripts, HTML, shell files or custom
arbitrary path. The destination directory and local uploads root must
stay within the WordPress installation. Sensitive filenames are rejected.

**These are public files** under WordPress uploads. Do not send customer
data, passwords, private documents, API keys, or credentials. The
staging area is also located under the uploads tree and should not be
treated as a private data store. No arbitrary URL import or remote
fetching occurs, which avoids SSRF in this initial M1 upload slice.

## Failure and concurrency policy

- A session is tied to one WordPress user, site, requested filename, final
  byte size and whole-file hash. It cannot change destination mid-stream.
- The staging file is created exclusively, with a unique random name.
  Consecutive writes use an advisory file lock and compare the actual
  file size, not only a client-supplied offset.
- A final hard link returns failure on filesystems that do not support
  it. There is deliberately **no unsafe rename fallback**, since
  ordinary rename can overwrite an existing destination.
- A 15-minute transient expiry is enforced even if cached state lingers.
  An hourly WP-Cron task opportunistically removes stale hidden stages
  older than one hour. WordPress cron is not a real-time expiry engine.
- Hostile concurrent local processes capable of swapping directory
  names or symlinks are not completely defeated by PHP's \`realpath\`,
  \`stat\` and \`flock\` checks. Truly race-free POSIX \`openat\` /
  \`O_NOFOLLOW\` file operations are not directly exposed by core PHP.
  Filesystem threat modeling and hosting review remain release gates.

The upload has **no per-operation browser approval**; it uses opt-in,
role checks and limited public media destinations. It is not equivalent
to the one-time admin approval for plugin self-updates. External audit
persistence also depends on the separately stacked M0 audit PR.

## Test and release gates

Unit contracts reject traversal, executable/dangerous filenames, unbound
site IDs, and unauthorized direct callbacks. Disposable WordPress/Divi 5
integration writes a small PNG in two Base64 chunks; checks checksums,
wrong sites, non-admin users, replayed offsets, incomplete commit,
no-overwrite behavior, disabled-by-default option, abort and session reuse.
CI repeats before and after the disposable WordPress 7.2 upgrade.

The authorized Hostinger development site presently runs MCP Bridge
1.3.0. **Do not deploy this PR there before GitHub CI and review pass.**
A future distributable build containing this feature must use a
\`-beta.N\` prerelease tag/version and GitHub's prerelease flag, never
a stable tag or public stable channel without prior beta acceptance.

This PR must stay in draft until CI, security and compatibility reviews
pass. It does not publish a release or mutate any connected site.
