"""Behavioral tests with a local API stub and fake gh, wl-paste and wl-copy; no network."""

import base64
import datetime as dt
import http.server
import json
import os
from pathlib import Path
import subprocess
import sys
import tempfile
import threading
import unittest

SCRIPT = Path(__file__).with_name("account.py")
YEAR = dt.date.today().year
TOKEN = "dummy." + base64.urlsafe_b64encode(b'{"exp": 4102444800}').decode().rstrip("=") + ".signature"
COMPANY = f"API-TEST-{dt.date.today()}"

FAKE = """#!{python}
import json, os, pathlib, sys
box = pathlib.Path(os.environ["BOX"]); name = pathlib.Path(sys.argv[0]).name; args = sys.argv[1:]
with (box / "calls").open("a") as log: log.write(json.dumps([name, *args]) + "\\n")
if name == "wl-paste": sys.stdout.write((box / "selection").read_text())
if name == "gh" and args[:2] == ["secret", "set"]: (box / "secret").write_text(sys.stdin.read())
if name == "gh" and args[:2] == ["secret", "list"]:
    print(json.dumps([{{"name": "TEST_API_KEY", "updatedAt": "new" if (box / "secret").exists() else "old"}}]))
"""


def complete_company():
    one = [{"id": 1}]
    return {
        "/2.0/company_profile": [{"id": 1, "name": COMPANY}],
        "/3.0/users/me": {"id": 1}, "/3.0/users/1": {"id": 1},
        "/3.0/accounting/calendar_years": [
            {"start": f"{y}-01-01", "end": f"{y}-12-31", "created_at": f"{dt.date.today()}T08:00:00+00:00"}
            for y in (YEAR, YEAR + 1)],
        "/3.0/accounting/vat_periods": one, "/2.0/stock": one, "/2.0/stock_place": one, "/2.0/contact_branch": one,
        "/3.0/banking/accounts": [{"id": 1, "iban_nr": "x", "bc_nr": "762", "owner_zip": "8000", "owner_house_number": "1"}],
        "/2.0/contact/1": {"id": 1}, "/2.0/client_service": one, "/2.0/article": [{"id": 1, "unit_id": 1}],
        "/2.0/kb_delivery": one, "/2.0/unit": one, "/2.0/unit/1": {"id": 1}, "/2.0/country/1": {"id": 1},
        "/3.0/taxes/3": {"id": 3}, "/3.0/taxes": [{"id": 3, "value": 8.1}],
        "/2.0/pr_project_state": one, "/2.0/pr_project_type": one, "/2.0/todo_status": one,
        "/2.0/timesheet_status": one, "/2.0/communication_kind": one, "/3.0/document_templates": one,
        "/3.0/accounting/business_years": one, "/2.0/account_groups": one,
        "/3.0/currencies/1": {"id": 1, "name": "CHF"}, "/2.0/payment_type": [{"id": 2}],
        "/2.0/accounts": [{"id": 77, "account_no": "3200"}],
    }


class Stub(http.server.BaseHTTPRequestHandler):
    def log_message(self, *args):
        pass

    def reply(self, status, body):
        data = json.dumps(body).encode()
        self.send_response(status)
        self.send_header("Content-Length", str(len(data)))
        self.end_headers()
        self.wfile.write(data)

    def do_GET(self):
        path = self.path.split("?")[0]
        if self.headers["Authorization"] != f"Bearer {TOKEN}":
            return self.reply(401, {"message": "unauthorized"})
        if path in self.server.redirect:
            self.send_response(302)
            self.send_header("Location", "/2.0/stolen")
            self.end_headers()
            return None
        self.server.seen.append(path)
        return self.reply(200, self.server.data[path]) if path in self.server.data else self.reply(404, {})

    def do_POST(self):
        body = json.loads(self.rfile.read(int(self.headers["Content-Length"])))
        data, path = self.server.data, self.path
        self.server.posts.append((path, body))
        if path == self.server.fail:
            return self.reply(422, {"message": self.headers["Authorization"]})
        if path == "/3.0/accounting/calendar_years":
            data[path] = data[path] + [{"start": f"{body['year']}-01-01", "end": f"{body['year']}-12-31",
                                        "created_at": f"{dt.date.today()}T08:00:00"}]
        elif path == "/2.0/contact":
            data[f"/2.0/contact/{self.server.next_contact}"] = {"id": self.server.next_contact}
            return self.reply(201, {"id": self.server.next_contact})
        elif path == "/2.0/kb_order":
            return self.reply(201, {"id": 5, "positions": [{"id": 9, "type": "KbPositionCustom", "amount": "1"}]})
        elif path == "/2.0/kb_order/5/delivery":
            data["/2.0/kb_delivery"] = [{"id": 1}]
        else:
            data[path] = [{"id": 1, **body}]
        return self.reply(201, {"id": 1})

    def do_DELETE(self):
        self.server.posts.append(("DELETE " + self.path, None))
        self.reply(200, {"success": True})


class AccountTest(unittest.TestCase):
    def setUp(self):
        temp = tempfile.TemporaryDirectory()
        self.addCleanup(temp.cleanup)
        self.box = Path(temp.name)
        (self.box / "bin").mkdir()
        for name in ("gh", "wl-paste", "wl-copy"):
            fake = self.box / "bin" / name
            fake.write_text(FAKE.format(python=sys.executable))
            fake.chmod(0o755)
        self.server = http.server.ThreadingHTTPServer(("127.0.0.1", 0), Stub)
        self.server.data, self.server.posts, self.server.seen = complete_company(), [], []
        self.server.redirect, self.server.fail, self.server.next_contact = set(), None, 1
        threading.Thread(target=self.server.serve_forever, daemon=True).start()
        self.addCleanup(self.server.server_close)
        self.addCleanup(self.server.shutdown)

    def run_script(self, command, source="stdin", token=TOKEN, recorder=None, options=()):
        """Run in a child process and prove on every call that no output holds the token."""
        (self.box / "selection").write_text(token + "\n\ufffc\n\n")
        code = (f"import sys; sys.path.insert(0, {str(SCRIPT.parent)!r}); sys.dont_write_bytecode = True; import account; "
                f"account.API = 'http://127.0.0.1:{self.server.server_port}'; "
                f"account.clipboard_recorder = lambda primary: {recorder!r}; sys.exit(account.main(sys.argv[1:]))")
        result = subprocess.run(
            [sys.executable, "-c", code, command, "--token-from", source, *options],
            input=token + "\n" if source == "stdin" else "", capture_output=True, text=True,
            env={"PATH": str(self.box / "bin"), "BOX": str(self.box)})
        output = result.stdout + result.stderr
        self.assertNotIn(TOKEN, output)
        calls = self.box / "calls"
        self.calls = [json.loads(line) for line in calls.read_text().splitlines()] if calls.exists() else []
        self.assertNotIn(TOKEN, json.dumps(self.calls))
        return result.returncode, output

    def secret(self):
        path = self.box / "secret"
        return path.read_text() if path.exists() else None

    def test_complete_company_is_ready_and_unchanged(self):
        self.assertEqual(self.run_script("check"), (0, f"Company: {COMPANY}\nReady for the live tests.\n"))
        self.assertEqual(self.run_script("prepare")[0], 0)
        self.assertEqual(self.server.posts, [])

    def test_prepare_fills_only_what_the_api_can_create(self):
        data = self.server.data
        for path in ("/2.0/client_service", "/2.0/article", "/2.0/kb_delivery", "/2.0/stock", "/3.0/accounting/vat_periods"):
            data[path] = []
        del data["/2.0/contact/1"]
        data["/3.0/accounting/calendar_years"].pop()
        self.assertIn("7 missing", self.run_script("check")[1])
        self.assertEqual(self.server.posts, [])
        code, output = self.run_script("prepare")
        self.assertEqual(code, 1)
        self.assertIn("MISSING  VAT period  [browser]", output)
        self.assertIn("MISSING  stock location  [browser]", output)
        self.assertIn("2 missing", output)
        self.assertEqual(self.server.posts[0][0], "/2.0/contact")
        count = len(self.server.posts)
        self.run_script("prepare")
        self.assertEqual(len(self.server.posts), count)

    def test_used_up_contact_id_stops_and_leaves_nothing(self):
        del self.server.data["/2.0/contact/1"]
        self.server.next_contact = 8
        code, output = self.run_script("prepare")
        self.assertEqual(code, 2)
        self.assertIn("Contact 1 was deleted", output)
        self.assertEqual(self.server.posts[-1][0], "DELETE /2.0/contact/8")

    def test_stores_the_token_and_clears_the_selection(self):
        code, output = self.run_script("store-token", "primary")
        self.assertEqual(code, 0, output)
        self.assertEqual(self.secret(), TOKEN)
        self.assertIn("expires: 2100-01-01", output)
        self.assertEqual(self.calls[-1], ["wl-copy", "--clear", "--primary"])

    def test_other_company_ended_trial_and_bad_token_store_nothing(self):
        for name in ("Other", COMPANY + " AG", f"API-TEST-{dt.date.today() - dt.timedelta(days=32)}", "API-TEST-2026-99-99"):
            self.server.data["/2.0/company_profile"] = [{"id": 1, "name": name}]
            self.assertEqual(self.run_script("store-token")[0], 2, name)
            self.assertEqual(self.run_script("prepare")[0], 2, name)
        self.server.data = complete_company()
        self.assertEqual(self.run_script("store-token", token="x" * 40)[0], 2)
        self.assertEqual(self.run_script("store-token", token="two words")[0], 2)
        self.assertIsNone(self.secret())
        self.assertEqual(self.server.posts, [])

    def test_env_file_changes_only_the_token_line_and_keeps_its_mode(self):
        env = self.box / ".env"
        env.write_bytes(b"A=1\r\n# BEXIO_ACCESS_TOKEN=note\nBEXIO_ACCESS_TOKEN=old\nB='2'")
        env.chmod(0o640)
        code, output = self.run_script("store-token", options=("--env-file", str(env)))
        self.assertEqual(code, 0, output)
        self.assertEqual(env.read_bytes(),
                         b"A=1\r\n# BEXIO_ACCESS_TOKEN=note\nBEXIO_ACCESS_TOKEN=" + TOKEN.encode() + b"\nB='2'")
        self.assertEqual(env.stat().st_mode & 0o777, 0o640)

    def test_unusable_env_file_stores_nothing(self):
        env = self.box / ".env"
        env.write_text("A=1\n")
        self.assertEqual(self.run_script("store-token", options=("--env-file", str(env)))[0], 2)
        self.assertEqual(env.read_text(), "A=1\n")
        self.assertIsNone(self.secret())

    def test_recorded_selection_is_refused_before_reading(self):
        code, output = self.run_script("store-token", "clipboard", recorder="wl-paste --watch")
        self.assertEqual(code, 2)
        self.assertIn("history", output)
        self.assertEqual(self.calls, [])

    def test_token_does_not_follow_a_redirect_and_is_masked_in_errors(self):
        self.server.redirect = {"/2.0/company_profile"}
        self.assertEqual(self.run_script("check")[0], 2)
        self.assertNotIn("/2.0/stolen", self.server.seen)
        self.server.redirect = set()
        self.server.data["/2.0/client_service"] = []
        self.server.fail = "/2.0/client_service"
        self.assertIn("[token]", self.run_script("prepare")[1])


if __name__ == "__main__":
    unittest.main()
