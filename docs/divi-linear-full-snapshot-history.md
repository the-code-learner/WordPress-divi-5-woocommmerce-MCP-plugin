# Divi 5 linear full-page history (merged PR #123)

**Status (11 December 2026):** complete-snapshot history (PR #123), historical PHP/GD PNGs (PR #129) and optional SHA-256 verified Go CSS-subset PNGs (PR #130) shipped in official **beta.109**, installed via `update-self` on Hostinger after green CI. Live draft #259 confirmed three full commits, an independent copy-commit restore (`snap:266` from `snap:260`) and historical PNGs distinct from current-page PNGs. The real Chromium rendering blocker remains open; journal capture is not transactionally crash-proof and >10,000-entry cleanup is tracked in issue #128.

## Core rule: a commit is a full copy, never a patch or branch

Each successful WordPress/Divi page edit is recorded with the **complete
serialized native `post_content`**, title and excerpt, as a new independent
snapshot. Once a page has a version history, ordinary edits continue to be
recorded even when the editor removes *all* Divi blocks: the transitional
plain/empty page remains a valid complete snapshot. A commit has a unique ID, SHA-256 checksum, timestamp, actor,
source Ability/editor where known, and pointer to the previous snapshot.
The page's current content is the most recently saved version.

```text
snap:101 — page created (100% of original native Divi blocks)
    |
snap:102 — editor A saves (100% of page, not just changed fields)
    |
snap:103 — editor B saves (100% of page again)
    |
snap:104 — user restores snap:101 (NEW full copy; snap:102/103 stay)
```

**No branches are required or created.** The line above is illustrative;
IDs are WordPress internal snapshot-post IDs and differ on every site.

Snapshot data is stored in a private, unlisted **WordPress custom post type**
(`mcp_divi_snapshot` with public/front-end/REST discovery disabled),
not external Git, not a remote service, and not custom database tables.
Data is integrity-checked, optionally zlib-compressed, and Base64-encoded
for robust WordPress storage. No external binaries are needed.
The feature also lists pre-existing native WordPress revisions as
`wp:REVISION_ID` references, preserving the existing site history
even if our own journal was not enabled at the time.

A limit of **8 MiB of UTF-8 snapshot JSON** per commit prevents unbounded
single-request storage and decompression; pages beyond that budget
must report an unavailable/failed history capture rather than pretending
the commit was saved. No automatic history pruning is enabled yet.
Snapshots can therefore consume significant database/backup space on sites
with many edits. **Published beta.109** currently removes at most 10,000
snapshots synchronously during permanent page deletion; very long timelines
can leave private orphaned copies. **Development PR #133, not yet included
in the beta.109 release**, replaces that bound with one 100-ID synchronous
batch, a durable per-page pending marker and repeated 100-ID cleanup via
local WP-Cron. If scheduled tasks are disabled/missed, an administrator's
next dashboard requests resume one batch each; an inactive site without
working cron or administrator visits still needs operational intervention.
Stale events must not remove history for an existing page. Existing
orphaned copies from deletions before the new marker existed cannot be
automatically recovered by this queue. Further fault-injection, concurrent
cleanup and capture-gap reconciliation remain in [issue #128](https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/issues/128).
Do not claim crash-proof atomic capture or automatic recovery without a
future administrator visit when WP-Cron is unavailable.

## WordPress dashboard flow

1. Open **Pages** or **Posts** in WordPress and click the **Divi versions**
   row action, or open the editor's **Divi version history** sidebar box.
   The timeline loads up to 50 entries at a time; **Older versions**
   fetches the next slice without loading old snapshots into PHP memory.
   **Latest versions** returns to the newest commits. No saved version
   is discarded merely because it lies beyond the first 50.
2. Open **Tools → Divi page versions** for that page (the editor box
   provides the page-specific link). Click a dated version in the list.
3. See a read-only authenticated **frontend preview of the saved
   Divi block content**, with phone/tablet/desktop width selectors and a
   basic current-versus-saved summary. This is the human's own WordPress
   browser session, not a remote screenshot service.
4. Choose **Confirm: restore as new version**. A nonce, current page
   permission, existing draft/pending status, exact content document token
   and full title/content/excerpt SHA-256 fingerprint are rechecked.
5. The selected entire snapshot is copied back into the live draft and
   **another complete snapshot is recorded**, even if the selected content
   is identical to current content. Old commits remain intact.
   A stale preview cannot silently overwrite a page changed in the
   meantime: it receives a conflict/error and requires another review.
   The frontend preview link has an **absolute 10-minute expiry** and
   is bound to the authenticated WordPress user's nonce session.

The frontend preview substitutes the historical main-query post
content/title/excerpt and (before WordPress `do_blocks()`) the
main-page `the_content` filter in that authenticated request.
A theme, Divi global preset, external file or third-party component can
read its own *current* global state. It is not a time machine for the
entire site and should not be misrepresented as a standalone screenshot
returned to an MCP agent. The site's real Chromium on-host renderer
currently fails under Hostinger's virtual-address ceiling. A separate
agent-visible image mode can render the **saved** native Divi attributes
via the bundled Dompdf/GD PHP CSS subset (when GD/DOM are available),
without fetching the authenticated human preview URL or editing the live
page. It includes the selected full-content SHA-256, revision reference,
Base64 PNG and explicit `css_subset_only`/`is_browser_screenshot=false`
metadata. The new historical Go mode can also render the selected saved
native Divi content, but only when the hash-pinned bundled Go executable
can run on the WordPress host. Its response is labelled
`render_method=bundled-go-webengine`, `css_subset_only`,
`is_browser_screenshot=false` and `requires_native_process=true`.
The caller selects `engine=php` (default, no native process) or `engine=go`;
unsupported engine values fail closed, and unavailable Go explicitly
reports its capability failure rather than falling back without consent.
Both renderers reject native content above their 1 MiB input budget;
the journal can preserve larger 8 MiB entries without claiming images
are available. Rendering a revision does not append a history commit.
Neither CSS subset image is visual-fidelity acceptance for Chromium.

The first version restricts **restoration to draft/pending pages**,
consistent with existing MCP authoring constraints; it can list and
preview other editable page states. For a published page, create/review
a separate draft workflow before replacing published content.

## MCP Abilities

All calls require effective live **WordPress user `edit_post`** rights
and, for MCP, the authorized user's optional capability restriction
ceiling. No per-client permission profile, new administrator approval
per ordinary action, or mandatory design style catalogue is introduced.

| Ability | Input | Result |
| --- | --- | --- |
| `divi-history-list` | `post_id`, optional `limit <= 50`, `before_id` cursor | One keyset-paginated linear slice, `has_more`, `next_before_id`, source/actor/timestamp/checksum (legacy hashes resolved on get), current document token and full fields SHA |
| `divi-history-get` | `post_id`, `revision_ref`, optional `include_content=true` | Complete saved Divi document if specifically requested, otherwise bounded metadata |
| `divi-history-diff` | `post_id`, `revision_ref`, optional `compare_to_ref` | Read-only title/excerpt/content change flags, SHA hashes, byte counts and per-module-type counts |
| `divi-history-preview` | `post_id`, `revision_ref` | Short-lived authenticated frontend URL **for a human**; not server-generated pixels for the agent |
| `divi-history-image-preview` | `post_id`, `revision_ref`, optional bounded `width`/`height`, `engine=php` (default) or `engine=go` (new follow-up) | Agent-visible Base64 PNG from the saved Divi content. PHP/GD never spawns a native process; Go uses the pinned on-host binary. Both are CSS-subset approximations, never Chromium screenshots or live-page writes. |
| `divi-history-restore` | `post_id`, `revision_ref`, `expected_document_token`, `expected_fields_sha` | Draft-only full copy and a new commit ID; previously saved snapshots preserved |

Version listings read only ID/date/author metadata and snapshot postmeta,
not the full compressed page content; older pages are reached by passing
the returned positive `next_before_id` to `before_id` until
`has_more=false`. A history can contain many thousands of snapshots
without a hard 50-version visibility limit.

A version reference is `snap:1234` (our journal) or
`wp:5678` (native WordPress historical revision). Only revisions
whose original parent matches the authorized page are accepted.

## Two editors / concurrent edits

Both **successful** saves are retained as complete page states in the
same linear timeline, independently of who wrote them. There is no
branching or merge tool. The current page is the latest successful
persisted edit; restoring an older one adds a new latest commit.

The existing Divi MCP authoring API already requires a
`document_token` so an agent's outdated request is normally
**rejected, not persisted**. A rejected request creates no snapshot;
the agent must read the newest document and save again. Native WordPress
writers that use the standard update hooks are recorded even without
using MCP. That capture is best-effort if an external plugin bypasses
those hooks. Normal `wp_update_post` and post-update hooks are not a
transactional SQL CAS; simultaneous saves and storage failures still
need testing before claiming a zero-loss guarantee.

## Scope of a "complete page"

The full *native serialized Divi page content* is saved, including every
current module/block attribute embedded in `post_content`.
Page title and excerpt are also saved. Attachments are referenced by
their existing WordPress IDs/URLs, not copied into history. External
global Divi presets, Theme Builder templates, WordPress options and
third-party data are **not** versioned by this first page-scoped feature;
the UI must never promise complete restoration of those external
dependencies.

## Acceptance and release restrictions

A disposable WordPress integration test now checks multiple full-page
saves, distinct user authors, older versions remaining readable, native
revision compatibility, stale-token/unknown-reference rejection,
authorized frontend URL generation, repeated restore producing new copy
commits, and subscriber access denial. It is included in ephemeral
WordPress/Divi/WooCommerce workflows before and after the pinned WP 7.2
upgrade. Core CI covers PHP syntax, unit tests, WPCS and plugin packaging.

The historical image follow-up is **not deployed to Hostinger** while CI, administrator
UX, WordPress storage integrity/security, source compatibility and
plugin review are pending. It does not modify any ongoing A/B/C/D
Chromium compilation workflow or release updater.
