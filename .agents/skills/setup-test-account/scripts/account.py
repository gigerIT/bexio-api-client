#!/usr/bin/env python3
"""Check and prepare a Bexio trial company for the live test suite, and store its token.

Python standard library only. The token is never printed, passed as an argument,
or put into the environment of another program. It is written to a file only with
--env-file.
"""

import argparse
import base64
import datetime as dt
import json
import os
from pathlib import Path
import re
import subprocess
import sys
import urllib.error
import urllib.parse
import urllib.request

API = "https://api.bexio.com"
SECRET = "TEST_API_KEY"
REPO = "gigerIT/bexio-api-client"
ROOT = Path(__file__).resolve().parents[4]
# The name carries the creation date. A trial ends 30 days after it.
COMPANY_NAME = re.compile(r"API-TEST-(\d{4}-\d{2}-\d{2})")
MAX_COMPANY_AGE_DAYS = 31
CLIPBOARD_MANAGERS = {"cliphist", "clipman", "clipse", "copyq", "gpaste-daemon", "klipper"}


class Stop(Exception):
    """A condition that must end the run; the message is safe to show."""


# --- Token -------------------------------------------------------------------

def clipboard_recorder(primary):
    """Name of a running program that would keep a copied token in its history."""
    for path in Path("/proc").glob("[0-9]*/cmdline"):
        try:
            args = path.read_bytes().decode(errors="replace").split("\0")
        except OSError:
            continue
        name = Path(args[0]).name
        if name in CLIPBOARD_MANAGERS:
            return name
        if name == "wl-paste" and {"-w", "--watch"} & set(args):
            if primary == bool({"-p", "--primary"} & set(args)):
                return "wl-paste --watch"
    return None


def env_token():
    for name in ("BEXIO_ACCESS_TOKEN", SECRET):
        if os.environ.get(name):
            return os.environ[name]
    env = ROOT / ".env"
    if env.is_file():
        for name in ("BEXIO_ACCESS_TOKEN", SECRET):
            match = re.search(rf"^{name}=(.+)$", env.read_text(), re.M)
            if match:
                return match[1].strip().strip("\"'")
    return ""


def read_token(source):
    if source == "env":
        token = env_token()
    elif source == "stdin":
        if sys.stdin.isatty():
            raise Stop("Standard input is a terminal, which would show the token.")
        token = sys.stdin.read()
    else:
        recorder = clipboard_recorder(source == "primary")
        if recorder:
            raise Stop(f"{recorder} records the {source} selection, so the token would stay in its history. "
                       "Use the other selection or pause it.")
        command = ["wl-paste", "--no-newline"] + (["--primary"] if source == "primary" else [])
        result = subprocess.run(command, capture_output=True, text=True, timeout=10)
        token = result.stdout if result.returncode == 0 else ""
    # A selection on the token page also takes a placeholder for the copy icon.
    token = token.replace("\ufffc", "").strip()
    if not re.fullmatch(r"[A-Za-z0-9._~+/=-]{20,8192}", token):
        raise Stop(f"No usable token found in: {source}.")
    return token


def clear_selection(source):
    if source in ("primary", "clipboard"):
        subprocess.run(["wl-copy", "--clear"] + (["--primary"] if source == "primary" else []),
                       capture_output=True, timeout=10, check=True)


def expiry(token):
    try:
        payload = token.split(".")[1]
        claims = json.loads(base64.urlsafe_b64decode(payload + "=" * (-len(payload) % 4)))
        return dt.datetime.fromtimestamp(claims["exp"], dt.timezone.utc).date().isoformat()
    except (IndexError, KeyError, TypeError, ValueError):
        return "unknown"


# --- API ---------------------------------------------------------------------

class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *args, **kwargs):
        return None


class Api:
    def __init__(self, token):
        self._token = token
        self._opener = urllib.request.build_opener(NoRedirect)
        self._cache = {}

    def request(self, method, path, body=None, missing_ok=False):
        request = urllib.request.Request(
            API + path, method=method,
            data=None if body is None else json.dumps(body).encode(),
            headers={"Accept": "application/json", "Content-Type": "application/json",
                     "Authorization": f"Bearer {self._token}"})
        try:
            with self._opener.open(request, timeout=30) as response:
                return json.load(response)
        except urllib.error.HTTPError as error:
            if error.code == 404 and missing_ok:
                return None
            if error.code == 401:
                raise Stop("Bexio rejects the token (401). It is wrong, expired or revoked.") from None
            detail = error.read(400).decode(errors="replace").replace(self._token, "[token]")
            raise Stop(f"{method} {path}: HTTP {error.code} {detail}") from None
        except (urllib.error.URLError, TimeoutError, json.JSONDecodeError) as error:
            raise Stop(f"{method} {path}: {type(error).__name__}") from None

    def get(self, path, missing_ok=False):
        if path not in self._cache:
            self._cache[path] = self.request("GET", path, missing_ok=missing_ok)
        return self._cache[path]

    def post(self, path, body):
        self._cache.clear()
        return self.request("POST", path, body)


def confirm_company(api):
    """Fail unless the token opens a current test company, which its name shows."""
    names = [str(profile.get("name")) for profile in api.get("/2.0/company_profile")]
    match = COMPANY_NAME.fullmatch(names[0]) if len(names) == 1 else None
    if not match:
        raise Stop("The token does not belong to a company named API-TEST-YYYY-MM-DD. Nothing was changed.")
    age = (dt.date.today() - dt.date.fromisoformat(match[1])).days
    if not 0 <= age <= MAX_COMPANY_AGE_DAYS:
        raise Stop(f"{names[0]} is not a current trial. Nothing was changed.")
    print(f"Company: {names[0]}")


# --- Requirements ------------------------------------------------------------

def calendar_year_missing(api, year):
    day = f"{year}-12-31"
    return not any(row["start"][:10] <= day <= row["end"][:10] for row in api.get("/3.0/accounting/calendar_years"))


def requirements(api):
    """Yield (name, met, fix). fix is browser, prepare or default (expected in every company)."""
    year = dt.date.today().year
    today = dt.date.today().isoformat()

    def exists(path):
        return bool(api.get(path, missing_ok=True))

    yield "VAT period", exists("/3.0/accounting/vat_periods"), "browser"
    yield "stock location", exists("/2.0/stock"), "browser"
    yield "stock area", exists("/2.0/stock_place"), "browser"
    yield "contact sector", exists("/2.0/contact_branch"), "browser"
    yield "bank account with IBAN, clearing number, owner postcode and house number", any(
        all(row.get(field) for field in ("iban_nr", "bc_nr", "owner_zip", "owner_house_number"))
        for row in api.get("/3.0/banking/accounts")), "browser"

    for wanted in (year, year + 1):
        yield f"calendar year {wanted}", not calendar_year_missing(api, wanted), "prepare"
    yield "contact with id 1", exists("/2.0/contact/1"), "prepare"
    yield "business activity", exists("/2.0/client_service"), "prepare"
    yield "item with a unit", any(row.get("unit_id") for row in api.get("/2.0/article")), "prepare"
    yield "delivery", exists("/2.0/kb_delivery"), "prepare"

    for name, path in (
        ("user 1", "/3.0/users/1"), ("unit 1", "/2.0/unit/1"), ("country 1", "/2.0/country/1"),
        ("tax 3", "/3.0/taxes/3"), ("purchase tax", f"/3.0/taxes?types=pre_tax&date={today}"),
        ("project status", "/2.0/pr_project_state"), ("project type", "/2.0/pr_project_type"),
        ("task status", "/2.0/todo_status"), ("timesheet status", "/2.0/timesheet_status"),
        ("communication type", "/2.0/communication_kind"), ("document template", "/3.0/document_templates"),
        ("business year", "/3.0/accounting/business_years"), ("account group", "/2.0/account_groups"),
    ):
        yield name, exists(path), "default"
    yield "currency 1 is CHF", (api.get("/3.0/currencies/1", missing_ok=True) or {}).get("name") == "CHF", "default"
    yield "payment type 2", any(row["id"] == 2 for row in api.get("/2.0/payment_type")), "default"
    yield "active sales tax above 0 %", any(
        float(row.get("value") or 0) > 0 for row in api.get("/3.0/taxes?scope=active&types=sales_tax")), "default"
    yield "account 3200", any(str(row.get("account_no")) == "3200" for row in api.get("/2.0/accounts")), "default"


def check(api):
    missing = [(name, fix) for name, met, fix in requirements(api) if not met]
    for name, fix in missing:
        print(f"MISSING  {name}  [{fix}]")
    print("Ready for the live tests." if not missing else f"{len(missing)} missing.")
    return 1 if missing else 0


def prepare(api):
    """Create what the API can create, only where it is missing."""
    user = api.get("/3.0/users/me")["id"]
    year = dt.date.today().year
    # Before any other contact, because the first one gets id 1.
    if not api.get("/2.0/contact/1", missing_ok=True):
        contact = api.post("/2.0/contact", {"contact_type_id": 1, "name_1": "API test contact",
                                            "user_id": user, "owner_id": user})
        if contact["id"] != 1:
            api.request("DELETE", f"/2.0/contact/{contact['id']}")
            raise Stop("Contact 1 was deleted. Try: bexio:api PATCH /2.0/contact/1/restore")
        print("created  contact 1")
    for wanted in (year, year + 1):
        if calendar_year_missing(api, wanted):
            api.post("/3.0/accounting/calendar_years", {"year": str(wanted)})
            print(f"created  calendar year {wanted}")
    if not api.get("/2.0/client_service"):
        api.post("/2.0/client_service", {"name": "API test activity"})
        print("created  business activity")
    if not any(row.get("unit_id") for row in api.get("/2.0/article")):
        api.post("/2.0/article", {"intern_code": "api-test", "intern_name": "API test item",
                                  "unit_id": api.get("/2.0/unit")[0]["id"], "user_id": user})
        print("created  item")
    if not api.get("/2.0/kb_delivery"):
        account = next(row["id"] for row in api.get("/2.0/accounts") if str(row.get("account_no")) == "3200")
        tax = api.get("/3.0/taxes?scope=active&types=sales_tax")[0]["id"]
        order = api.post("/2.0/kb_order", {
            "title": "API test order", "contact_id": 1, "user_id": user, "is_valid_from": dt.date.today().isoformat(),
            "positions": [{"type": "KbPositionCustom", "amount": "1", "text": "API test position",
                           "unit_price": "100", "tax_id": tax, "account_id": account}]})
        api.post(f"/2.0/kb_order/{order['id']}/delivery", {"positions": [
            {"id": row["id"], "type": row["type"], "amount": row["amount"]} for row in order["positions"]]})
        print("created  order and delivery")


# --- Secret ------------------------------------------------------------------

def secret_time(repo):
    result = subprocess.run(["gh", "secret", "list", "--repo", repo, "--json", "name,updatedAt"],
                            capture_output=True, text=True, timeout=60)
    if result.returncode != 0:
        raise Stop("GitHub does not list the secrets. Check: gh auth status")
    return {row["name"]: row["updatedAt"] for row in json.loads(result.stdout)}.get(SECRET)


def open_env_file(path):
    """Return the file's text around the value of its only BEXIO_ACCESS_TOKEN line."""
    with path.open(newline="") as file:
        parts = re.split(r"^(BEXIO_ACCESS_TOKEN=)[^\r\n]*", file.read(), flags=re.M)
    if len(parts) != 3:
        raise Stop(f"{path} needs exactly one BEXIO_ACCESS_TOKEN line. Nothing was changed.")
    return parts[0] + parts[1], parts[2]


def store_token(token, repo, env_file=None):
    around = open_env_file(env_file) if env_file else None
    before = secret_time(repo)
    result = subprocess.run(["gh", "secret", "set", SECRET, "--repo", repo],
                            input=token, capture_output=True, text=True, timeout=60)
    after = secret_time(repo)
    if result.returncode != 0 or after == before:
        raise Stop(f"GitHub did not update {SECRET}.")
    print(f"Stored {SECRET} in {repo} ({after}). The token expires: {expiry(token)}")
    if env_file:
        # Writing in place keeps the mode and owner.
        with env_file.open("w", newline="") as file:
            file.write(token.join(around))
        print(f"Replaced BEXIO_ACCESS_TOKEN in {env_file}")


def main(argv=None):
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("command", choices=("check", "prepare", "store-token"))
    parser.add_argument("--token-from", choices=("env", "primary", "clipboard", "stdin"), default="env",
                        help="env reads the environment, then .env; primary is the text selected with the mouse")
    parser.add_argument("--repo", default=REPO)
    parser.add_argument("--env-file", type=Path, help="store-token: also replace BEXIO_ACCESS_TOKEN in this .env")
    args = parser.parse_args(argv)
    try:
        token = read_token(args.token_from)
        api = Api(token)
        confirm_company(api)
        if args.command == "store-token":
            store_token(token, args.repo, args.env_file)
            clear_selection(args.token_from)
            return 0
        if args.command == "prepare":
            prepare(api)
        return check(api)
    except Stop as stop:
        print(f"STOP  {stop}", file=sys.stderr)
    except Exception as error:  # A traceback could show the token.
        print(f"STOP  {type(error).__name__} in {args.command}", file=sys.stderr)
    return 2


if __name__ == "__main__":
    sys.exit(main())
