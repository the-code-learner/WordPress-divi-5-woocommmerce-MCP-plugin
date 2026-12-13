#!/usr/bin/env python3
"""Real authenticated WordPress frontend preview HTTP regression (CI localhost).

The test intentionally does not print, persist or upload its ephemeral
authentication cookie, signed preview URL or private draft body.
"""
import base64
import json
from pathlib import Path
import re
import sys
import urllib.error
import urllib.parse
import urllib.request

MAX_HTML = 8 * 1024 * 1024


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *args, **kwargs):
        return None


OPENER = urllib.request.build_opener(NoRedirect())


def read_response(url, cookie=None):
    target = urllib.parse.urlsplit(url)
    if target.scheme != "http" or target.hostname != "127.0.0.1" or target.port != 8080:
        raise ValueError("Refusing any test URL not on disposable local WordPress")
    req = urllib.request.Request(
        url, headers={
            "Cookie": cookie or "",
            "Cache-Control": "no-store",
            "User-Agent": "MCP-Divi-History-Local-CI-Probe",
        }
    )
    try:
        with OPENER.open(req, timeout=30) as reply:
            return reply.status, reply.read(MAX_HTML + 1).decode("utf-8", "replace")
    except urllib.error.HTTPError as error:
        return error.code, error.read(2048).decode("utf-8", "replace")


def main():
    if len(sys.argv) != 2:
        raise ValueError("Pass private captured WP-CLI output file")
    raw = Path(sys.argv[1]).read_text(encoding="utf-8")
    matches = re.findall(r"^MCP_HISTORY_PROBE:([A-Za-z0-9+/=]+)$", raw, flags=re.MULTILINE)
    if len(matches) != 1:
        raise ValueError("Exactly one fixture probe expected; no credential printed")
    probe = json.loads(base64.b64decode(matches[0], validate=True))
    cookie = probe["cookie_name"] + "=" + probe["cookie_value"]

    old = probe["old_marker"]
    new = probe["new_marker"]
    status, current = read_response(probe["current_url"], cookie)
    if status != 200 or new not in current or old in current or len(current) > MAX_HTML:
        raise AssertionError("Authenticated actual frontend did not render CURRENT document")

    # This is an actual unauthenticated HTTP request authorized solely by the
    # exact-target 60-second HMAC: test the browser relay's draft access path.
    status, signed_preview = read_response(probe["signed_screenshot_url"])
    if status != 200 or new not in signed_preview or old in signed_preview or len(signed_preview) > MAX_HTML:
        raise AssertionError("Signed screenshot draft preview HTTP authentication failed")

    parts = urllib.parse.urlsplit(probe["signed_screenshot_url"])
    fields = urllib.parse.parse_qsl(parts.query, keep_blank_values=True)
    tampered = [(key, "0" * 64 if key == "_divi_mcp_ss_sig" else value) for key, value in fields]
    invalid_url = urllib.parse.urlunsplit((
        parts.scheme, parts.netloc, parts.path, urllib.parse.urlencode(tampered), parts.fragment,
    ))
    status, invalid_body = read_response(invalid_url)
    if status == 200 and new in invalid_body:
        raise AssertionError("Tampered screenshot token exposed unpublished draft content")

    status, historic = read_response(probe["historic_url"], cookie)
    if status != 200 or old not in historic or new in historic or len(historic) > MAX_HTML:
        raise AssertionError("Historical preview did not render ONLY selected full snapshot")

    status, _ = read_response(probe["expired_url"], cookie)
    if status != 403:
        raise AssertionError("Expired historical preview did not return HTTP 403")

    status, response = read_response(probe["historic_url"])
    if status == 200 and old in response:
        raise AssertionError("Historical draft content leaked without an authenticated editor")

    print("PASS Signed screenshot draft preview HTTP + tamper rejection; historical frontend: current/new, selected/old,"
          " expired/403, anonymous access denied; no database page was modified")


if __name__ == "__main__":
    try:
        main()
    except Exception as exc:
        # Never echo URLs or credentials from the probe in an exception.
        print("FAIL Divi historical HTTP regression: " + type(exc).__name__ + ": "
              + ("assertion failed" if isinstance(exc, AssertionError) else "fixture/HTTP failed"),
              file=sys.stderr)
        sys.exit(1)
