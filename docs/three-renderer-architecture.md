# Three independent server-side preview modes

**Current snapshot (11 December 2026):** the three on-host engines were released in beta.96 and remain installed as part of verified **1.4.0-beta.108** on Hostinger. Go WebEngine returned a 390×1588 CSS-subset PNG and PHP Dompdf/GD a 390×800 CSS-subset PNG on existing Divi 5 QA draft #231. The official Chromium still returns `local_browser_sigtrap` **before completing `--version`**. The former beta.97 typography work is historical and was published; it is no longer a release candidate. See [current host compatibility](chromium-compatibility-status.md).

| Mode | MCP Ability | Image meaning | Runtime requirements |
| --- | --- | --- | --- |
| Chromium browser | `divi-screenshot` | Actual frontend pixels, including theme CSS/JS | Bundled on-host Chrome, local process spawning and a usable browser sandbox |
| Go HTML/CSS | `divi-go-css-preview` | Independent, **offline CSS subset** projection of native Divi attributes; not browser pixels | Bundled SHA-256 verified Linux amd64 Go executable, `proc_open` permission |
| PHP Dompdf/GD | `divi-php-css-preview` | **Offline CSS 2.1 subset** projection of native Divi attributes; not browser pixels | PHP 7.4+, GD, DOM, bundled Dompdf 3.1.6 (no child process) |
| Emergency structural PHP | `divi-layout-approximation` / `divi-wireframe-preview` | Geometry and block-tree diagrams, no actual site CSS | PHP and zlib; no GD, browser or native child process |

The PHP and Go engines share `NativePreviewDocument`, a constrained HTML/CSS generator. This deliberately does **not** make a same-site HTTP request and does not provide complete frontend HTML. It accepts neither arbitrary URLs nor HTML/CSS/JS from MCP, preserves only verified Divi scalar style values, strips active markup, resolves generic desktop/tablet/phone hints and excludes images or external fonts. It therefore cannot reproduce browser-computed classes, Divi scripts, WooCommerce widgets, custom font files, dynamic UI or theme header/footer. The font mapping currently substitutes DejaVu Serif for Georgia and DejaVu Sans for Arial in the CSS subset; it may differ visibly from the frontend. The dynamic source content is never published.

No engine fetches a cloud rendering service or asks the visitor's browser to capture pixels. The Preview Studio browser merely displays already generated PNGs from the WordPress server.

## Boundaries and deployment gate

- Real `divi-screenshot` never automatically falls back to Go or PHP and cannot succeed without a real browser. The ongoing Hostinger `local_browser_sigtrap` is not fixed by implementing additional modes.
- All preview operations require a logged-in WordPress user with `edit_post` on the exact requested post; MCP also enforces delegated permission ceilings.
- Go's binary is compiled in official CI from the pinned `go-webengine/engine` commit `f889cf71069e2a572ba690001effe63310be3a7e`. A fixed plugin-relative path and bundled SHA-256 manifest are checked on each use. A 15-second deadline and image byte/dimension bounds apply; no executable path or network URL is supplied by the caller.
- Dompdf is pinned by Composer with security audit and GD Canvas (not a PDF-to-image subprocess). It renders the bounded offline document, with remote content, embedded PHP and JavaScript disabled and a restricted asset chroot. Preview PNG output is capped at 5 MiB and 1600×1200 pixels.
- If GD is missing, the PHP CSS mode reports `php_gd_unavailable`; the already present PHP/zlib wireframe remains available **only as a diagnostic illustration**.
- Test on a truly editable Divi 5 draft, at 390 / 768 / 1440 widths; compare layout geometry, fonts, colors and section positions against authorized real frontend screenshots, without storing user account details or a public screenshot in CI. Do not equate synthetic fixture passes with design fidelity.
- On hosting that forbids process execution, only the PHP modes can work. A production-quality full CSS/JS screenshot is impossible under those restrictions with this current PHP stack.

## Distribution

Official GitHub release ZIPs bundle Chrome and Go in CI. WordPress never downloads or compiles executable code at capture time. Dompdf ships through the Composer production vendor directory. The hosting plugin must be upgraded only through the existing built-in WordPress updater. Beta publication is gated by CI and on-host version confirmation; no manual ZIP or external browser deployment is allowed.
