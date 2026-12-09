# M5: safe WooCommerce simple-product draft workflows

**Development-only stacked branch based on M0 site fingerprint PR #52.**
This is not a beta release or a change to the authorized Hostinger site.
WooCommerce is not currently active on that Hostinger installation, so
the first real acceptance environment is disposable WordPress CI with
WooCommerce 11.3.1.

## Four new MCP Abilities

| Ability | Contract | Write? |
| --- | --- | --- |
| `woo-list-draft-products` | Paginate a bounded list of simple draft products editable by the current WordPress user (limit 1–20, page 1–1000) | No |
| `woo-read-draft-product` | Read editable name/descriptions and a last-read ETag for one **simple, unpublished** product | No |
| `woo-create-draft-product` | Create one WooCommerce simple product with **draft** status, **hidden** catalog visibility and name/descriptions only | New unpublished draft |
| `woo-update-draft-product` | Replace **only** name, long description and short description of a still-unpublished simple product, using `expected_etag` | Draft text only |

Every Ability requires the exact `expected_site_id` from
`site-describe`. Each permission callback and its directly callable
execute function recheck the *currently authenticated WordPress user*
for **both `manage_woocommerce` and `edit_products`**. Draft reads
and updates also require the native object-level `edit_post` capability
for the exact product ID.

Both WordPress administrators and genuine WooCommerce Shop Managers
can work with these drafts *only to the extent their WordPress role
actually permits*. Subscriber, anonymous, wrong-site and lost-role
access are denied. No impersonation or persisted OAuth grants exist.

## Boundaries and safety

- Only **simple** WooCommerce products in **draft** status are supported.
  Published, private, pending, grouped, external and variable products,
  variations and arbitrary custom post types are not editable here.
- The API **never publishes, sells, trashes, deletes or imports** a
  product. There is no order, checkout, customer, coupon, refund,
  shipping or other financial operation.
- No price, sale price, SKU, stock quantity, stock management flag, tax,
  shipping, variation, image, category or arbitrary metadata input is
  accepted; fields outside name/descriptions are not modified by the
  draft update call.
- New draft products are explicitly hidden from the catalog. This
  sets WooCommerce's usual **product visibility taxonomy term** during
  creation; it does not create a visible/for-sale product.
- Maximum 255-byte name, 64-KiB description and 8-KiB short description.
  WordPress text and HTML sanitizers apply, with actual WooCommerce CRUD
  controlling persistence. No raw SQL or direct product postmeta writes.
- ETag is a SHA-256 digest bound to the exact site and product ID, status,
  draft text, SKU, price, visibility, stock and WooCommerce modified time.
  The caller must pass the last-read `expected_etag` for updates.
  A stale value rejects the update. A second preflight immediately
  precedes the native WooCommerce save.
- **No transactional compare-and-swap is guaranteed.** Independent
  concurrent WordPress writers can still race a WooCommerce save. This
  API does not claim that ETag checks are an atomic write lock.
- Read/list Abilities are annotated read-only. Creation is a new,
  unpublished write. Updating a draft is marked as a destructive
  replacement and non-idempotent, not misrepresented as read-only.
- Draft create/update emit success status only through the existing
  `Audit\Logger` seam, never content, credentials, prices, or customer
  records. Persistent storage requires the separately stacked M0 audit PR.

## Acceptance

- PHPUnit asserts bounded input fields, exact site requirement, truthful
  write annotations and direct unprivileged callback denial.
- Disposable WordPress with WooCommerce tests draft create/read/update,
  persistence of sanitized text, stale ETag rejection, list visibility,
  hidden catalog and empty price/SKU/stock, wrong site, subscriber denial,
  Shop Manager draft authoring and exclusion of published products.
- CI runs once before and once after a disposable WordPress 7.2 upgrade.

No WooCommerce extension-specific support or external payment/API
integrations are implied by this narrow product workflow. M5 still
requires audited publication, variables/variations, inventory, pricing,
orders, customers, shipping, coupons and refund approval workflows.

## Beta release gate

Any packaged version containing these new capabilities must first be
released as `X.Y.Z-beta.N` and tested on an authorized WooCommerce
staging installation **before any stable release**. Do not treat the
Hostinger development site, where WooCommerce is not activated, as
proof that WooCommerce write features have passed production-like E2E.
