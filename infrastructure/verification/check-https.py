import http.cookiejar
import json
import re
import ssl
import sys
from html.parser import HTMLParser
from urllib.error import HTTPError
from urllib.parse import unquote, urlencode
from urllib.request import (
    HTTPRedirectHandler,
    HTTPCookieProcessor,
    HTTPSHandler,
    ProxyHandler,
    Request,
    build_opener,
)


class NoRedirect(HTTPRedirectHandler):
    def redirect_request(self, request, response, status, message, headers, url):
        return None


class PageData(HTMLParser):
    def __init__(self):
        super().__init__()
        self.reading = False
        self.parts = []

    def handle_starttag(self, tag, attrs):
        self.reading = tag == "script" and "data-page" in dict(attrs)

    def handle_endtag(self, tag):
        if tag == "script":
            self.reading = False

    def handle_data(self, data):
        if self.reading:
            self.parts.append(data)


certificate, http_port, https_port, *saved_alert = sys.argv[1:]
origin = f"https://localhost:{https_port}"
cookies = http.cookiejar.CookieJar()
client = build_opener(
    ProxyHandler({}),
    HTTPSHandler(context=ssl.create_default_context(cafile=certificate)),
    HTTPCookieProcessor(cookies),
    NoRedirect(),
)


def request(path, expected, *, data=None, headers=None):
    url = path if path.startswith("http://") else origin + path
    req = Request(url, data, headers or {})
    try:
        response = client.open(req, timeout=45)
    except HTTPError as error:
        response = error
    with response:
        body = response.read()
        if response.status != expected:
            raise RuntimeError(f"{req.get_method()} {url}: expected {expected}, got {response.status}")
        return response.headers, body


def page(path, component):
    _, html = request(path, 200)
    parser = PageData()
    parser.feed(html.decode())
    result = json.loads("".join(parser.parts))
    assert result["component"] == component
    return result["props"]


def submit(path, fields):
    token = next(cookie for cookie in cookies if cookie.name == "XSRF-TOKEN")
    headers, _ = request(
        path,
        302,
        data=urlencode(fields).encode(),
        headers={
            "Origin": origin,
            "Referer": f"{origin}/alert-demo",
            "X-XSRF-TOKEN": unquote(token.value),
        },
    )
    return headers["Location"]


headers, _ = request(
    f"http://127.0.0.1:{http_port}/alert-demo?check=1",
    308,
    headers={"Host": "unrelated.example"},
)
assert headers["Location"] == f"{origin}/alert-demo?check=1"
page("/", "Dashboard")
map_demo = page("/map-demo", "MapDemo")
assert any(location["name"] == "Mora" and location["state"] == "Far North" for location in map_demo["cameroon"])
nigerian_pilot = map_demo["nigeria"]["locations"]
nigeria_props = page("/?country=nigeria", "Dashboard")
assert set(nigeria_props) == {"errors", "country", "mapDistricts", "boundarySource", "stats"}
assert nigeria_props["stats"] == {"total_districts": 14, "total_states": 4}
nigerian_dashboard = nigeria_props["mapDistricts"]
for location in nigerian_pilot + nigerian_dashboard:
    assert set(location) == {"id", "grid3Code", "name", "state", "lat", "lng"}
assert len(nigerian_pilot) == len({location["id"] for location in nigerian_pilot}) == 14
location_fields = ("id", "name", "state", "lat", "lng")
assert {tuple(location[key] for key in location_fields) for location in nigerian_pilot} == {
    tuple(location[key] for key in location_fields) for location in nigerian_dashboard
}
assert {state: [location["name"] for location in nigerian_pilot if location["state"] == state]
        for state in {location["state"] for location in nigerian_pilot}} == {
    "Borno": ["Jere", "Maiduguri", "Monguno"],
    "Jigawa": ["Birniwa", "Guri", "Jahun", "Ringim"],
    "Kaduna": ["Chikun", "Igabi", "Kaduna North", "Kaduna South"],
    "Kano": ["Dala", "Fagge", "Kano Municipal"],
}
assert any(cookie.name == "XSRF-TOKEN" and cookie.secure for cookie in cookies)
assert any(
    cookie.name.endswith("-session")
    and cookie.secure
    and any(flag.lower() == "httponly" for flag in cookie._rest)
    for cookie in cookies
)
request(
    "/api/alerts/generate",
    401,
    data=b"{}",
    headers={"Accept": "application/json", "Content-Type": "application/json"},
)
request("/risk-engine/docs", 404)
request("/risk-engine/api/v1/health", 404)

page("/alert-demo", "AlertDemo")
destination = submit(
    "/alert-demo/login",
    {"email": "ibrahim.mahamat@unicef.org", "password": "password"},
)
assert destination == f"{origin}/alert-demo"
operator = page("/alert-demo", "AlertDemo")
assert operator["operator"] == "Ibrahim Mahamat"
if not saved_alert:
    mora = next(district for district in operator["districts"] if district["name"] == "Mora")
    destination = submit("/alert-demo/generate", {"district_id": mora["id"]})
    match = re.fullmatch(re.escape(origin) + r"/alert-demo/([a-f0-9-]{36})", destination)
    assert match
    alert_id = match.group(1)
else:
    (alert_id,) = saved_alert
    assert re.fullmatch(r"[a-f0-9-]{36}", alert_id)
for _ in range(2):
    alert = page(f"/alert-demo/{alert_id}", "AlertDemo")["alert"]
    assert alert["id"] == alert_id
    assert alert["district"] == "Mora"
    assert float(alert["score"]) == 8.4
    assert int(alert["children"]) == 420
print(alert_id)
