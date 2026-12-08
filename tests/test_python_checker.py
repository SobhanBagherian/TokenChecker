#!/usr/bin/env python3
"""Unit and integration tests for Python/main.py."""

from __future__ import annotations

from collections import Counter
import csv
import io
import json
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path
import sys
import tempfile
import threading
import unittest

sys.path.insert(0, str(Path(__file__).resolve().parents[1] / "Python"))
import main as tc  # noqa: E402

VALID_TOKEN_1 = "123456789:ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghi"
VALID_TOKEN_2 = "987654321:ZYXWVUTSRQPONMLKJIHGFEDCBAabcdefghi"
INVALID_TOKEN = "111222333:INVALIDTOKEN12345678901234567890123"
RATE_LIMIT_TOKEN = "444555666:RATELIMITEDTOKEN1234567890123456789"
BAD_FORMAT_TOKEN = "not-a-valid-token"


class _MockTelegramState:
    def __init__(self) -> None:
        self.calls: Counter[tuple[str, str]] = Counter()
        self.rate_limit_hits = 0
        self.last_webhook_payloads: list[tuple[str, str, dict]] = []
        self.lock = threading.Lock()


def _make_handler(state: _MockTelegramState):
    class MockTelegramHandler(BaseHTTPRequestHandler):
        def log_message(self, fmt: str, *args) -> None:  # pragma: no cover
            pass

        def _send_json(self, code: int, body: dict) -> None:
            raw = json.dumps(body).encode("utf-8")
            self.send_response(code)
            self.send_header("Content-Type", "application/json")
            self.send_header("Content-Length", str(len(raw)))
            self.end_headers()
            self.wfile.write(raw)

        def do_GET(self) -> None:
            parts = self.path.strip("/").split("/")
            if len(parts) < 2 or not parts[0].startswith("bot"):
                self._send_json(404, {"ok": False, "description": "Not Found"})
                return
            token = parts[0][3:]
            method = parts[1].split("?", 1)[0]

            with state.lock:
                state.calls[(token, method)] += 1

            if method == "getMe":
                if token == VALID_TOKEN_1:
                    self._send_json(200, {
                        "ok": True,
                        "result": {
                            "id": 123456789,
                            "is_bot": True,
                            "first_name": "AlphaBot",
                            "username": "alpha_test_bot",
                            "can_join_groups": True,
                            "can_read_all_group_messages": False,
                            "supports_inline_queries": True,
                            "can_connect_to_business": False,
                        },
                    })
                elif token == VALID_TOKEN_2:
                    self._send_json(200, {
                        "ok": True,
                        "result": {
                            "id": 987654321,
                            "is_bot": True,
                            "first_name": "BetaBot",
                            "username": "beta_test_bot",
                            "can_join_groups": False,
                            "can_read_all_group_messages": False,
                            "supports_inline_queries": False,
                        },
                    })
                elif token == RATE_LIMIT_TOKEN:
                    with state.lock:
                        state.rate_limit_hits += 1
                        hit = state.rate_limit_hits
                    if hit == 1:
                        self._send_json(429, {
                            "ok": False,
                            "error_code": 429,
                            "description": "Too Many Requests: retry after 1",
                            "parameters": {"retry_after": 0},
                        })
                    else:
                        self._send_json(200, {
                            "ok": True,
                            "result": {"id": 444555666, "is_bot": True, "first_name": "RateBot"},
                        })
                else:
                    self._send_json(401, {"ok": False, "error_code": 401, "description": "Unauthorized"})
                return

            if method == "getWebhookInfo":
                if token == VALID_TOKEN_1:
                    self._send_json(200, {
                        "ok": True,
                        "result": {
                            "url": "https://example.com/hook1",
                            "has_custom_certificate": False,
                            "pending_update_count": 3,
                            "ip_address": "93.184.216.34",
                        },
                    })
                elif token == VALID_TOKEN_2:
                    self._send_json(200, {
                        "ok": True,
                        "result": {
                            "url": "",
                            "has_custom_certificate": False,
                            "pending_update_count": 0,
                        },
                    })
                else:
                    self._send_json(401, {"ok": False, "description": "Unauthorized"})
                return

            if method == "getMyCommands":
                self._send_json(200, {"ok": True, "result": [{"command": "start", "description": "Start bot"}]})
                return

            if method == "getMyName":
                self._send_json(200, {"ok": True, "result": {"name": "AlphaBot Pro"}})
                return

            if method == "getMyDescription":
                self._send_json(200, {"ok": True, "result": {"description": "Test automation bot"}})
                return

            self._send_json(404, {"ok": False, "description": "Unknown method"})

        def do_POST(self) -> None:
            parts = self.path.strip("/").split("/")
            token = parts[0][3:]
            method = parts[1].split("?", 1)[0]
            length = int(self.headers.get("Content-Length", "0"))
            raw = self.rfile.read(length) if length else b"{}"
            payload = json.loads(raw.decode("utf-8"))

            with state.lock:
                state.calls[(token, method)] += 1
                state.last_webhook_payloads.append((token, method, payload))

            if method == "setWebhook":
                self._send_json(200, {"ok": True, "result": True, "description": "Webhook was set"})
            elif method == "deleteWebhook":
                self._send_json(200, {"ok": True, "result": True, "description": "Webhook was deleted"})
            elif method in ("setMyCommands", "deleteMyCommands"):
                self._send_json(200, {"ok": True, "result": True})
            elif method == "sendMessage":
                self._send_json(200, {"ok": True, "result": {"message_id": 777, "text": payload.get("text", "")}})
            elif method == "getUpdates":
                self._send_json(200, {
                    "ok": True,
                    "result": [{"update_id": 101, "message": {"chat": {"id": 55, "type": "private"}, "from": {"username": "tester"}, "text": "/start"}}],
                })
            else:
                self._send_json(404, {"ok": False, "description": "Unknown method"})

    return MockTelegramHandler


class TestTokenCheckerPython(unittest.TestCase):
    def setUp(self) -> None:
        self.state = _MockTelegramState()
        self.server = ThreadingHTTPServer(("127.0.0.1", 0), _make_handler(self.state))
        self.port = self.server.server_address[1]
        self.thread = threading.Thread(target=self.server.serve_forever, daemon=True)
        self.thread.start()
        self.base_url = f"http://127.0.0.1:{self.port}"

    def tearDown(self) -> None:
        self.server.shutdown()
        self.server.server_close()

    def test_parse_and_validate_tokens(self) -> None:
        lines = [
            "  # comment line\n",
            "\n",
            f"  {VALID_TOKEN_1}  \n",
            f"{VALID_TOKEN_1}\n",  # duplicate
            f"{BAD_FORMAT_TOKEN}\n",
            f"{INVALID_TOKEN}\n",
        ]
        tokens, dups = tc.parse_tokens_from_lines(lines)
        self.assertEqual(dups, 1)
        self.assertEqual(tokens, [VALID_TOKEN_1, BAD_FORMAT_TOKEN, INVALID_TOKEN])
        self.assertTrue(tc.validate_token_format(VALID_TOKEN_1))
        self.assertFalse(tc.validate_token_format(BAD_FORMAT_TOKEN))

    def test_mask_token(self) -> None:
        masked = tc.mask_token(VALID_TOKEN_1)
        self.assertTrue(masked.startswith("123456789:ABCD..."))
        self.assertTrue(masked.endswith("fghi"))
        self.assertNotIn("EFGHIJKLMNOP", masked)

    def test_single_pass_getme_and_concurrent_check(self) -> None:
        tokens = [VALID_TOKEN_1, BAD_FORMAT_TOKEN, INVALID_TOKEN, VALID_TOKEN_2]
        with tc.TelegramAPIClient(api_base=self.base_url, max_retries=1) as client:
            results = tc.check_tokens(
                tokens=tokens,
                client=client,
                workers=4,
                check_format=True,
                fetch_webhook=True,
            )

        self.assertEqual([r.status for r in results], ["valid", "invalid_format", "invalid", "valid"])
        # getMe must be called ONCE per valid/invalid token, NEVER for invalid_format, NEVER twice!
        self.assertEqual(self.state.calls[(VALID_TOKEN_1, "getMe")], 1)
        self.assertEqual(self.state.calls[(VALID_TOKEN_2, "getMe")], 1)
        self.assertEqual(self.state.calls[(BAD_FORMAT_TOKEN, "getMe")], 0)
        self.assertEqual(self.state.calls[(VALID_TOKEN_1, "getWebhookInfo")], 1)
        self.assertEqual(self.state.calls[(INVALID_TOKEN, "getWebhookInfo")], 0)

        # Verify full JSON, CSV, and TXT formatting
        json_out = json.loads(tc.format_results(results, mode="full", fmt="json", mask=True, duplicates_removed=2))
        self.assertEqual(json_out["summary"]["valid"], 2)
        self.assertEqual(json_out["summary"]["invalid"], 2)
        self.assertEqual(json_out["summary"]["duplicates_skipped"], 2)
        self.assertEqual(json_out["results"][0]["bot"]["username"], "@alpha_test_bot")
        self.assertEqual(json_out["results"][0]["webhook"]["url"], "https://example.com/hook1")
        self.assertEqual(json_out["results"][3]["webhook"]["url"], "Empty")
        self.assertIn("...", json_out["results"][0]["token"])

        csv_out = tc.format_results(results, mode="getme", fmt="csv")
        rows = list(csv.reader(io.StringIO(csv_out)))
        self.assertEqual(len(rows), 3)  # header + 2 valid bots
        self.assertEqual(rows[1][3], "@alpha_test_bot")

        txt_out = tc.format_results(results, mode="full", fmt="txt")
        self.assertIn("Username : @alpha_test_bot", txt_out)
        self.assertIn("URL : https://example.com/hook1", txt_out)

    def test_rate_limit_retry_recovery(self) -> None:
        with tc.TelegramAPIClient(api_base=self.base_url, max_retries=2) as client:
            results = tc.check_tokens([RATE_LIMIT_TOKEN], client=client, workers=1)

        self.assertEqual(results[0].status, "valid")
        self.assertEqual(results[0].bot_info["first_name"], "RateBot")
        self.assertEqual(self.state.calls[(RATE_LIMIT_TOKEN, "getMe")], 2)

    def test_webhook_set_and_delete(self) -> None:
        with tc.TelegramAPIClient(api_base=self.base_url) as client:
            set_resp = client.call(
                VALID_TOKEN_1,
                "setWebhook",
                {
                    "url": "https://example.com/bot?a=1&b=2",
                    "secret_token": "super-secret",
                    "drop_pending_updates": True,
                },
            )
            del_resp = client.call(VALID_TOKEN_1, "deleteWebhook", {"drop_pending_updates": True})

        self.assertTrue(set_resp["ok"])
        self.assertTrue(del_resp["ok"])
        self.assertEqual(self.state.last_webhook_payloads[0][2]["url"], "https://example.com/bot?a=1&b=2")
        self.assertEqual(self.state.last_webhook_payloads[0][2]["secret_token"], "super-secret")

    def test_cli_check_command(self) -> None:
        orig_base = tc.TELEGRAM_API_BASE
        try:
            with tempfile.TemporaryDirectory() as tmpdir:
                in_file = Path(tmpdir) / "tokens.txt"
                out_file = Path(tmpdir) / "out.json"
                in_file.write_text(f"{VALID_TOKEN_1}\n{BAD_FORMAT_TOKEN}\n", encoding="utf-8")

                # Patch api_base default for CLI run
                orig_init = tc.TelegramAPIClient.__init__

                def patched_init(self_client, timeout=10.0, proxy=None, max_retries=2, pool_size=10, api_base=self.base_url):
                    orig_init(self_client, timeout=timeout, proxy=proxy, max_retries=max_retries, pool_size=pool_size, api_base=self.base_url)

                tc.TelegramAPIClient.__init__ = patched_init
                try:
                    code = tc.main([
                        "check",
                        "-i", str(in_file),
                        "-o", str(out_file),
                        "--mode", "getme",
                        "--format", "json",
                        "--quiet",
                    ])
                finally:
                    tc.TelegramAPIClient.__init__ = orig_init

                self.assertEqual(code, 0)
                data = json.loads(out_file.read_text(encoding="utf-8"))
                self.assertEqual(data["summary"]["valid"], 1)
                self.assertEqual(data["summary"]["invalid"], 1)
        finally:
            tc.TELEGRAM_API_BASE = orig_base

    def test_inspect_commands_send_updates_and_extract(self) -> None:
        with tc.TelegramAPIClient(api_base=self.base_url) as client:
            profile = tc.inspect_bot(client, VALID_TOKEN_1, mask=True)
            self.assertTrue(profile["ok"])
            self.assertEqual(profile["name"], "AlphaBot Pro")
            self.assertEqual(profile["description"], "Test automation bot")
            self.assertEqual(profile["commands"][0]["command"], "start")
            self.assertEqual(profile["webhook"]["url"], "https://example.com/hook1")

            cmds = tc.parse_command_specs(["/Start=Begin", "help:Show help"])
            self.assertEqual(cmds, [{"command": "start", "description": "Begin"}, {"command": "help", "description": "Show help"}])
            cmd_resp = client.call(VALID_TOKEN_1, "setMyCommands", {"commands": cmds})
            self.assertTrue(cmd_resp["ok"])

            send_resp = client.call(VALID_TOKEN_1, "sendMessage", {"chat_id": "55", "text": "ping"})
            self.assertTrue(send_resp["ok"])
            self.assertEqual(send_resp["result"]["message_id"], 777)

            upd_resp = client.call(VALID_TOKEN_1, "getUpdates", {"limit": 5, "timeout": 0})
            self.assertTrue(upd_resp["ok"])
            self.assertEqual(upd_resp["result"][0]["update_id"], 101)

        raw_log = f"BOT_TOKEN={VALID_TOKEN_1}\nbackup={VALID_TOKEN_1}\nother={VALID_TOKEN_2} ok\n"
        extracted, dups = tc.extract_tokens_from_text(raw_log)
        self.assertEqual(dups, 1)
        self.assertEqual(extracted, [VALID_TOKEN_1, VALID_TOKEN_2])


if __name__ == "__main__":
    unittest.main()
