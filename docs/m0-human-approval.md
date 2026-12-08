# M0: Explicit WordPress administrator approvals for MCP self-updates

**Status:** development-only stacked branch based on PR #52 and the delegated
WordPress permission foundation in PR #51. This feature is **not deployed**.

## Two-phase workflow

The three additional MCP Abilities provide a guarded alternative to the
existing self-updater:

1. \`request-self-update-approval\` receives **exact**
   \`expected_site_id\` and \`expected_version\`; checks the current user's
   \`update_plugins\` permission, the site fingerprint, and that GitHub
   updates are enabled. It creates a 10-minute **pending** request.
2. The **same** WordPress user signs into **Settings > MCP Bridge** and
   reviews the pending expected version. The user must click **Approve**
   on the WordPress screen. An \`admin-post.php\` handler checks the
   WordPress session nonce, \`manage_options\`, \`update_plugins\`, site,
   request ID, expiry and pending state. MCP cannot call this admin
   confirmation route using a tool request alone.
3. \`get-self-update-approval\` (read-only) reports \`pending\`, \`approved\`
   or \`expired\` to the same authenticated user.
4. \`update-self-approved\` requires the exact site fingerprint, version,
   and approval ID. It **atomically consumes** an approved matching record
   before executing the existing self-update source/version guards.

A given WordPress user and site have **at most one pending/approved update**
at a time: requesting again replaces the previous record and invalidates the
old request. The record expires after 10 minutes even if the request remains
in the database. A version mismatch, role downgrade, wrong site, expired
request, second consumption or absent admin approval is denied.

WordPress options are used as the durable, non-autoloaded state store, keyed
by a hash of site and user. The approved state transition is an atomic
compare-and-swap on the stored value. The single-use claim uses an atomic
conditional DELETE (both option name and previous value). WordPress cache
entries are invalidated after each direct DB transition.

Only metadata (user ID, site ID, expected version, status and expiry) is
stored; **OAuth tokens, passwords and session nonces are not recorded**.
The randomly generated approval ID is not a bearer grant: the current
WordPress user's permissions and site identity are revalidated on every
operation.

## Important boundaries

**The original \`update-self\` Ability is still callable by users who hold
\`update_plugins\`, without this new approval flow.** This is intentional
legacy v1.3.0 compatibility, NOT full enforcement of mandatory confirmation
for all update calls. The separately stacked [mandatory-approval hardening](m0-mandatory-update-approval.md)
PR migrates that legacy path to a central approval precondition. Only
this combined stack closes the bypass, and it introduces a breaking input
contract for v1.3.0 clients; this base PR still has the old behavior.

The approval is bound to the consenting WordPress user and site. Binding
to a specific **OAuth client_id** requires the upstream client/grant
integration that remains outside this development slice. Same-user clients
can observe the same approved operation ID, but cannot approve it through
MCP. Role downgrades prevent subsequent consumption even after approval.

The existing \`Audit\Logger\` hook receives sanitized state transitions.
Persistent, retention-managed audit storage is NOT part of this block.

Approval is not proof that the GitHub release exists or is safe:
\`SelfUpdater::update_self\` still checks the exact release, official
download URL and installed version before invoking the WordPress upgrader.
No live package is installed by the tests or by this implementation itself.

## Test coverage

- PHPUnit registration contracts enforce one-time guard inputs, read-only
  vs destructive metadata, and direct unauthenticated callback denial.
- Disposable WordPress integration requests an approval, verifies that
  execution before admin approval is refused, simulates the server-side
  admin transition as the matching user, rejects the other user and wrong
  site/version, and verifies exactly-once consumption.
- Integration runs before and after the disposable WordPress 7.2 upgrade.
- A real browser click/nonce workflow and multi-client OAuth attack suite
  remain release acceptance gates. A PHP method call in CI is **not** evidence
  of completed browser E2E.

No branch here updates, deploys or modifies any production site.
