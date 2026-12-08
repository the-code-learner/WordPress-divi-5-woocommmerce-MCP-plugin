# M3: WordPress post/page draft workflows (first writable slice)

**Development-only stacked branch based on PR #52 site identity.** This is
not deployed to any WordPress site. Publishing, deletion and arbitrary
WordPress writes remain outside the scope of this PR.

## New MCP Abilities

- \`wp-list-drafts\`: bounded list of editable **draft** posts or pages only,
  metadata/ETag, optional offset 0–10,000 and limit 1–50. Users who lack
  \`edit_others_posts\` / \`edit_others_pages\` are restricted to their own
  drafts; results are also filtered per object by \`edit_post\`.
- \`wp-read-draft\`: read a single draft's title and content (up to 256 KiB),
  status, author-independent document ID, UTC modification time and
  content fingerprint. Requires per-document \`edit_post\`.
- \`wp-create-draft\`: create a **draft** post or page owned by the current
  WordPress user. Requires \`edit_posts\` or \`edit_pages\` for the type.
  Uses native \`wp_insert_post\` and WordPress's normal content sanitizers,
  filters and KSES policies.
- \`wp-update-draft\`: full title/content replacement using native
  \`wp_update_post\`. The current authenticated user must pass \`edit_post\`
  and the draft must still be a draft. The caller supplies the last-read
  \`expected_etag\` (SHA-256 of the current site, post ID, title, content,
  status and WordPress modified timestamp). A different ETag fails closed.

All Abilities require exact \`expected_site_id\` from \`site-describe\`,
checking the current WordPress user at permission callback **and again
inside each direct execute callback**. Titles are bounded to 512 UTF-8 bytes
and content to 256 KiB per post. No arbitrary postmeta, taxonomies,
custom post types, customer orders or user/capability changes are accepted.

## Intentional safety boundaries

The only writable state is an unpublished WordPress draft of type \`post\`
or \`page\`. No publish, private/future status switch, revision restore,
deletion, trash, plugin/theme update, custom post type or media upload tool
is introduced.

The ETag check is a **best-effort preflight guard against stale updates**,
not a transactional compare-and-swap. WordPress's \`wp_update_post\` does
not provide an atomic revision lock across unrelated concurrent writers.
Browser-native post locks, robust revision conflict handling and an
auditable/approvable publish workflow require subsequent M3 work.

The draft create/update methods call \`Audit\Logger::record\` with
allowlisted success/error states only; no titles, post bodies or credentials.
This hook becomes persistent only once the separately stacked M0 audit PR
is included.

The read/list tools have a narrower scope than general WordPress content
search. Drafts exceeding the response size limit need an alternative
chunk/section API later; published posts and other post statuses are
intentionally excluded rather than silently exposed.

## Test coverage

- PHPUnit registration tests verify read/write annotations, exact-site
  schemas, title/content bounds and absence of publish/trash/delete tools.
- Disposable WordPress/Divi/Woo acceptance tests create both a post and a
  page draft, read them back, modify them with ETags, reject stale tokens,
  ensure drafts remain unpublished, reject wrong sites, unrelated
  post types, published documents, subscribers and direct callback abuse.
- CI repeats the tests before/after updating the disposable WordPress site
  to WordPress 7.2.

The full M3 roadmap still includes media, published pages, post revisions,
settings, users, roles, cron, cache, backups and multisite. This first
slice is deliberately limited to safe drafts.
