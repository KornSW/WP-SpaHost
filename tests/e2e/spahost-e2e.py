"""End-to-end test of KornSW SpaHost against a FRESH WordPress Playground (PHP 8.4, WordPress 7.1).

Start (from the repository root, Git Bash; Playground CLI installed anywhere via 'npm install @wp-playground/cli'):
  MSYS_NO_PATHCONV=1 npx wp-playground-cli server --php=8.4 --wp=7.1 --port=9418 \
    --mount-dir "<repo>/kornsw-spahost" /wordpress/wp-content/plugins/kornsw-spahost \
    --blueprint=tests/e2e/blueprint.json
Run:   python tests/e2e/spahost-e2e.py <app.zip> [http://127.0.0.1:9418/]

<app.zip> is an application package with app.json in its root, e.g. the static build of BG-Boerse
(app id 'bg-boerse', access 'public'). The script uploads it as administrator, checks routing, caching, PWA
metadata, access levels and the host contract operations as anonymous visitor, subscriber and administrator.
Users: admin / password (Playground default), pupil / pupil-pass (subscriber, created by the blueprint).
"""
import http.cookiejar, json, re, sys, urllib.error, urllib.parse, urllib.request, uuid

ZIP = sys.argv[1]
SITE = sys.argv[2] if len(sys.argv) > 2 else "http://127.0.0.1:9418/"
results = []


def check(cond, desc, detail=""):
    results.append((cond, desc))
    print(("PASS " if cond else "FAIL ") + desc + ("" if cond else "  -> " + str(detail)[:400]))


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *args, **kwargs):
        return None


class Session:
    def __init__(self):
        self.jar = http.cookiejar.CookieJar()
        self.opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(self.jar), NoRedirect())

    def request(self, method, path, body=None, headers=None, content_type=None):
        url = path if path.startswith("http") else SITE + path.lstrip("/")
        r = urllib.request.Request(url, data=body, method=method)
        if content_type:
            r.add_header("Content-Type", content_type)
        for name, value in (headers or {}).items():
            r.add_header(name, value)
        try:
            with self.opener.open(r, timeout=120) as resp:
                return resp.status, resp.headers, resp.read()
        except urllib.error.HTTPError as e:
            return e.code, e.headers, e.read()

    def login(self, user, password):
        self.request("GET", "wp-login.php")
        form = urllib.parse.urlencode({"log": user, "pwd": password, "wp-submit": "Log In", "testcookie": "1"}).encode()
        self.jar.set_cookie(http.cookiejar.Cookie(0, "wordpress_test_cookie", "WP%20Cookie%20check", None, False, urllib.parse.urlparse(SITE).hostname, False, False, "/", True, False, None, False, None, None, {}))
        status, headers, _ = self.request("POST", "wp-login.php", form, content_type="application/x-www-form-urlencoded")
        return status == 302

    def admin_nonce(self, tab, action):
        _, _, body = self.request("GET", "wp-admin/admin.php?page=kornsw-spahost&tab=" + tab)
        html = body.decode("utf-8", "replace")
        m = re.search(r'name="action" value="' + action + r'".*?name="_wpnonce" value="([0-9a-f]+)"', html, re.S)
        return m.group(1) if m else None

    def host(self, op, request, nonce=None, app="bg-boerse"):
        headers = {"X-WP-Nonce": nonce} if nonce else {}
        status, _, body = self.request("POST", "wp-json/kornsw-spahost/v1/host/" + app + "/" + op, json.dumps(request).encode(), headers, "application/json")
        try:
            return status, json.loads(body)
        except Exception:
            return status, body


def multipart(fields, file_field, file_name, file_bytes):
    boundary = uuid.uuid4().hex
    parts = []
    for name, value in fields.items():
        parts.append(("--%s\r\nContent-Disposition: form-data; name=\"%s\"\r\n\r\n%s\r\n" % (boundary, name, value)).encode())
    parts.append(("--%s\r\nContent-Disposition: form-data; name=\"%s\"; filename=\"%s\"\r\nContent-Type: application/zip\r\n\r\n" % (boundary, file_field, file_name)).encode() + file_bytes + b"\r\n")
    parts.append(("--%s--\r\n" % boundary).encode())
    return b"".join(parts), "multipart/form-data; boundary=" + boundary


admin = Session()
check(admin.login("admin", "password"), "admin login")

# ---- upload
nonce = admin.admin_nonce("apps", "kornsw_spahost_upload")
check(nonce is not None, "upload form has nonce")
body, ctype = multipart({"action": "kornsw_spahost_upload", "_wpnonce": nonce, "overwrite": "1"}, "package", "bg-boerse.zip", open(ZIP, "rb").read())
status, headers, _ = admin.request("POST", "wp-admin/admin-post.php", body, content_type=ctype)
check(status == 302, "upload redirects back", status)
_, _, page = admin.request("GET", "wp-admin/admin.php?page=kornsw-spahost&tab=apps")
page = page.decode("utf-8", "replace")
check("installed" in page and "bg-boerse" in page, "upload success notice", re.findall(r'class="notice[^"]*"><p>(.*?)</p>', page))
check("Online" in page, "app listed as online")

# ---- routing as anonymous visitor (app.json: access public)
anon = Session()
status, headers, _ = anon.request("GET", "apps/bg-boerse")
check(status == 302 and headers.get("Location", "").endswith("/apps/bg-boerse/"), "redirect to trailing slash", (status, headers.get("Location")))
status, headers, body = anon.request("GET", "apps/bg-boerse/")
html = body.decode("utf-8", "replace")
check(status == 200, "app HTML served", status)
check("no-store" in headers.get("Cache-Control", ""), "HTML not cacheable", headers.get("Cache-Control"))
check("window.appHost" in html or "\"appHost\"" in html, "host adapter injected")
check(html.find("kornswSpaHostConfig") < html.find("./app.js"), "adapter before app script")
check('rel="manifest"' in html, "manifest link injected")
check(html.count('rel="apple-touch-icon"') == 1, "apple touch icon not duplicated")
check("<title>Börsen-Abenteuer</title>" in html, "original HTML kept")
check("wp-content/themes" not in html, "theme-free")

status, headers, body = anon.request("GET", "apps/bg-boerse/app.js")
check(status == 200 and headers.get("Content-Type", "").startswith("text/javascript"), "app.js served", (status, headers.get("Content-Type")))
etag = headers.get("ETag")
check(int(headers.get("Content-Length", "0")) == len(body) and len(body) > 1000, "app.js complete")
status, _, _ = anon.request("GET", "apps/bg-boerse/app.js", headers={"If-None-Match": etag})
check(status == 304, "ETag revalidation 304", status)
status, headers, _ = anon.request("GET", "apps/bg-boerse/app.css")
check(status == 200 and headers.get("Content-Type", "").startswith("text/css"), "app.css served")
status, headers, _ = anon.request("GET", "apps/bg-boerse/assets/fredoka-latin-500-normal.woff2")
check(status == 200 and headers.get("Content-Type") == "font/woff2", "font served", (status, headers.get("Content-Type")))
status, headers, body = anon.request("GET", "apps/bg-boerse/manifest.webmanifest")
manifest = json.loads(body) if status == 200 else {}
check(manifest.get("start_url", "").endswith("/apps/bg-boerse/") and manifest.get("scope") == manifest.get("start_url"), "web app manifest", manifest)
check(len(manifest.get("icons", [])) == 2, "manifest icons")
status, _, _ = anon.request("GET", "apps/bg-boerse/missing.js")
check(status == 404, "missing file 404", status)
status, _, body = anon.request("GET", "apps/bg-boerse/%2e%2e/%2e%2e/wp-config.php")
check(b"DB_PASSWORD" not in body and b"kornswSpaHostConfig" not in body, "path traversal blocked", status)
status, _, _ = anon.request("GET", "apps/bg-boerse/deep/link")
check(status == 404, "no SPA fallback when disabled in app.json", status)
# Playground answers WordPress 404 pages with HTTP 200, so the check looks at the content (no app served).
status, _, body = anon.request("GET", "apps/unknown-app/")
check(b"kornswSpaHostConfig" not in body, "unknown app falls through to WordPress", status)

# ---- host contract as anonymous visitor
status, resp = anon.host("GetContext", {})
ctx = resp.get("return") or {} if isinstance(resp, dict) else {}
check(status == 200 and resp.get("fault") is None and ctx.get("appId") == "bg-boerse", "GetContext anonymous", resp)
check(ctx.get("isAuthenticated") is False and "settings" not in ctx.get("capabilities", []), "anonymous: no settings capability", ctx)
status, resp = anon.host("GetCurrentUser", {})
check(status == 200 and resp.get("return") is None, "GetCurrentUser anonymous = null", resp)
status, resp = anon.host("GetSetting", {"key": "bg-boerse.x"})
check(status == 404, "settings not offered anonymously", (status, resp))
status, resp = anon.host("ResolveEndpoint", {"endpointType": "ujmw:Demo.Service", "infrastructureZone": "/"})
check(status == 200 and (resp.get("return") or {}).get("status") == "delegate", "ResolveEndpoint unresolved = delegate", resp)
status, resp = anon.host("Bogus", {})
check(status == 404, "unknown operation 404", status)

# ---- switch to member access
nonce = admin.admin_nonce("apps", "kornsw_spahost_save_apps")
form = urllib.parse.urlencode({"action": "kornsw_spahost_save_apps", "_wpnonce": nonce, "apps[bg-boerse][present]": "1", "apps[bg-boerse][enabled]": "1", "apps[bg-boerse][access]": "member", "apps[bg-boerse][catalog]": "", "apps[bg-boerse][roles]": "", "apps[bg-boerse][capability]": ""}).encode()
status, _, _ = admin.request("POST", "wp-admin/admin-post.php", form, content_type="application/x-www-form-urlencoded")
check(status == 302, "override saved")
status, headers, _ = anon.request("GET", "apps/bg-boerse/")
check(status == 302 and "wp-login.php" in headers.get("Location", "") and "redirect_to=" in headers.get("Location", ""), "member app -> login with return", headers.get("Location"))
status, _, _ = anon.request("GET", "apps/bg-boerse/app.js")
check(status == 302, "member app assets protected too", status)
status, resp = anon.host("GetContext", {})
check(status == 403, "host contract denied for anonymous", status)

pupil = Session()
check(pupil.login("pupil", "pupil-pass"), "subscriber login")
status, _, body = pupil.request("GET", "apps/bg-boerse/")
html = body.decode("utf-8", "replace")
check(status == 200, "subscriber opens member app", status)
m = re.search(r'"restNonce":"([0-9a-f]+)"', html)
rest_nonce = m.group(1) if m else None
check(rest_nonce is not None, "REST nonce in bootstrap")
status, resp = pupil.host("GetContext", {}, rest_nonce)
ctx = resp.get("return") or {}
check(ctx.get("isAuthenticated") is True and "settings" in ctx.get("capabilities", []), "authenticated context", ctx)
status, resp = pupil.host("GetCurrentUser", {}, rest_nonce)
check((resp.get("return") or {}).get("username") == "pupil", "GetCurrentUser", resp)
value = json.dumps({"path": "C:\\temp", "quote": "\"x\"", "umlaut": "Börse"})
status, resp = pupil.host("SetSetting", {"key": "bg-boerse.save", "valueJson": value}, rest_nonce)
check(status == 200 and resp == {"fault": None}, "SetSetting", resp)
status, resp = pupil.host("GetSetting", {"key": "bg-boerse.save"}, rest_nonce)
check((resp.get("return") or {}).get("valueJson") == value, "GetSetting round trip incl. backslashes", resp)
status, resp = pupil.host("GetSetting", {"key": "bg-boerse.none"}, rest_nonce)
check(resp.get("return") == {"key": "bg-boerse.none", "exists": False, "valueJson": None}, "missing setting", resp)
pupil.host("SetSetting", {"key": "global.theme", "valueJson": "null"}, rest_nonce)
status, resp = pupil.host("GetSettings", {"prefix": ""}, rest_nonce)
check([e["key"] for e in resp.get("return", [])] == ["bg-boerse.save", "global.theme"], "GetSettings all permitted", resp)
check(resp["return"][1]["valueJson"] == "null" and resp["return"][1]["exists"] is True, "stored null vs missing")
status, resp = pupil.host("SetSetting", {"key": "other-app.x", "valueJson": "1"}, rest_nonce)
check(status == 200 and resp.get("fault"), "foreign namespace -> fault", resp)
status, resp = pupil.host("SetSetting", {"key": "bg-boerse.x", "valueJson": "not json"}, rest_nonce)
check(status == 200 and resp.get("fault"), "invalid JSON -> fault", resp)
status, resp = pupil.host("RemoveSetting", {"key": "bg-boerse.save"}, rest_nonce)
status, resp = pupil.host("GetSetting", {"key": "bg-boerse.save"}, rest_nonce)
check((resp.get("return") or {}).get("exists") is False, "RemoveSetting")
status, resp = pupil.host("GetSetting", {"key": "bg-boerse.save"}, None)
check(status == 403, "without nonce = anonymous = denied for member app (CSRF protection)", status)

# ---- restricted / admin level
nonce = admin.admin_nonce("apps", "kornsw_spahost_save_apps")
form = urllib.parse.urlencode({"action": "kornsw_spahost_save_apps", "_wpnonce": nonce, "apps[bg-boerse][present]": "1", "apps[bg-boerse][enabled]": "1", "apps[bg-boerse][access]": "admin"}).encode()
admin.request("POST", "wp-admin/admin-post.php", form, content_type="application/x-www-form-urlencoded")
status, _, body = pupil.request("GET", "apps/bg-boerse/")
check(status == 403 and b"Access denied" in body, "admin-only app forbidden for subscriber", status)
status, _, _ = admin.request("GET", "apps/bg-boerse/")
check(status == 200, "admin opens admin-only app", status)

# ---- disable
nonce = admin.admin_nonce("apps", "kornsw_spahost_save_apps")
form = urllib.parse.urlencode({"action": "kornsw_spahost_save_apps", "_wpnonce": nonce, "apps[bg-boerse][present]": "1", "apps[bg-boerse][access]": "public"}).encode()
admin.request("POST", "wp-admin/admin-post.php", form, content_type="application/x-www-form-urlencoded")
status, _, body = anon.request("GET", "apps/bg-boerse/")
check(b"kornswSpaHostConfig" not in body, "disabled app not served", status)
nonce = admin.admin_nonce("apps", "kornsw_spahost_save_apps")
form = urllib.parse.urlencode({"action": "kornsw_spahost_save_apps", "_wpnonce": nonce, "apps[bg-boerse][present]": "1", "apps[bg-boerse][enabled]": "1", "apps[bg-boerse][access]": ""}).encode()
admin.request("POST", "wp-admin/admin-post.php", form, content_type="application/x-www-form-urlencoded")
status, _, _ = anon.request("GET", "apps/bg-boerse/")
check(status == 200, "re-enabled, back to app.json access (public)", status)

# ---- deployment tab renders the protection self-test
_, _, page = admin.request("GET", "wp-admin/admin.php?page=kornsw-spahost&tab=deployment")
page = page.decode("utf-8", "replace")
check("Direct access protection" in page, "deployment tab renders", page[:300])
print("Protection self-test:", re.sub(r"<[^>]+>", " ", (re.search(r"Direct access protection</th><td>(.*?)</td>", page, re.S) or [None, "?"])[1]).strip()[:200])

# ---- invalid upload rejected
nonce = admin.admin_nonce("apps", "kornsw_spahost_upload")
import io, zipfile
buffer = io.BytesIO()
with zipfile.ZipFile(buffer, "w") as z:
    z.writestr("app.json", '{"id":"evil"}')
    z.writestr("index.html", "<html></html>")
    z.writestr("shell.php", "<?php echo 1;")
body, ctype = multipart({"action": "kornsw_spahost_upload", "_wpnonce": nonce}, "package", "evil.zip", buffer.getvalue())
admin.request("POST", "wp-admin/admin-post.php", body, content_type=ctype)
_, _, page = admin.request("GET", "wp-admin/admin.php?page=kornsw-spahost&tab=apps")
check(b"not installed" in page and b"shell.php" in page, "ZIP with PHP rejected")

failed = [d for ok, d in results if not ok]
print("\n%d passed, %d failed" % (len(results) - len(failed), len(failed)))
sys.exit(1 if failed else 0)
