# Security Policy

## Maintained releases and support boundaries

MCP Bridge uses stable and numbered beta GitHub release channels. As checked
**11 December 2026**, the latest published **stable release is 1.3.0**, and
**1.4.0-beta.108** is the latest published **prerelease**. The beta channel is
for evaluation and is **not a production-security certification**. Older
releases may lack security fixes. Do not treat successful GitHub Actions
experiments, draft pull requests, or release-candidate metadata as supported
WordPress installations.

The authorized Hostinger development installation is on beta.108; its bundled
Chromium 159 fails before raster startup with SIGTRAP under a 2–4 GiB
`RLIMIT_AS` ceiling. Experimental Chromium variants A/B/C disable the V8 heap
sandbox; variant D changes PartitionAlloc reservations. **None is approved for
untrusted WordPress content or automatically deployed to hosting.** A passing
`--version` test is not a security or rendering acceptance test.

## Privately reporting a vulnerability

Do not publish exploitation details, tokens, private URLs, customer data or
proof-of-concept attacks in a public GitHub issue. Use the repository's GitHub
**private vulnerability reporting** entry if it is enabled. Otherwise contact
the repository owner by an existing private channel before disclosure; do not
paste secrets into public Discussions, issues or pull requests.

A useful report identifies the affected release and component, a minimal
sanitized reproduction, security impact and any proposed mitigation.
Never include access tokens, authorization headers, private draft preview URLs
or data from customers.

## Current security principles

- External MCP Abilities must enforce a WordPress `permission_callback`, and
  delegated native WordPress capabilities are rechecked on every invocation,
  including direct callback paths. Tools → MCP permissions can narrow a user's
  access but cannot enlarge it. No independent per-OAuth-client permission
  profiles or extra administrator gate on every action are a product requirement.
- OAuth authorization is implemented with Authorization Code and PKCE S256,
  user-bound token handling, revocation and protected-resource discovery on
  HTTPS WordPress sites; never publish credentials in an endpoint URL or logs.
- Draft editing and publishing use separate permission boundaries; inputs and
  outputs require strict schemas and validation.
- Local browsers operate on the **WordPress hosting server**, never in a
  visitor's browser or an external screenshot SaaS. An executable browser is
  optional for core MCP: hosting environments without compatible local
  process/address-space support can still use the explicitly labeled Go or
  PHP/GD CSS-subset fallbacks when their prerequisites are available.
- `divi-screenshot` requires genuine frontend pixels; a wireframe or CSS
  approximation must never be represented as a successful real screenshot.
- Protect same-origin/short-lived non-public preview authorization and deny
  arbitrary external screenshot URLs. No generic SQL, arbitrary PHP execution
  or unrestricted filesystem writes are exposed through this plugin.
- Minimize telemetry, logs and retained diagnostics. Optional pseudonymous
  telemetry is not anonymous by definition; separate remote telemetry handling
  must not be confused with remote page rendering. Consent policy needs review
  before WordPress.org distribution.
- Verify supply-chain hashes, Composer lock and dependency integrity;
  distinguish trusted release assets from research binaries and Divi CI test
  fixtures. Preserve sandbox hardening in approved runtime distributions.

See [architecture and current limitations](docs/documentation-index.md),
[rendering capability contracts](docs/divi-screenshot.md), and
[delegated authorization](docs/delegated-wordpress-authorization.md).
