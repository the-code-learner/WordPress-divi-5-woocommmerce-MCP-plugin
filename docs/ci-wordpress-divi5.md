# Ephemeral WordPress + Divi 5 integration testing

This repository is PUBLIC. Never commit, attach, publish, log, or upload the
proprietary Divi theme ZIP, an Elegant Themes cookie, password, API key, or activation
token. The workflow never publishes website content or deploys to an existing server.

## What runs and what costs

The workflow uses only the standard GitHub-hosted `ubuntu-24.04` runner, limited
to 25 minutes per job. On PUBLIC repositories standard hosted runner compute
minutes are free and unlimited; larger runners and storage are not. This
workflow uploads NO artifacts, retains NO theme ZIPs and uses NO Actions cache.

Secret-free smoke tests run for relevant pull requests with read-only GITHUB_TOKEN:
they build this plugin, install disposable WordPress/MySQL, check core MCP
Abilities on the container's stable WordPress, upgrade to WordPress 7.2 and
rerun checks. All containers and volumes are destroyed on completion.

## Optional private Divi smoke test

This option is available only through Actions > WordPress and Divi 5 integration
(ephemeral) > Run workflow on `main` with `with_divi=true`. No Divi secret is
available to pull requests, forks, pushes or release jobs.

1. Preferred: create a SEPARATE PRIVATE GitHub repository under your own
   account, e.g. `your-account/private-divi-test-assets`. Create an ordinary
   release tagged `divi-5.20.1` and upload the legitimately obtained ZIP
   there as a release asset named `Divi-5.20.1.zip`. Do NOT commit the ZIP
   to Git history, and do NOT upload it to releases of THIS PUBLIC repository.
   A private release asset is not an Actions artifact and is not public.
2. Create a fine-grained GitHub PAT scoped ONLY to that private assets
   repository, with Repository permissions > Contents > Read-only.
   Give it a reasonably short lifetime and rotate as required. The public
   repository's GITHUB_TOKEN cannot read the private assets repository.
3. In THIS PUBLIC repository, Settings > Secrets and variables > Actions,
   configure these repository secrets (do not put the values in logs):
   - `DIVI_PRIVATE_RELEASE_REPO`: `your-account/private-divi-test-assets`
   - `DIVI_PRIVATE_RELEASE_TAG`: `divi-5.20.1`
   - `DIVI_PRIVATE_RELEASE_ASSET`: `Divi-5.20.1.zip`
   - `DIVI_PRIVATE_REPO_READ_TOKEN`: fine-grained read-only PAT
   - `DIVI_TEST_ZIP_SHA256`: SHA-256 of exactly the uploaded ZIP
4. Fallback: use an access-controlled HTTPS object store with a revocable
   signed download link as `DIVI_TEST_ZIP_URL`, plus `DIVI_TEST_ZIP_SHA256`.
   Do not expose public links or use public repository release assets.
   If any private-release secret is present, the private-release method
   takes priority and fails closed if incomplete (no fallback to URL).
5. Review applicable Elegant Themes terms for disposable test installations.
   The workflow neither signs in to Elegant Themes nor activates a license.
   Subscription-only features are UNKNOWN, not passed, unless tested.
6. Run the workflow manually on `main` with `with_divi=true`. The download
   is HTTPS-only, checksum-checked, root-path-checked and never uploaded.
7. Verify the runtime module catalog and a draft-only native Divi layout with
   Section/Row/Column/Text/Image/Button and no Code module; rerun after
   updating the disposable WordPress install to version 7.2.

Missing/expired private download credentials cause a fail-closed result.
`with_divi=false` remains independently usable.

## Limitations

This is a smoke suite, NOT full Visual Builder, WooCommerce, screenshot,
preset, state, responsive editing or all-modules acceptance. Browser E2E
round-trip checks (select, modify, save, reopen) remain future work.
Production WordPress sites are never accessed or mutated by this workflow.
