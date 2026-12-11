# RFC: Git-like Divi 5 document history for autonomous MCP editing

Status: **proposal / not implemented**. Prepared 11 December 2026 after
inspecting JHMG AI Editor for Divi 5 v4.20.0's distributable source and
the MCP Bridge v1.4.0-beta.108 code. This RFC is intentionally **additive**:
it does not narrow supported Divi runtime schemas, mandate recipes/design
languages, introduce per-client permissions, create mandatory per-action
administrator approvals, or modify any Chromium build.

## Decision and non-goals

Build **WordPress-native, Git-inspired version control**, *not an actual
Git repository or executable*. Git concepts are immutable commits, parents,
a current HEAD, diff, checkpoint/tag, revert-as-a-new-commit, and optionally
isolated draft branches. No shell, external API, SaaS, visitor browser or
binary download is necessary. A Divi 5 document remains ordinary, editable
`post_content` WordPress block markup.

The feature must permit **arbitrary supported registered Divi modules and
runtime-discovered attributes**, including future provider extensions.
Aesthetic recipes and design style kits can be suggested, never imposed as
fixed creative constraints. Security validation must still follow WordPress
capabilities, explicit user-level MCP permission ceilings and proven runtime
attribute/schema constraints.

## Evidence: JHMG v4.20.0 (attached public distributable, source inspected)

The competitor is **not just a prompt/skill pack**. Its 10 design languages,
40 style kits, ~75 section recipes and deterministic checker accompany
real MCP/REST edits, surgical text edits, an optional suggestion/approval
mode and undo. Its `HistoryCapture.php` watches WordPress
`pre_post_update` and classifies source via current WP Ability, REST
route, application-password name or Divi builder. Its `HistoryService.php`
snapshots old `post_content`; `PageHistory.php` caps each snapshot at
**512 KiB**, the page's overall stored content at **768 KiB** and the
history at **10 items**. New versions use a custom history table with
`page_id`, per-page `version_id`, actor, source, timestamp, SHA-256
and full snapshot content; older post-meta history is migrated.

Competitor trade-offs relevant to our design:
- Snapshot is taken *before* `wp_update_post` (or in
  `pre_post_update`), so it reflects the replaced state but is not
  automatically a durable **successful-change** commit record.
- It stores **content only**, deliberately not a versioned post title;
  `restore` explicitly reports `title_restored=false`.
- Its assistant restore checks its LOCK policy and optional suggestion
  mode, but the examined restore entry point does **not** require a
  caller-supplied current `document_token`/HEAD hash. A stale agent
  can therefore request a whole-document restore without the same
  optimistic concurrency contract as our existing mutation API.
- It retains at most 10 snapshots and can trim further under its overall
  768 KiB budget. It is an undo system, not a branchable commit DAG.
- Its policy rejects newly introduced code modules, CSS and active
  markup even when Divi accepts such constructs. This is a deliberate
  product trade-off that our runtime-discovery authoring model should
  **not** copy as a blanket prohibition.

These are design observations from that exact ZIP, **not an allegation
that the plugin is vulnerable**. Provenance: locally inspected
`src/HistoryCapture.php`, `HistoryService.php`, `HistoryStore.php`,
`HistoryTable.php`, `PageHistory.php`, `LayoutGate.php` and
`CodePolicy.php`; no third-party PHP code is copied into this repository.

## What MCP Bridge already has (v1.4.0-beta.108)

- `src/Divi/DocumentModel.php` produces
  `document_token = sha256(post_id + '|' + post_content)`, and
  snapshot-scoped node handles for read/validate/mutate.
- `DocumentMutationEngine::mutate` and
  `RuntimeNativeWriter::mutate` validate the complete operation batch,
  require a current token and draft/pending/auto-draft status, invoke
  `wp_save_post_revision($post_id)` *before* `wp_update_post`, and
  return `revision_id` where available.
- `LayoutManager` and `NativeModuleManager` also request native
  WordPress revisions before successful native layout writes.
- These revision calls are **best-effort**: they can return null, and
  WordPress does not create revisions for auto-drafts, post types
  lacking revision support, or sites with revisions disabled. WordPress
  also prunes revisions according to site settings. We do **not** yet
  expose a coherent per-page MCP history, diff, tags, or safe revert.
- WordPress core creates revisions through its own flow and supports
  `wp_get_post_revisions` and `wp_restore_post_revision`; they are
  valuable for dashboard compatibility but do not alone guarantee an
  immutable independent audit chain.
- Plugin editing permissions remain those of the **authorized WordPress
  user** and their optional per-user MCP ceiling. No mandatory extra
  per-action approval or separate per-client privilege profile.

## Live read-only baseline on the authorized Hostinger test site

As part of this RFC (11 December 2026), a **read-only** call through the
connected WordPress `hostinger-ai/revisions-list` endpoint for existing
Divi 5 draft page **#231** (REST base `pages`) returned **27 distinct
native WordPress revisions** (IDs 232 through 258). This confirms that
WordPress already has useful versioned page content on this particular
installation; no history record, page content, settings, or status was
changed. The result does **not** prove these 27 revisions each map to one
individual MCP agent operation, nor that all metadata needed for a Git-like
commit exists. A read-only History MVP can immediately expose existing
revisions, while carefully labeling unknown source/commit metadata.
Other sites may have revision retention limits or disabled revisions.

## Versioning model

### Commit and HEAD

Conceptual, versioned schema (final storage choice to be tested under
WordPress 6.9+ and PHP 7.4+):

```text
DiviCommit {
  commit_id:    sha256(canonical immutable payload + parent commit id + namespace)
  document_id:  WP post id
  parent_id:    previous commit id (or null for root)
  revision_id:  optional WordPress core revision id (for compatibility)
  content_sha:  sha256(exact UTF-8 native post_content)
  source:       mcp | visual_builder | rest | other | restore | imported
  ability:      allowlisted MCP Ability name or null
  actor_id:     current authorized WP user id (not an OAuth client credential)
  timestamp:    UTC timestamp
  description:  short, optional, bounded agent commit message
  summary:      bounded semantic operation counts/kinds, no raw private content
  snapshot:     exact post_content + title + relevant allowlisted per-post Divi state
}
DocumentHead {
  document_id:  post id
  head:         newest immutable commit id
  content_sha:  current actual WordPress post_content hash
}
```

Actual storage should be **on-host WordPress data** only. Two approaches
must be evaluated in ephemeral integration before choosing:

- **MVP:** WordPress `revision` posts plus a bounded plugin-specific
  metadata ledger of provenance/commit identifiers. Benefits: native
  WP revision UI; limitations: host revision policy, no autosave/draft
  guarantee or independent immutable retention, externally deleted
  revision causes a missing snapshot.
- **Durable history:** plugin-owned append-only table with immutable
  snapshot (optionally compressed), parent hash, provenance and retention
  budget; use WordPress revisions additionally for normal admin UX.
  Benefits: reliable retention and ancestry across disabled WP revision
  settings; costs: schema migration, DB size, backups/retention, atomicity
  under concurrent writes and privacy/erasure obligations.

**Recommendation:** begin with read-only WordPress revision history and
diff; use integration tests to decide how to guarantee durable commits
before enabling agent `restore` or `branch`. Do not claim immutable
history if only native WordPress revisions are present.

### Commit admission

1. Only a **successful, persistent** post-content change becomes a
   commit; drafts and dry-runs never create one. No duplicate entries
   for semantically/no-byte unchanged writes or double WordPress hooks.
2. Own MCP saves carry an explicit bounded source context
   (`ability`, `actor_id`, operation summary), instead of inferring
   source from the call stack. Do not retain tokens or request bodies.
3. For other writers, a guarded `post_updated` listener can record
   `post_before` and `post_after` without modifying their save.
   WordPress's `post_updated` hook runs after the main database update;
   it does **not** by itself guarantee related meta has been written.
   Classify source conservatively as `other` when attribution is
   uncertain. External writes must never be blocked just for logging.
4. Prevent revision/history recursion, exclude revisions/autosaves,
   and bound per-page storage, query size and cleanup. Respect deletion,
   backup/export policies and WordPress retention expectations.
5. The migration/start point for existing Divi pages creates an
   explicitly labeled `baseline` **only after authorization**; it
   never claims to reconstruct earlier history or fabricated authors.

### Diff: Divi-aware, readable by agent and human

Normalize both snapshots with `parse_blocks` and the live Divi runtime's
module descriptors; compare module types, content, responsive values,
layout, colors, spacing, links, attributes, and relevant custom properties.
Give users a concise report such as:

```text
Section 1 / Row 1 / Text: content.innerContent
    "Welcome" -> "Welcome to our studio"
Section 1 / Row 1 / Text: decoration.spacing.margin.desktop.top
    "20px" -> "32px"
Section 3 / Button: added
```

This example is illustrative. **Current** snapshot-scoped handles are
derived from the `document_token` and ordinal, so they are not stable
node identities across commits. A diff must never assume equal handles
across snapshots: use stable Divi identifiers when runtime-proven,
otherwise use structural matching/subtree fingerprints and report
ambiguity. Fall back to a strictly bounded textual diff rather than
guessing which node moved. Diff must avoid exposing non-public post
content to unauthorized callers.

### Restore = revert commit, never destructive reset

Proposed user-facing pipeline:

1. `divi-history-list(post_id, limit)` — read HEAD and bounded
   checkpoint summaries; do not include entire HTML/text by default.
2. `divi-history-diff(post_id, base_commit, target_commit)` —
   read-only semantic/structural diff; a special `HEAD` ref can be
   used for a current snapshot, with strict bounds.
3. `divi-history-checkpoint(post_id, expected_document_token, message)`
   — optional named checkpoint of current authorized draft, no
   layout mutation; dedupe identical HEAD.
4. `divi-history-restore-preview(post_id, target_commit,
   expected_document_token)` — read-only compatibility/content-loss
   summary, provenance, permission, and merge-conflict preflight.
5. `divi-history-revert(post_id, target_commit, expected_document_token)`
   — **write** after strict token comparison, fresh capability and
   permission-ceiling checks, draft-only status, Divi runtime
   compatibility checks, no unfiltered publish side-effects. Create
   a **new commit whose content restores the requested old snapshot**;
   retain the intervening versions and return new token/commit id.

If HEAD or the underlying post-content hash changed after preview,
fail with `stale_document_token` / `history_conflict`. Do not
silently overwrite edits made in another browser tab, by the Visual
Builder, or another MCP client. The existing optimistic token check is
a necessary starting point but requires concurrency integration tests
to close a time-of-check/time-of-write race across PHP requests.

For an intact page with settings referencing shared Divi components,
a full post-content rollback cannot necessarily revert external
global presets/components. Report such dependencies; never promise
an entire site-wide rollback when only one post is versioned.

### Future isolated branches (not an MVP dependency)

A `branch` represents an **actual WordPress draft clone** with its
own post ID and commit lineage, not a Git worktree. The original
published page is not rewritten. User can compare the candidate to
the original and choose a validated merge/cherry-pick later, subject
to WordPress user's current rights and diff conflicts. No implicit
publish action, no mandatory extra admin approval.

## Security / correctness acceptance matrix

| Case | Expected outcome |
| --- | --- |
| Authorized user's draft, snapshot unchanged | Commit and diff list correctly; full native Divi attributes preserved |
| Same content persisted twice or WordPress hook double-called | One history commit (dedupe), not duplicate |
| Invalid runtime change rejected | No new content or commit |
| No WordPress revision support / auto-draft / revision pruning | Clear capability state; durable history only if plugin-owned retention is present |
| Second agent modifies page after first agent reads token | Stale token, no restore or lost update |
| Editor loses `edit_post` while page is open | List/diff/restore denied according to current rights and MCP ceiling |
| Existing published page | Read if authorized; write/revert requires draft workflow, not publish or direct published overwrite |
| Revert old version | New revert commit; original and intervening commits remain intact |
| Huge text/module trees, malformed blocks, invalid UTF-8 | Bounded and fail-closed; never fatal allocation or unbounded diff |
| Page with shared/global Divi components | Warn that page-content rollback does not revert external globals |
| WordPress delete/erase of a page/user | No orphaned private history or stale personal attribution |
| Public site with no shell/no browser | List/diff/restore API still works entirely in WordPress PHP/database |
| Bounded DB/backup quotas | Configurable count/size caps, explicit retention and safe prune semantics |
| External save or editor action while agent edits | Best-effort external provenance; no broken WP core save or invented actor |
| Cross-site/cross-post revision id | Reject before reading saved content; only revision belonging to authorized `post_id` |

## Implementation plan (separate reviewed PRs; no release today)

1. **Phase 0 — inventory/tests:** count actual WordPress revisions on
   ephemeral Divi 5 test drafts; test `wp_save_post_revision` on
   draft/auto-draft, retention, and present `revision_id` in all five
   save paths; validate permission and token guards.
2. **Phase 1 — read-only:** expose `divi-history-list` and
   `divi-history-diff` for current post + reachable WordPress revisions,
   with source attribution `unknown` when unproven, bounded responses,
   no new storage and independent no-browser tests.
3. **Phase 2 — reliable journal:** introduce an append-only, bounded,
   per-page on-host history ledger with confirmed commit semantics, explicit
   actor and operation metadata, deduplication, deletion/retention; ship
   migrations/backups only with integration coverage.
4. **Phase 3 — safe revert/checkpoints:** add read-only preview and
   draft-only CAS revert which creates a new commit; test retries,
   two simultaneous agents, rollback integrity, and whole-page vs
   per-module diff. No mandatory approval gate.
5. **Phase 4 — optional draft branches:** clone draft, compare,
   cherry-pick/merge with conflicts and a separate explicit publish path.

The MVP should **not** introduce a mandatory design recipe library, fixed
module allowlist, manually written CSS style rules or per-OAuth-client
capability profiles. No change to on-host Chromium rendering, Go/PHP
fallback or the release updater is needed.

## External references

- [WordPress `wp_save_post_revision()`](https://developer.wordpress.org/reference/functions/wp_save_post_revision/)
- [WordPress `wp_get_post_revisions()`](https://developer.wordpress.org/reference/functions/wp_get_post_revisions/)
- [WordPress `post_updated` event](https://developer.wordpress.org/reference/hooks/post_updated/)
- [WordPress `wp_restore_post_revision()`](https://developer.wordpress.org/reference/functions/wp_restore_post_revision/)
- [JHMG public plugin description](https://wordpress.org/plugins/jhmg-ai-editor-for-divi-5/)
