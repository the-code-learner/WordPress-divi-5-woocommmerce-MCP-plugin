# Ephemeral WordPress + Divi 5 integration testing

This repository is PUBLIC. The owner has opted to distribute the verified
Divi 5.20.1 ZIP as a PUBLIC GitHub RELEASE ASSET. Release assets are available
to everyone; inspect applicable licenses and bundled third-party notices before
publishing. Never commit the ZIP to Git history, upload credentials/cookies/API
keys or publish site content. The workflow never deploys to a live WordPress site.

## What runs and what costs

The workflow uses only the standard GitHub-hosted `ubuntu-24.04` runner, limited
to 25 minutes per job. On PUBLIC repositories standard hosted runner compute
minutes are free and unlimited; larger runners and storage are not. This
workflow uploads NO artifacts, retains NO theme ZIPs and uses NO Actions cache.

Secret-free integration tests run for relevant pull requests, including forks,
with read-only GITHUB_TOKEN: they download the checksum-pinned PUBLIC Divi 5.20.1
release asset, install disposable WordPress/MySQL/Divi, check core MCP Abilities
and native Divi modules/layouts, then install pinned WooCommerce 11.3.1,
create disposable products and verify read-only product Abilities, upgrade to
WordPress 7.2 and rerun all checks.
Pull requests receive no GitHub repository secrets, credentials or Elegant
Themes account tokens. All containers and volumes are destroyed on completion.

For **trusted upstream `main` pushes** that touch plugin source, integration tests
or the workflow, CI automatically downloads the pinned public Divi 5.20.1 release
asset, verifies its SHA-256, installs and activates it, and performs the native
Divi integration smoke on WordPress before/after the disposable 7.2 upgrade.
This path explicitly ignores any private-source secrets. Fork PRs remain
secret-free but test against the public Divi asset. Release tags cannot trigger this workflow.

## WooCommerce catalog integration (read-only)

The ephemeral test installs **WooCommerce 11.3.1** from the official WordPress
plugin directory after the native Divi smoke. CI fixtures are created only in
the disposable database:

- One published simple product with price `19.95`, SKU and tracked stock.
- One draft product to prove published queries do not leak drafts.
- One subscriber user with no product editor permissions.

The MCP Abilities `woocommerce-list-products` (maximum 20 products per page,
published by default) and `woocommerce-get-product` (ID lookup) are invoked
through WordPress's native Abilities API, not merely their underlying PHP
methods. Tests verify CRUD values, price strings, stock, missing products, and
that both direct callbacks and the WordPress Ability reject a subscriber.
After upgrading WordPress to 7.2 the suite runs again against the same
fixtures.

The disposable WordPress and WP-CLI containers mount `.github/ci/php-memory.ini`
with a PHP memory limit of 512 MiB to accommodate Divi and WooCommerce in the
same process; this configuration is never included in the distributable plugin.

Both Abilities require WooCommerce's `manage_woocommerce` capability, are strictly
read-only and intentionally exclude orders, customers, checkout and payment
data. They return a stable, bounded set of product properties rather than raw
WooCommerce object metadata. WooCommerce is not bundled with the plugin.

## Optional native Divi smoke test: public release asset (default)

This option is available only through Actions > WordPress and Divi 5 integration
(ephemeral) > Run workflow on `main` with `with_divi=true`. No Divi secret is
available to pull requests, forks, pushes or release jobs.

1. Download the verified Divi ZIP from the author-provided ChatGPT upload,
   or use the existing legitimately obtained `Divi (2).zip` (version 5.20.1).
   Preserve the original ZIP bytes and rename it `Divi-5.20.1.zip`.
2. In THIS PUBLIC GitHub repository open **Releases > Draft a new release**.
   Create the NEW tag `ci-divi-5.20.1` targeting `main`.
   This asset-only tag intentionally does NOT match the plugin release
   workflow's `v*.*.*` trigger; no WordPress.org deployment is launched.
   Title it `Divi 5.20.1 — public CI fixture` and attach the ZIP to that
   release using the GitHub web UI (binary uploads are not supported by
   the connected ChatGPT GitHub file-writing API). Publish the release.
   Anyone can download this asset because THIS repository is public.
3. The file MUST have exactly this SHA-256 digest:
   `7d4e26e4476181876220a72bed2d9cd341475f99b7132b1f806e23cc522e3a64`.
   CI pins this digest; a different ZIP causes an immediate error.
4. Go to Actions > WordPress and Divi 5 integration (ephemeral) >
   Run workflow on `main` and select `with_divi=true`.
   The manual trusted-main job downloads the public asset with its read-only
   `GITHUB_TOKEN` and checks the SHA-256, ZIP root/path and Divi version
   before creating the disposable WordPress/Divi test installation.
   No repository secrets or premium Elegant Themes login are needed.
5. The smoke checks native Divi module registration and a draft-only
   Section/Row/Column/Text/Image/Button layout with no Code module,
   before/after updating disposable WordPress to 7.2.

### Alternative private sources

If future license or distribution reviews favor a private ZIP, the workflow
still supports a SEPARATE PRIVATE GitHub release:
`DIVI_PRIVATE_RELEASE_REPO`, `DIVI_PRIVATE_RELEASE_TAG`,
`DIVI_PRIVATE_RELEASE_ASSET`, `DIVI_PRIVATE_REPO_READ_TOKEN` (fine-grained
Contents:read for that private repo) and `DIVI_TEST_ZIP_SHA256`.
An authorized HTTPS signed URL can instead use `DIVI_TEST_ZIP_URL` and
`DIVI_TEST_ZIP_SHA256`. The private-release source takes precedence when
any private-release secret is present and fails closed if incomplete.
Neither alternative exposes secrets to pull requests or uploads artifacts.

The native Divi test is an integration smoke, NOT account activation:
subscriber-only features remain unverified unless separately tested.
`with_divi=false` remains independently usable.

## Limitations

This is a smoke suite, NOT full Visual Builder, WooCommerce orders/checkout,
screenshot, preset, state, responsive editing or all-modules acceptance. Browser E2E
round-trip checks (select, modify, save, reopen) remain future work.
Production WordPress sites are never accessed or mutated by this workflow.
