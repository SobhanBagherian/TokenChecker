#!/usr/bin/env python3
"""
TokenChecker - High-speed Telegram Bot Token Checker & Webhook Manager.

Author: Sobhan Bagherian
License: MIT
"""

from __future__ import annotations

import argparse
from concurrent.futures import ThreadPoolExecutor, as_completed
import csv
from dataclasses import dataclass, field
import io
import json
import re
import sys
import threading
import time
from typing import Any, Callable, Iterable

import requests
from requests.adapters import HTTPAdapter

VERSION = "1.0.0"
TELEGRAM_API_BASE = "https://api.telegram.org"
TOKEN_PATTERN = re.compile(r"^\d{6,15}:[A-Za-z0-9_-]{25,64}$")

DEFAULT_WORKERS = 10
MAX_WORKERS = 50
DEFAULT_TIMEOUT = 10.0
DEFAULT_RETRIES = 2
MAX_RETRY_AFTER = 15.0


class Palette:
    """ANSI color helper that disables styling on non-TTY streams or --no-color."""

    def __init__(self, enabled: bool) -> None:
        self.enabled = enabled
        self.green = "\033[92m" if enabled else ""
        self.red = "\033[91m" if enabled else ""
        self.yellow = "\033[93m" if enabled else ""
        self.cyan = "\033[96m" if enabled else ""
        self.dim = "\033[2m" if enabled else ""
        self.bold = "\033[1m" if enabled else ""
        self.reset = "\033[0m" if enabled else ""


@dataclass
class BotCheckResult:
    """Result record for a single Telegram bot token check."""

    token: str
    status: str  # "valid" | "invalid" | "invalid_format" | "error"
    bot_info: dict[str, Any] = field(default_factory=dict)
    webhook_info: dict[str, Any] = field(default_factory=dict)
    error: str = ""

    @property
    def is_valid(self) -> bool:
        return self.status == "valid"


def mask_token(token: str) -> str:
    """Return a masked representation keeping the bot ID and last 4 secret chars."""
    if ":" not in token:
        if len(token) <= 8:
            return "*" * len(token)
        return f"{token[:4]}...{token[-4:]}"
    bot_id, secret = token.split(":", 1)
    if len(secret) <= 8:
        return f"{bot_id}:{'*' * len(secret)}"
    return f"{bot_id}:{secret[:4]}...{secret[-4:]}"


def validate_token_format(token: str) -> bool:
    """Validate Telegram bot token structure (<digits>:<secret>)."""
    return bool(TOKEN_PATTERN.match(token))


def parse_tokens_from_lines(lines: Iterable[str]) -> tuple[list[str], int]:
    """Strip lines, skip blanks/comments, and deduplicate while preserving order."""
    seen: set[str] = set()
    unique: list[str] = []
    duplicates = 0

    for raw_line in lines:
        token = raw_line.strip()
        if not token or token.startswith("#"):
            continue
        if token in seen:
            duplicates += 1
            continue
        seen.add(token)
        unique.append(token)

    return unique, duplicates


def load_tokens(input_path: str | None, single_token: str | None) -> tuple[list[str], int]:
    """Load tokens from a single-token argument, file path, or stdin ('-')."""
    if single_token is not None:
        return parse_tokens_from_lines([single_token])

    if input_path is None:
        raise ValueError("Either --input or --token must be provided.")

    if input_path == "-":
        return parse_tokens_from_lines(sys.stdin)

    with open(input_path, "r", encoding="utf-8") as handle:
        return parse_tokens_from_lines(handle)


class TelegramAPIClient:
    """Thread-safe Telegram Bot API client with connection pooling and retry logic."""

    def __init__(
        self,
        timeout: float = DEFAULT_TIMEOUT,
        proxy: str | None = None,
        max_retries: int = DEFAULT_RETRIES,
        pool_size: int = DEFAULT_WORKERS,
        api_base: str = TELEGRAM_API_BASE,
    ) -> None:
        self.timeout = timeout
        self.proxy = proxy
        self.max_retries = max(0, max_retries)
        self.pool_size = max(1, pool_size)
        self.api_base = api_base.rstrip("/")
        self._local = threading.local()
        self._sessions: list[requests.Session] = []
        self._sessions_lock = threading.Lock()

    def _get_session(self) -> requests.Session:
        session = getattr(self._local, "session", None)
        if session is None:
            session = requests.Session()
            adapter = HTTPAdapter(pool_connections=self.pool_size, pool_maxsize=self.pool_size)
            session.mount("https://", adapter)
            session.mount("http://", adapter)
            session.headers.update({"User-Agent": f"TokenChecker/{VERSION}"})
            if self.proxy:
                session.proxies.update({"http": self.proxy, "https": self.proxy})
            self._local.session = session
            with self._sessions_lock:
                self._sessions.append(session)
        return session

    def close(self) -> None:
        """Close all thread-local HTTP sessions."""
        with self._sessions_lock:
            for session in self._sessions:
                session.close()
            self._sessions.clear()

    def __enter__(self) -> "TelegramAPIClient":
        return self

    def __exit__(self, *_: Any) -> None:
        self.close()

    def call(
        self,
        token: str,
        method: str,
        payload: dict[str, Any] | None = None,
    ) -> dict[str, Any]:
        """Call a Telegram Bot API method with retries and 429 rate-limit handling."""
        url = f"{self.api_base}/bot{token}/{method}"
        session = self._get_session()
        last_error = "Unknown network error"

        for attempt in range(self.max_retries + 1):
            try:
                if payload is not None:
                    response = session.post(url, json=payload, timeout=self.timeout)
                else:
                    response = session.get(url, timeout=self.timeout)
            except requests.RequestException as exc:
                last_error = str(exc)
                if attempt < self.max_retries:
                    time.sleep(0.5 * (2**attempt))
                    continue
                return {
                    "ok": False,
                    "status_code": 0,
                    "description": last_error,
                    "error_type": "network",
                }

            try:
                data = response.json()
            except ValueError:
                data = {}

            if response.status_code == 429:
                retry_after = float(
                    data.get("parameters", {}).get("retry_after", 1.0)
                )
                if attempt < self.max_retries and retry_after <= MAX_RETRY_AFTER:
                    time.sleep(min(retry_after, MAX_RETRY_AFTER))
                    continue
                return {
                    "ok": False,
                    "status_code": 429,
                    "description": data.get("description", "Too Many Requests"),
                    "error_type": "rate_limit",
                }

            if response.status_code >= 500 and attempt < self.max_retries:
                last_error = f"HTTP {response.status_code}"
                time.sleep(0.5 * (2**attempt))
                continue

            if not isinstance(data, dict):
                return {
                    "ok": False,
                    "status_code": response.status_code,
                    "description": f"Invalid JSON response (HTTP {response.status_code})",
                    "error_type": "http",
                }

            if data.get("ok") is True:
                return {
                    "ok": True,
                    "status_code": response.status_code,
                    "result": data.get("result", {}),
                    "description": data.get("description", ""),
                }

            error_type = "auth" if response.status_code in (401, 404) else "api"
            return {
                "ok": False,
                "status_code": response.status_code,
                "description": data.get("description", f"HTTP {response.status_code}"),
                "error_type": error_type,
            }

        return {
            "ok": False,
            "status_code": 0,
            "description": last_error,
            "error_type": "network",
        }


def _check_single_token(
    client: TelegramAPIClient,
    token: str,
    fetch_webhook: bool,
) -> BotCheckResult:
    """Validate a single token via getMe, optionally fetching getWebhookInfo."""
    me_resp = client.call(token, "getMe")
    if not me_resp.get("ok"):
        error_type = me_resp.get("error_type", "api")
        status = "error" if error_type in ("network", "rate_limit", "http") else "invalid"
        return BotCheckResult(
            token=token,
            status=status,
            error=me_resp.get("description", "Unauthorized"),
        )

    bot_info = me_resp.get("result") or {}
    webhook_info: dict[str, Any] = {}
    if fetch_webhook:
        wh_resp = client.call(token, "getWebhookInfo")
        if wh_resp.get("ok"):
            webhook_info = wh_resp.get("result") or {}
        else:
            webhook_info = {"error": wh_resp.get("description", "Failed to fetch webhook info")}

    return BotCheckResult(
        token=token,
        status="valid",
        bot_info=bot_info,
        webhook_info=webhook_info,
    )


def check_tokens(
    tokens: list[str],
    client: TelegramAPIClient,
    workers: int = DEFAULT_WORKERS,
    check_format: bool = True,
    fetch_webhook: bool = False,
    on_result: Callable[[BotCheckResult], None] | None = None,
) -> list[BotCheckResult]:
    """Check a batch of tokens concurrently while preserving original order."""
    worker_count = max(1, min(workers, MAX_WORKERS))
    results: dict[int, BotCheckResult] = {}
    to_check: list[tuple[int, str]] = []

    for idx, token in enumerate(tokens):
        if check_format and not validate_token_format(token):
            res = BotCheckResult(
                token=token,
                status="invalid_format",
                error="Invalid Telegram bot token format",
            )
            results[idx] = res
            if on_result:
                on_result(res)
        else:
            to_check.append((idx, token))

    if to_check:
        with ThreadPoolExecutor(max_workers=min(worker_count, len(to_check))) as pool:
            future_map = {
                pool.submit(_check_single_token, client, token, fetch_webhook): idx
                for idx, token in to_check
            }
            for future in as_completed(future_map):
                idx = future_map[future]
                try:
                    res = future.result()
                except Exception as exc:  # pragma: no cover - defensive guard
                    res = BotCheckResult(token=tokens[idx], status="error", error=str(exc))
                results[idx] = res
                if on_result:
                    on_result(res)

    return [results[i] for i in range(len(tokens))]


def _serialize_bot_info(info: dict[str, Any]) -> dict[str, Any]:
    """Normalize Telegram getMe result fields with safe defaults."""
    username = info.get("username")
    return {
        "id": info.get("id"),
        "first_name": info.get("first_name", ""),
        "username": f"@{username}" if username else "",
        "can_join_groups": info.get("can_join_groups"),
        "can_read_all_group_messages": info.get("can_read_all_group_messages"),
        "supports_inline_queries": info.get("supports_inline_queries"),
        "can_connect_to_business": info.get("can_connect_to_business"),
        "has_main_web_app": info.get("has_main_web_app"),
    }


def _serialize_webhook_info(info: dict[str, Any]) -> dict[str, Any]:
    """Normalize Telegram getWebhookInfo result fields with safe defaults."""
    if "error" in info and len(info) == 1:
        return {"error": info["error"]}
    url = info.get("url") or ""
    return {
        "url": url if url else "Empty",
        "has_custom_certificate": info.get("has_custom_certificate", False),
        "pending_update_count": info.get("pending_update_count", 0),
        "ip_address": info.get("ip_address", ""),
        "max_connections": info.get("max_connections"),
        "last_error_date": info.get("last_error_date"),
        "last_error_message": info.get("last_error_message", ""),
    }


def format_results(
    results: list[BotCheckResult],
    mode: str = "tokens",
    fmt: str = "txt",
    mask: bool = False,
    duplicates_removed: int = 0,
) -> str:
    """Format valid token check results in txt, json, or csv format."""
    valid_results = [r for r in results if r.is_valid]
    display_tok = lambda t: mask_token(t) if mask else t

    if fmt == "json":
        items: list[dict[str, Any]] = []
        for res in results:
            entry: dict[str, Any] = {
                "token": display_tok(res.token),
                "status": res.status,
            }
            if res.error:
                entry["error"] = res.error
            if res.is_valid:
                if mode in ("getme", "full"):
                    entry["bot"] = _serialize_bot_info(res.bot_info)
                if mode in ("webhook", "full"):
                    entry["webhook"] = _serialize_webhook_info(res.webhook_info)
            items.append(entry)

        payload = {
            "summary": {
                "total": len(results),
                "valid": len(valid_results),
                "invalid": sum(1 for r in results if r.status in ("invalid", "invalid_format")),
                "errors": sum(1 for r in results if r.status == "error"),
                "duplicates_skipped": duplicates_removed,
            },
            "results": items,
        }
        return json.dumps(payload, indent=2, ensure_ascii=False) + "\n"

    if fmt == "csv":
        buf = io.StringIO()
        writer = csv.writer(buf)
        if mode == "tokens":
            writer.writerow(["token", "status"])
            for res in valid_results:
                writer.writerow([display_tok(res.token), res.status])
        elif mode == "getme":
            writer.writerow([
                "token", "id", "first_name", "username",
                "can_join_groups", "can_read_all_group_messages",
                "supports_inline_queries", "can_connect_to_business",
            ])
            for res in valid_results:
                bot = _serialize_bot_info(res.bot_info)
                writer.writerow([
                    display_tok(res.token), bot["id"], bot["first_name"], bot["username"],
                    bot["can_join_groups"], bot["can_read_all_group_messages"],
                    bot["supports_inline_queries"], bot["can_connect_to_business"],
                ])
        elif mode == "webhook":
            writer.writerow([
                "token", "url", "has_custom_certificate",
                "pending_update_count", "ip_address", "last_error_message",
            ])
            for res in valid_results:
                wh = _serialize_webhook_info(res.webhook_info)
                writer.writerow([
                    display_tok(res.token), wh.get("url", ""), wh.get("has_custom_certificate", ""),
                    wh.get("pending_update_count", ""), wh.get("ip_address", ""),
                    wh.get("last_error_message", ""),
                ])
        else:  # full
            writer.writerow([
                "token", "id", "first_name", "username",
                "can_join_groups", "can_read_all_group_messages",
                "supports_inline_queries", "can_connect_to_business",
                "webhook_url", "has_custom_certificate",
                "pending_update_count", "ip_address", "last_error_message",
            ])
            for res in valid_results:
                bot = _serialize_bot_info(res.bot_info)
                wh = _serialize_webhook_info(res.webhook_info)
                writer.writerow([
                    display_tok(res.token), bot["id"], bot["first_name"], bot["username"],
                    bot["can_join_groups"], bot["can_read_all_group_messages"],
                    bot["supports_inline_queries"], bot["can_connect_to_business"],
                    wh.get("url", ""), wh.get("has_custom_certificate", ""),
                    wh.get("pending_update_count", ""), wh.get("ip_address", ""),
                    wh.get("last_error_message", ""),
                ])
        return buf.getvalue()

    # Plain text format
    if mode == "tokens":
        return "".join(f"{display_tok(res.token)}\n" for res in valid_results)

    blocks: list[str] = []
    for res in valid_results:
        lines = ["# ------------------------------ #", display_tok(res.token)]
        if mode in ("getme", "full"):
            bot = _serialize_bot_info(res.bot_info)
            lines.extend([
                f"ID Bot : {bot['id']}",
                f"First name : {bot['first_name']}",
                f"Username : {bot['username'] or 'N/A'}",
                f"Can join groups : {bot['can_join_groups']}",
                f"Can read all group messages : {bot['can_read_all_group_messages']}",
                f"Supports inline queries : {bot['supports_inline_queries']}",
                f"Can connect to business : {bot['can_connect_to_business']}",
            ])
        if mode in ("webhook", "full"):
            wh = _serialize_webhook_info(res.webhook_info)
            if "error" in wh:
                lines.append(f"Webhook Error : {wh['error']}")
            else:
                lines.extend([
                    f"URL : {wh['url']}",
                    f"Has custom certificate : {wh['has_custom_certificate']}",
                    f"Pending update count : {wh['pending_update_count']}",
                ])
                if wh.get("ip_address"):
                    lines.append(f"IP address : {wh['ip_address']}")
                if wh.get("last_error_message"):
                    lines.append(f"Last error : {wh['last_error_message']}")
        lines.append("# ------------------------------ #")
        blocks.append("\n".join(lines))

    return ("\n\n".join(blocks) + "\n") if blocks else ""


def _add_common_network_args(parser: argparse.ArgumentParser) -> None:
    parser.add_argument(
        "--workers",
        type=int,
        default=DEFAULT_WORKERS,
        help=f"Concurrent worker threads (1-{MAX_WORKERS}, default: {DEFAULT_WORKERS})",
    )
    parser.add_argument(
        "--timeout",
        type=float,
        default=DEFAULT_TIMEOUT,
        help=f"HTTP request timeout in seconds (default: {DEFAULT_TIMEOUT})",
    )
    parser.add_argument(
        "--retries",
        type=int,
        default=DEFAULT_RETRIES,
        help=f"Retry attempts on transient errors or 429 rate limits (default: {DEFAULT_RETRIES})",
    )
    parser.add_argument(
        "--proxy",
        type=str,
        default=None,
        help="Optional HTTP/HTTPS/SOCKS5 proxy URL (e.g. http://127.0.0.1:10808)",
    )
    parser.add_argument(
        "--mask",
        action="store_true",
        help="Mask bot token secrets in terminal and output reports",
    )
    parser.add_argument(
        "--no-color",
        action="store_true",
        help="Disable ANSI colored terminal output",
    )
    parser.add_argument(
        "-q",
        "--quiet",
        action="store_true",
        help="Suppress per-token progress output",
    )


def build_parser() -> argparse.ArgumentParser:
    """Build the CLI argument parser with check and webhook subcommands."""
    parser = argparse.ArgumentParser(
        prog="tokenchecker",
        description="High-speed Telegram Bot Token Checker & Webhook Manager.",
    )
    parser.add_argument("--version", action="version", version=f"%(prog)s {VERSION}")
    subparsers = parser.add_subparsers(dest="command", required=True)

    # Subcommand: check
    check_parser = subparsers.add_parser(
        "check",
        help="Validate bot tokens and optionally export bot/webhook details",
    )
    source_group = check_parser.add_mutually_exclusive_group(required=True)
    source_group.add_argument("-i", "--input", help="Path to token list file (or '-' for stdin)")
    source_group.add_argument("-t", "--token", help="Single bot token to check")
    check_parser.add_argument(
        "-o", "--output", default=None, help="Output file path (omit to skip file export or use '-' for stdout)"
    )
    check_parser.add_argument(
        "--mode",
        choices=["tokens", "getme", "webhook", "full"],
        default="tokens",
        help="Data to include in output (default: tokens)",
    )
    check_parser.add_argument(
        "--format",
        dest="output_format",
        choices=["txt", "json", "csv"],
        default="txt",
        help="Output serialization format (default: txt)",
    )
    check_parser.add_argument(
        "--no-format-check",
        action="store_true",
        help="Send malformed tokens to Telegram API instead of failing locally",
    )
    _add_common_network_args(check_parser)

    # Subcommand: webhook
    wh_parser = subparsers.add_parser(
        "webhook",
        help="Inspect, set, or delete Telegram bot webhooks",
    )
    wh_subparsers = wh_parser.add_subparsers(dest="webhook_action", required=True)

    for action_name, help_text in [
        ("info", "Get current webhook configuration"),
        ("set", "Set a webhook URL on one or more bot tokens"),
        ("delete", "Delete webhook from one or more bot tokens"),
    ]:
        sub = wh_subparsers.add_parser(action_name, help=help_text)
        src = sub.add_mutually_exclusive_group(required=True)
        src.add_argument("-t", "--token", help="Single bot token")
        src.add_argument("-i", "--input", help="Path to token list file (or '-' for stdin)")

        if action_name == "set":
            sub.add_argument("--url", required=True, help="HTTPS webhook endpoint URL")
            sub.add_argument("--secret-token", default=None, help="Optional X-Telegram-Bot-Api-Secret-Token header value")
            sub.add_argument("--max-connections", type=int, default=None, help="Max simultaneous HTTPS connections (1-100)")
            sub.add_argument("--ip-address", default=None, help="Fixed IP address to send webhook requests to")
            sub.add_argument("--drop-pending", action="store_true", help="Drop all pending updates")
        elif action_name == "delete":
            sub.add_argument("--drop-pending", action="store_true", help="Drop all pending updates")

        sub.add_argument("--json", action="store_true", dest="json_output", help="Print results as JSON")
        _add_common_network_args(sub)

    return parser


def _run_check(args: argparse.Namespace, palette: Palette) -> int:
    try:
        tokens, duplicates = load_tokens(args.input, args.token)
    except FileNotFoundError:
        print(f"{palette.red}Error: Input file not found: {args.input}{palette.reset}", file=sys.stderr)
        return 1
    except OSError as exc:
        print(f"{palette.red}Error reading input: {exc}{palette.reset}", file=sys.stderr)
        return 1

    if not tokens:
        print(f"{palette.yellow}No tokens found to check.{palette.reset}", file=sys.stderr)
        return 1

    fetch_webhook = args.mode in ("webhook", "full")
    print_lock = threading.Lock()
    progress_to_stderr = args.output == "-" or (args.output is None and args.output_format == "json")
    log_stream = sys.stderr if progress_to_stderr else sys.stdout

    def on_result(res: BotCheckResult) -> None:
        if args.quiet:
            return
        tok_label = mask_token(res.token) if args.mask else res.token
        with print_lock:
            if res.status == "valid":
                username = res.bot_info.get("username")
                tag = f" (@{username})" if username else ""
                print(f"{palette.green}[+] {tok_label}{tag}{palette.reset}", file=log_stream)
            elif res.status == "invalid_format":
                print(f"{palette.yellow}[!] {tok_label} (invalid format){palette.reset}", file=log_stream)
            elif res.status == "error":
                print(f"{palette.yellow}[?] {tok_label} ({res.error}){palette.reset}", file=log_stream)
            else:
                print(f"{palette.red}[-] {tok_label}{palette.reset}", file=log_stream)

    with TelegramAPIClient(
        timeout=args.timeout,
        proxy=args.proxy,
        max_retries=args.retries,
        pool_size=args.workers,
    ) as client:
        results = check_tokens(
            tokens=tokens,
            client=client,
            workers=args.workers,
            check_format=not args.no_format_check,
            fetch_webhook=fetch_webhook,
            on_result=on_result,
        )

    valid_count = sum(1 for r in results if r.status == "valid")
    invalid_count = sum(1 for r in results if r.status in ("invalid", "invalid_format"))
    error_count = sum(1 for r in results if r.status == "error")

    if not args.quiet:
        print(
            f"\n{palette.green}Valid: {valid_count}{palette.reset} | "
            f"{palette.red}Invalid: {invalid_count}{palette.reset} | "
            f"{palette.yellow}Errors: {error_count}{palette.reset}"
            + (f" | {palette.dim}Duplicates skipped: {duplicates}{palette.reset}" if duplicates else ""),
            file=log_stream,
        )

    if args.output or args.output_format == "json":
        rendered = format_results(
            results=results,
            mode=args.mode,
            fmt=args.output_format,
            mask=args.mask,
            duplicates_removed=duplicates,
        )
        if args.output and args.output != "-":
            with open(args.output, "w", encoding="utf-8") as handle:
                handle.write(rendered)
            if not args.quiet:
                print(f"{palette.cyan}Saved output to {args.output}{palette.reset}", file=log_stream)
        elif args.output == "-" or args.output_format == "json":
            sys.stdout.write(rendered)

    return 0 if valid_count > 0 or error_count == 0 else 1


def _run_webhook(args: argparse.Namespace, palette: Palette) -> int:
    try:
        tokens, _ = load_tokens(args.input, args.token)
    except OSError as exc:
        print(f"{palette.red}Error reading input: {exc}{palette.reset}", file=sys.stderr)
        return 1

    if not tokens:
        print(f"{palette.yellow}No tokens provided.{palette.reset}", file=sys.stderr)
        return 1

    action = args.webhook_action
    if action == "info":
        method = "getWebhookInfo"
        payload: dict[str, Any] | None = None
    elif action == "set":
        method = "setWebhook"
        payload = {"url": args.url}
        if args.secret_token:
            payload["secret_token"] = args.secret_token
        if args.max_connections is not None:
            payload["max_connections"] = args.max_connections
        if args.ip_address:
            payload["ip_address"] = args.ip_address
        if args.drop_pending:
            payload["drop_pending_updates"] = True
    else:  # delete
        method = "deleteWebhook"
        payload = {"drop_pending_updates": True} if args.drop_pending else {}

    worker_count = max(1, min(args.workers, MAX_WORKERS, len(tokens)))
    responses: list[dict[str, Any]] = []

    with TelegramAPIClient(
        timeout=args.timeout,
        proxy=args.proxy,
        max_retries=args.retries,
        pool_size=worker_count,
    ) as client:
        with ThreadPoolExecutor(max_workers=worker_count) as pool:
            future_map = {
                pool.submit(client.call, token, method, payload): idx
                for idx, token in enumerate(tokens)
            }
            ordered: dict[int, dict[str, Any]] = {}
            for future in as_completed(future_map):
                idx = future_map[future]
                ordered[idx] = future.result()

        for idx, token in enumerate(tokens):
            resp = ordered[idx]
            tok_label = mask_token(token) if args.mask else token
            entry: dict[str, Any] = {
                "token": tok_label,
                "ok": bool(resp.get("ok")),
                "description": resp.get("description", ""),
            }
            if action == "info" and resp.get("ok"):
                entry["webhook"] = _serialize_webhook_info(resp.get("result") or {})
            elif action == "set" and resp.get("ok"):
                entry["url"] = args.url
            responses.append(entry)

    if args.json_output:
        print(json.dumps(responses, indent=2, ensure_ascii=False))
    elif not args.quiet:
        for item in responses:
            if item["ok"]:
                if action == "info":
                    wh = item["webhook"]
                    print(
                        f"{palette.green}[+] {item['token']}{palette.reset} -> "
                        f"URL: {wh['url']} | Pending: {wh['pending_update_count']}"
                    )
                else:
                    desc = item["description"] or "Success"
                    print(f"{palette.green}[+] {item['token']}{palette.reset} -> {desc}")
            else:
                print(f"{palette.red}[-] {item['token']}{palette.reset} -> {item['description']}")

    return 0 if all(item["ok"] for item in responses) else 1


def main(argv: list[str] | None = None) -> int:
    """CLI entrypoint."""
    parser = build_parser()
    args = parser.parse_args(argv)
    use_color = sys.stdout.isatty() and not getattr(args, "no_color", False)
    palette = Palette(enabled=use_color)

    try:
        if args.command == "check":
            return _run_check(args, palette)
        if args.command == "webhook":
            return _run_webhook(args, palette)
    except KeyboardInterrupt:
        print(f"\n{palette.yellow}Interrupted by user.{palette.reset}", file=sys.stderr)
        return 130
    return 1


if __name__ == "__main__":
    raise SystemExit(main())
