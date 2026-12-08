# M3 native revisions for unpublished WordPress drafts

**Development-only stacked branch based on PR #57.** It does not merge
or deploy to the connected live WordPress installation.

## New MCP Abilities

All operations require the *currently authenticated* WordPress user to hold
\`edit_post\` on the exact draft post/page, and require the exact
\`expected_site_id\` obtained from \`site-describe\`. Revision ownership
is checked against the parent draft. No other post types, statuses,
autosaves, foreign revisions or unbounded file content are accepted.

| Ability | Contract | Effects |
| --- | --- | --- |
| \`wp-list-draft-revisions\` | Bounded list of native WordPress revision IDs, creation/modified times, content fingerprints and \`readable\` limit hints | Read-only |
| \`wp-read-draft-revision\` | Read a single native revision title/content and revision ETag; max 512-byte title and 256-KiB content | Read-only |
| \`wp-preview-draft-restore\` | Compare current draft with one revision, return current/revision ETags, title/content change flags and byte counts | Read-only |
| \`wp-restore-draft-revision\` | Replace **only title and body** of an existing post/page draft after matching both current \`expected_etag\` and \`expected_revision_etag\` | Reversible *draft-only* write |

The list is capped to 1,051 native revision records scanned per request
and at most 50 returned. Its \`offset\` is bounded to 1,000. The cap
protects PHP memory and query costs; high-volume history beyond this cap
needs cursor-based server-side filtering in a future version.

The revision ETag is a SHA-256 fingerprint bound to the exact site ID,
revision ID, parent post ID and title/content/state. The current draft ETag
comes from the existing draft workflow, so restoring a revision requires
the caller to **first preview or read the current draft**, then send
both valid fingerprints.

## Boundaries and caveats

- Never publishes, deletes, trashes, changes authors, creates roles,
  writes metadata, adds media or restores a different site's revision.
- Excludes **WordPress autosaves**: they can include incomplete edits and
  should not be automatically treated as an approved historical revision.
- Revision history availability depends on each WordPress site's native
  revision settings, plugins, and autosave behavior. The API does not
  fabricate revisions or enable disabled site revision history.
- Native \`wp_update_post\` applies WordPress's normal content sanitization
  and action hooks. The API enforces that the draft remains unpublished.
- The two ETag checks and duplicate immediate preflight are **not a DB
  transactional compare-and-swap**. An independent concurrent writer can
  still race a WordPress update, so a future version must add a stronger
  atomic write/WordPress post-lock strategy before promising guaranteed
  conflict-free editing.
- Auditing calls the existing \`Audit\Logger\` seam, storing only safe
  success/error status metadata when the separately stacked M0 audit PR
  is deployed. No body text, secrets or revision contents are logged.
- WordPress REST or browser auth is not bypassed; MCP delegates the
  actual current user's WordPress capabilities per call.

## Acceptance

PHPUnit asserts native Ability schemas, mandatory site/post/revision IDs,
two ETags, mutating/read-only annotations and direct unprivileged denial.

Disposable WordPress CI creates native WordPress revisions using the
private fixture helper (never exposed as MCP), proves list/read/preview,
restores both a post and page draft without publishing, checks old-token
conflicts and wrong revision fingerprint, and rejects wrong-site,
foreign-parent, subscriber and published-document access.

CI repeats against the pinned Divi 5/WooCommerce test environment before
and after updating the disposable WordPress site to WordPress 7.2.

Do not merge or deploy before CI and security review. A passing test does
not prove correct behavior on every nonstandard hosting/plugin setup.
