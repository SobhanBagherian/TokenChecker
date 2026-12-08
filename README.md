<div align="center">

  <a href="#-quick-overview"><img src="assets/banner.png" alt="TokenChecker Banner" width="100%"/></a>

  <br/>
  <br/>

  <p align="center">
    <a href="https://github.com/SobhanBagherian/TokenChecker"><img src="assets/badges/repo.png" height="20" alt="SobhanBagherian/TokenChecker"/></a>
    <a href="https://github.com/SobhanBagherian/TokenChecker/stargazers"><img src="https://badgen.net/github/stars/SobhanBagherian/TokenChecker?icon=github&color=00bcd4" height="20" alt="Stars"/></a>
    <a href="https://github.com/SobhanBagherian/TokenChecker/network/members"><img src="https://badgen.net/github/forks/SobhanBagherian/TokenChecker?icon=github&color=00bcd4" height="20" alt="Forks"/></a>
    <a href="https://github.com/SobhanBagherian/TokenChecker/releases/tag/v1.0.0"><img src="assets/badges/version.png" height="20" alt="Version v1.0.0"/></a>
    <a href="https://www.python.org/"><img src="assets/badges/python.png" height="20" alt="Python 3.10+"/></a>
    <a href="https://www.php.net/"><img src="assets/badges/php.png" height="20" alt="PHP 8.1+"/></a>
    <a href="https://core.telegram.org/bots/api"><img src="assets/badges/telegram.png" height="20" alt="Telegram Bot API"/></a>
    <a href="#gear-installation-from-scratch"><img src="assets/badges/platform.png" height="20" alt="Platform Linux | macOS | Windows"/></a>
    <a href="LICENSE"><img src="assets/badges/license.png" height="20" alt="License MIT"/></a>
  </p>

  <p align="center">
    <a href="https://github.com/SobhanBagherian"><img src="assets/badges/github.png" height="20" alt="GitHub"/></a>
    <a href="mailto:sobhanbagherian01@gmail.com"><img src="assets/badges/email.png" height="20" alt="Email"/></a>
  </p>

</div>

## 📖 Quick Overview

A fast, concurrent, and security-hardened **Telegram Bot Token Checker & Webhook Manager** available in both **Python 3** and **PHP 8**. Validate thousands of bot tokens concurrently with connection pooling, inspect `getMe` and `getWebhookInfo` metadata in a single pass, export structured `TXT` / `JSON` / `CSV` reports, and manage bot webhooks via CLI or a hardened HTTP JSON endpoint.

<div>&nbsp;</div>

<h2>🛠 Functionality Status and Reliability</h2>

<table>
  <thead>
    <tr>
      <th>Feature</th>
      <th>Status</th>
      <th>Reliability</th>
      <th>Notes</th>
    </tr>
  </thead>
  <tbody>
    <tr>
      <td><strong>Concurrent Token Checker</strong></td>
      <td>Stable</td>
      <td>High</td>
      <td>Thread-pooled <code>requests.Session</code> (Python) and <code>curl_multi</code> (PHP) with up to 50 workers and keep-alive reuse.</td>
    </tr>
    <tr>
      <td><strong>Format Pre-Validation &amp; Deduplication</strong></td>
      <td>Stable</td>
      <td>High</td>
      <td>Skips blank/comment lines, removes duplicates, and filters malformed tokens locally before hitting Telegram API.</td>
    </tr>
    <tr>
      <td><strong>Single-Pass Bot &amp; Webhook Export</strong></td>
      <td>Stable</td>
      <td>High</td>
      <td>Reuses the validation <code>getMe</code> payload (zero duplicate API calls) and exports <code>tokens</code>, <code>getme</code>, <code>webhook</code>, or <code>full</code> in <code>TXT</code>, <code>JSON</code>, and <code>CSV</code>.</td>
    </tr>
    <tr>
      <td><strong>Batch &amp; Single Webhook Manager</strong></td>
      <td>Stable</td>
      <td>High</td>
      <td>Inspect (<code>getWebhookInfo</code>), configure (<code>setWebhook</code> with <code>secret_token</code>, <code>max_connections</code>, <code>ip_address</code>), or delete webhooks across one or many bots.</td>
    </tr>
    <tr>
      <td><strong>Rate-Limit &amp; Proxy Resilience</strong></td>
      <td>Stable</td>
      <td>High</td>
      <td>Automatic retry with exponential backoff and Telegram <code>429 retry_after</code> handling, plus HTTP/HTTPS/SOCKS5 proxy support.</td>
    </tr>
    <tr>
      <td><strong>Hardened PHP HTTP JSON API</strong></td>
      <td>Stable</td>
      <td>High</td>
      <td>Accepts <code>POST</code> JSON or uploaded files only; eliminates arbitrary filesystem read/write and query-string token exposure.</td>
    </tr>
  </tbody>
</table>

> [!NOTE]
> - **Pre-Validation**: By default, tokens not matching `&lt;bot_id&gt;:&lt;secret&gt;` are flagged locally as `invalid_format` without wasting network requests. Pass `--no-format-check` to query the API anyway.
> - **Proxy Support**: Use `--proxy http://127.0.0.1:10808` (or `socks5h://127.0.0.1:10808` with `PySocks` installed) on restricted networks.
> - **Security Hardening**: In PHP HTTP mode, legacy `GET ?address=...&output=...` parameters are disabled (`405`) to prevent arbitrary file read/write and token leakage into server logs.

<div>&nbsp;</div>

<!-- About the Project -->
## :star2: About the Project
**TokenChecker** (`v1.0.0`) is built for Telegram bot developers, security auditors, and infrastructure maintainers who manage large fleets of bots or audit leaked/legacy bot credentials. Both the Python and PHP implementations share identical validation rules, single-pass caching, output schemas, and proxy/retry resilience.

<!-- Features -->
### 🎯 Features

- **High-Throughput Concurrency** - Parallel execution via Python `ThreadPoolExecutor` + thread-local `requests.Session` pooling and PHP `curl_multi_init` (`1`–`50` workers).
- **Zero Duplicate `getMe` Calls** - Caches the `getMe` response obtained during token validation so `getme` and `full` reports never hit Telegram twice for the same bot.
- **Multi-Format Reporting** - Export results as human-readable `TXT` blocks, structured `JSON` (with summary counts), or spreadsheet-ready `CSV`.
- **Full Webhook Lifecycle** - Query `getWebhookInfo`, set HTTPS webhooks (`--secret-token`, `--max-connections`, `--ip-address`, `--drop-pending`), or delete webhooks on single tokens or entire token lists.
- **Secret Masking (`--mask`)** - Redact bot token secrets in terminal output and exported reports while keeping the bot ID and last 4 characters visible.
- **Rate-Limit & Retry Handling** - Honors Telegram `429 Too Many Requests` (`retry_after`) and retries transient `5xx` or network timeouts automatically.
- **Dual PHP Runtime** - Run `PHP/checker.php` natively as a full-featured CLI tool or host it as a stateless `POST` JSON / `multipart/form-data` API endpoint.

<div>&nbsp;</div>

<!-- Installation -->
## :gear: Installation (From Scratch)

### 1. Install Runtime Dependencies

- **Ubuntu / Debian:**
  ```bash
  sudo apt update
  sudo apt install -y git python3 python3-pip php-cli php-curl
  ```

- **Arch Linux / Manjaro:**
  ```bash
  sudo pacman -S git python python-pip php
  ```

### 2. Clone & Install Python Requirements

```bash
git clone https://github.com/SobhanBagherian/TokenChecker.git
cd TokenChecker
pip3 install -r requirements.txt
```

> [!TIP]
> For SOCKS5 proxies in Python, install `PySocks` as well: `pip3 install PySocks`.

<div>&nbsp;</div>

<!-- Usage -->
## :rocket: Usage

### Python CLI (`Python/main.py`)

- **Check a token list and save valid tokens:**
  ```bash
  python3 Python/main.py check -i tokens.txt -o valid.txt
  ```

- **Export full bot + webhook details as JSON (masked secrets, 20 workers, via proxy):**
  ```bash
  python3 Python/main.py check -i tokens.txt --mode full --format json -o report.json --workers 20 --proxy http://127.0.0.1:10808 --mask
  ```

- **Check a single token or read from stdin:**
  ```bash
  python3 Python/main.py check -t "123456789:ABC..." --mode getme --format json
  cat tokens.txt | python3 Python/main.py check -i - --mode full --format csv -o bots.csv
  ```

- **Manage webhooks (single token or batch `-i tokens.txt`):**
  ```bash
  # Inspect webhook info
  python3 Python/main.py webhook info -t "123456789:ABC..." --json

  # Set webhook with secret token & drop pending updates
  python3 Python/main.py webhook set -t "123456789:ABC..." --url "https://example.com/hook" --secret-token "my-secret" --drop-pending

  # Delete webhook
  python3 Python/main.py webhook delete -i valid.txt --drop-pending
  ```

---

### PHP CLI (`PHP/checker.php`)

- **Check tokens and export JSON or CSV:**
  ```bash
  php PHP/checker.php --action=check --input=tokens.txt --mode=full --format=json --output=report.json --workers=20
  php PHP/checker.php --action=check --token="123456789:ABC..." --mode=getme --format=csv --output=bot.csv
  ```

- **Manage webhooks from PHP CLI:**
  ```bash
  php PHP/checker.php --action=webhook-info --token="123456789:ABC..." --format=json
  php PHP/checker.php --action=webhook-set --token="123456789:ABC..." --url="https://example.com/hook" --secret-token="my-secret" --drop-pending
  php PHP/checker.php --action=webhook-delete --input=valid.txt --drop-pending
  ```

---

### PHP Hardened HTTP JSON API (`PHP/checker.php`)

Host `PHP/checker.php` behind PHP-FPM / Nginx / Apache (or test locally with `php -S 127.0.0.1:8080 -t PHP`):

- **Check tokens via `POST` JSON:**
  ```bash
  curl -X POST http://127.0.0.1:8080/checker.php \
    -H "Content-Type: application/json" \
    -d '{"action":"check","mode":"full","format":"json","tokens":["123456789:ABC..."],"mask":true}'
  ```

- **Upload a token list file and download a CSV report:**
  ```bash
  curl -X POST http://127.0.0.1:8080/checker.php \
    -F "action=check" \
    -F "mode=getme" \
    -F "format=csv" \
    -F "download=true" \
    -F "file=@tokens.txt" -o report.csv
  ```

- **Set a webhook via `POST` JSON:**
  ```bash
  curl -X POST http://127.0.0.1:8080/checker.php \
    -H "Content-Type: application/json" \
    -d '{"action":"webhook_set","token":"123456789:ABC...","url":"https://example.com/hook","drop_pending_updates":true}'
  ```

<div>&nbsp;</div>

<!-- Reference -->
## :page_facing_up: CLI Options & API Reference

<table>
  <thead>
    <tr>
      <th>Option / Field</th>
      <th>Default</th>
      <th>Description</th>
    </tr>
  </thead>
  <tbody>
    <tr><td><code>--input</code> / <code>-i</code></td><td><code>—</code></td><td>Path to token list file (<code>-</code> for stdin; PHP HTTP accepts <code>tokens</code> or uploaded <code>file</code>)</td></tr>
    <tr><td><code>--token</code> / <code>-t</code></td><td><code>—</code></td><td>Single Telegram bot token</td></tr>
    <tr><td><code>--output</code> / <code>-o</code></td><td><code>—</code></td><td>Output file path (<code>-</code> for stdout; CLI only)</td></tr>
    <tr><td><code>--mode</code></td><td><code>"tokens"</code></td><td>Report detail level: <code>tokens</code>, <code>getme</code>, <code>webhook</code>, or <code>full</code></td></tr>
    <tr><td><code>--format</code></td><td><code>"txt"</code></td><td>Output serialization format: <code>txt</code>, <code>json</code>, or <code>csv</code> (PHP HTTP defaults to <code>json</code>)</td></tr>
    <tr><td><code>--workers</code></td><td><code>10</code></td><td>Concurrent workers (<code>1</code>–<code>50</code>)</td></tr>
    <tr><td><code>--timeout</code></td><td><code>10</code></td><td>Per-request HTTP timeout in seconds</td></tr>
    <tr><td><code>--retries</code></td><td><code>2</code></td><td>Retry attempts on transient errors and Telegram <code>429</code> responses</td></tr>
    <tr><td><code>--proxy</code></td><td><code>—</code></td><td>Optional HTTP/HTTPS/SOCKS5 proxy URL (e.g. <code>http://127.0.0.1:10808</code>)</td></tr>
    <tr><td><code>--mask</code></td><td><code>false</code></td><td>Mask bot token secrets in terminal output and exported reports</td></tr>
    <tr><td><code>--no-format-check</code></td><td><code>false</code></td><td>Send malformed tokens to Telegram API instead of failing locally</td></tr>
  </tbody>
</table>

<div>&nbsp;</div>

<!-- Testing -->
## :white_check_mark: Running Tests

```bash
python3 -m unittest discover -s tests -v
php tests/test_php_checker.php
```

<div>&nbsp;</div>

<!-- License -->
## :warning: License

Distributed under the MIT License. See [LICENSE](LICENSE) for more information.

<!-- Contact -->
## :handshake: Contact

Sobhan Bagherian - `sobhanbagherian01@gmail.com`

Project Link: [https://github.com/SobhanBagherian/TokenChecker](https://github.com/SobhanBagherian/TokenChecker)

<!-- Acknowledgments -->
## :gem: Acknowledgements

**Libraries and APIs used in TokenChecker:**
- [Telegram Bot API](https://core.telegram.org/bots/api) - Official bot validation (`getMe`) and webhook management endpoints
- [Requests](https://requests.readthedocs.io/) - Python HTTP client with thread-local connection pooling and proxy support
- [PHP cURL (`curl_multi`)](https://www.php.net/manual/en/book.curl.php) - Native asynchronous multi-handle HTTP client for PHP 8
