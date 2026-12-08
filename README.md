<div align="center">

  <a href="#-quick-overview"><img src="assets/banner.png" alt="TokenChecker Banner" width="100%"/></a>

  <br/>
  <br/>

  <p align="center">
    <a href="https://github.com/SobhanBagherian/TokenChecker"><img src="assets/badges/repo.png" height="20" alt="SobhanBagherian/TokenChecker"/></a>
    <a href="https://github.com/SobhanBagherian/TokenChecker/stargazers"><img src="https://badgen.net/github/stars/SobhanBagherian/TokenChecker?icon=github&color=00bcd4" height="20" alt="Stars"/></a>
    <a href="https://github.com/SobhanBagherian/TokenChecker/network/members"><img src="https://badgen.net/github/forks/SobhanBagherian/TokenChecker?icon=github&color=00bcd4" height="20" alt="Forks"/></a>
    <a href="https://github.com/SobhanBagherian/TokenChecker/releases/tag/v1.1.0"><img src="assets/badges/version.png" height="20" alt="Version v1.1.0"/></a>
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

A fast, concurrent, and security-hardened **Telegram Bot Token Checker, Inspector, Webhook & Commands Manager** available in **Python 3** and **PHP 8** — complete with an **interactive terminal menu**, a **zero-dependency PHP Web Dashboard**, and a **hardened HTTP JSON API**. Validate thousands of bot tokens concurrently, extract tokens from raw logs, inspect full bot profiles (`getMe`, webhook, commands, bio), send test messages, peek at updates, and export structured `TXT` / `JSON` / `CSV` reports.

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
      <td><strong>Interactive Console &amp; Web Dashboard</strong></td>
      <td>Stable</td>
      <td>High</td>
      <td>Launch Python or PHP CLI with no arguments for a guided menu, or open <code>PHP/index.php</code> in a browser for the dark-themed Web Dashboard.</td>
    </tr>
    <tr>
      <td><strong>Concurrent Token Checker</strong></td>
      <td>Stable</td>
      <td>High</td>
      <td>Thread-pooled <code>requests.Session</code> (Python) and <code>curl_multi</code> (PHP) with up to 50 workers and keep-alive reuse.</td>
    </tr>
    <tr>
      <td><strong>Deep Bot Inspector</strong></td>
      <td>Stable</td>
      <td>High</td>
      <td>Concurrently fetches <code>getMe</code>, <code>getWebhookInfo</code>, <code>getMyCommands</code>, <code>getMyName</code>, and <code>getMyDescription</code>.</td>
    </tr>
    <tr>
      <td><strong>Webhook &amp; Slash Commands Manager</strong></td>
      <td>Stable</td>
      <td>High</td>
      <td>Inspect, set, or delete webhooks (<code>secret_token</code>, <code>max_connections</code>, <code>drop_pending_updates</code>) and bot slash commands across one or many bots.</td>
    </tr>
    <tr>
      <td><strong>Token Extractor, Send &amp; Updates</strong></td>
      <td>Stable</td>
      <td>High</td>
      <td>Extract and deduplicate tokens from raw logs/configs (with optional live check), send test messages (<code>sendMessage</code>), and peek at <code>getUpdates</code>.</td>
    </tr>
    <tr>
      <td><strong>Rate-Limit, Proxy &amp; Env Defaults</strong></td>
      <td>Stable</td>
      <td>High</td>
      <td>Automatic retry with exponential backoff, Telegram <code>429 retry_after</code> handling, HTTP/HTTPS/SOCKS5 proxy, and <code>TOKENCHECKER_*</code> env config.</td>
    </tr>
  </tbody>
</table>

> [!NOTE]
> - **Zero-Friction Start**: Running `python3 Python/main.py` or `php PHP/checker.php` with no arguments opens a guided interactive menu automatically.
> - **Pre-Validation**: By default, tokens not matching `&lt;bot_id&gt;:&lt;secret&gt;` are flagged locally as `invalid_format` without wasting network requests. Pass `--no-format-check` to query the API anyway.
> - **Security Hardening**: In PHP HTTP mode, legacy `GET ?address=...&output=...` parameters are disabled (`405`) to prevent arbitrary file read/write and token leakage into server logs.

<div>&nbsp;</div>

<!-- About the Project -->
## :star2: About the Project
**TokenChecker** (`v1.1.0`) is built for Telegram bot developers, security auditors, and infrastructure maintainers who manage fleets of bots or audit credentials. Both Python and PHP share identical validation rules, single-pass `getMe` caching, output schemas, interactive menus, and proxy/retry resilience — plus a built-in Web Dashboard (`PHP/index.php`) for browser-based workflows.

<!-- Features -->
### 🎯 Features

- **Interactive Terminal Wizard** - Run without arguments (or pass `menu` / `--action=menu`) for a step-by-step console covering inspection, batch checks, webhooks, commands, test messages, updates, extraction, and proxy setup.
- **Zero-Dependency Web Dashboard** - Run `php -S 127.0.0.1:8080 -t PHP` and open `http://127.0.0.1:8080/` for a dark-cyan browser UI with live table filtering and one-click `JSON` / `CSV` / `TXT` downloads.
- **High-Throughput Concurrency** - Parallel execution via Python `ThreadPoolExecutor` + thread-local `requests.Session` pooling and PHP `curl_multi_init` (`1`–`50` workers).
- **Zero Duplicate `getMe` Calls** - Caches the `getMe` response obtained during token validation so `getme` and `full` reports never hit Telegram twice for the same bot.
- **Deep Bot Inspector (`inspect`)** - Pulls `getMe`, `getWebhookInfo`, `getMyCommands`, `getMyName`, and `getMyDescription` in one command.
- **Commands, Messaging & Updates** - Manage bot slash commands (`commands info|set|delete`), send test messages (`send`), and peek at pending updates (`updates`).
- **Log Token Extractor (`extract`)** - Scans unstructured text, logs, or `.env` dumps for bot tokens, deduplicates them, and optionally validates them right away (`--check`).
- **Secret Masking (`--mask`) & Env Config** - Redact secrets in outputs and configure defaults once via `TOKENCHECKER_PROXY`, `TOKENCHECKER_WORKERS`, and `TOKENCHECKER_TIMEOUT`.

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

### Interactive Mode & Web Dashboard

- **Launch Python Interactive Console:**
  ```bash
  python3 Python/main.py
  ```

- **Launch PHP Interactive Console:**
  ```bash
  php PHP/checker.php
  ```

- **Launch PHP Web Dashboard (browser UI + JSON API):**
  ```bash
  php -S 127.0.0.1:8080 -t PHP
  # Open http://127.0.0.1:8080/ in your browser
  ```

---

### Python CLI (`Python/main.py`)

- **Check a token list and export full bot + webhook details:**
  ```bash
  python3 Python/main.py check -i tokens.txt --mode full --format json -o report.json --workers 20 --mask
  ```

- **Deep-inspect a single bot (profile, webhook, commands, name, description):**
  ```bash
  python3 Python/main.py inspect -t "123456789:ABC..."
  ```

- **Extract tokens from a messy log file and validate them immediately:**
  ```bash
  python3 Python/main.py extract -i app.log --check --mode full --format csv -o found_bots.csv
  ```

- **Manage webhooks and slash commands:**
  ```bash
  python3 Python/main.py webhook set -t "123456789:ABC..." --url "https://example.com/hook" --secret-token "my-secret" --drop-pending
  python3 Python/main.py webhook delete -i valid.txt --drop-pending

  python3 Python/main.py commands set -t "123456789:ABC..." --cmd "start=Start the bot" --cmd "help=Show help"
  python3 Python/main.py commands info -t "123456789:ABC..."
  ```

- **Send a test message or peek at pending updates:**
  ```bash
  python3 Python/main.py send -t "123456789:ABC..." --chat-id 123456789 --text "Bot is online!"
  python3 Python/main.py updates -t "123456789:ABC..." --limit 10
  ```

---

### PHP CLI (`PHP/checker.php`)

```bash
php PHP/checker.php --action=check --input=tokens.txt --mode=full --format=json --output=report.json --workers=20
php PHP/checker.php --action=inspect --token="123456789:ABC..."
php PHP/checker.php --action=extract --input=app.log --check --format=json
php PHP/checker.php --action=webhook-set --token="123456789:ABC..." --url="https://example.com/hook" --drop-pending
php PHP/checker.php --action=commands-set --token="123456789:ABC..." --commands="start=Start bot,help=Show help"
php PHP/checker.php --action=send-message --token="123456789:ABC..." --chat-id=123456789 --text="Hello!"
php PHP/checker.php --action=updates --token="123456789:ABC..." --limit=10
```

---

### PHP Hardened HTTP JSON API (`PHP/checker.php`)

- **Check tokens or inspect a bot via `POST` JSON:**
  ```bash
  curl -X POST http://127.0.0.1:8080/checker.php \
    -H "Content-Type: application/json" \
    -d '{"action":"check","mode":"full","format":"json","tokens":["123456789:ABC..."],"mask":true}'

  curl -X POST http://127.0.0.1:8080/checker.php \
    -H "Content-Type: application/json" \
    -d '{"action":"inspect","token":"123456789:ABC..."}'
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

<div>&nbsp;</div>

<!-- Reference -->
## :page_facing_up: CLI Options & Environment Variables

<table>
  <thead>
    <tr>
      <th>Option / Variable</th>
      <th>Default</th>
      <th>Description</th>
    </tr>
  </thead>
  <tbody>
    <tr><td><code>--input</code> / <code>-i</code></td><td><code>—</code></td><td>Path to token/raw file (<code>-</code> for stdin; PHP HTTP accepts <code>tokens</code>, <code>raw_text</code>, or uploaded <code>file</code>)</td></tr>
    <tr><td><code>--token</code> / <code>-t</code></td><td><code>—</code></td><td>Single Telegram bot token</td></tr>
    <tr><td><code>--output</code> / <code>-o</code></td><td><code>—</code></td><td>Output file path (<code>-</code> for stdout; CLI only)</td></tr>
    <tr><td><code>--mode</code></td><td><code>"tokens"</code></td><td>Report detail level: <code>tokens</code>, <code>getme</code>, <code>webhook</code>, or <code>full</code></td></tr>
    <tr><td><code>--format</code></td><td><code>"txt"</code></td><td>Output serialization format: <code>txt</code>, <code>json</code>, or <code>csv</code> (PHP HTTP defaults to <code>json</code>)</td></tr>
    <tr><td><code>--workers</code> / <code>TOKENCHECKER_WORKERS</code></td><td><code>10</code></td><td>Concurrent workers (<code>1</code>–<code>50</code>)</td></tr>
    <tr><td><code>--timeout</code> / <code>TOKENCHECKER_TIMEOUT</code></td><td><code>10</code></td><td>Per-request HTTP timeout in seconds</td></tr>
    <tr><td><code>--retries</code></td><td><code>2</code></td><td>Retry attempts on transient errors and Telegram <code>429</code> responses</td></tr>
    <tr><td><code>--proxy</code> / <code>TOKENCHECKER_PROXY</code></td><td><code>—</code></td><td>Optional HTTP/HTTPS/SOCKS5 proxy URL (e.g. <code>http://127.0.0.1:10808</code>)</td></tr>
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
- [Telegram Bot API](https://core.telegram.org/bots/api) - Official bot validation, inspection, webhook, commands, messaging, and update endpoints
- [Requests](https://requests.readthedocs.io/) - Python HTTP client with thread-local connection pooling and proxy support
- [PHP cURL (`curl_multi`)](https://www.php.net/manual/en/book.curl.php) - Native asynchronous multi-handle HTTP client for PHP 8
