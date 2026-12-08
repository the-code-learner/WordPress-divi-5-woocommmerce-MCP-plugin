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

1. Store a legitimately obtained Divi ZIP OUTSIDE the public repository in
   an access-controlled object store. Obtain a secret/private HTTPS download
   link (preferably revocable or short-lived). Do not use GitHub artifacts,
   releases, repo commits or caches as a proprietary theme host.
2. Under Settings > Secrets and variables > Actions, configure
   `DIVI_TEST_ZIP_URL` (private HTTPS link) and `DIVI_TEST_ZIP_SHA256` (the
   exact ZIP's 64-character SHA-256 from a trusted local hash utility).
3. Review applicable Elegant Themes terms for disposable test installations.
   The workflow neither signs in to Elegant Themes nor activates a license.
   Subscription-only features are UNKNOWN, not passed, unless tested.
4. Run the workflow manually on `main` with `with_divi=true`. The download
   is HTTPS-only, checksum-checked, root-path-checked and never uploaded.
5. Verify the runtime module catalog and a draft-only native Divi layout with
   Section/Row/Column/Text/Image/Button and no Code module; rerun after
   updating the disposable WordPress install to version 7.2.

Missing/expired private download secrets cause a fail-closed result.
`with_divi=false` remains independently usable.

## Limitations

This is a smoke suite, NOT full Visual Builder, WooCommerce, screenshot,
preset, state, responsive editing or all-modules acceptance. Browser E2E
round-trip checks (select, modify, save, reopen) remain future work.
Production WordPress sites are never accessed or mutated by this workflow.
