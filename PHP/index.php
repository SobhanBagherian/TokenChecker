<?php
/**
 * TokenChecker Web Dashboard - Lightweight Browser UI backed by checker.php.
 *
 * @author  Sobhan Bagherian
 * @license MIT
 */

declare(strict_types=1);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8"/>
  <meta name="viewport" content="width=device-width, initial-scale=1"/>
  <meta name="color-scheme" content="dark"/>
  <title>TokenChecker Dashboard</title>
  <style>
    :root {
      color-scheme: dark;
      --bg: #07111a;
      --surface: #0b1b29;
      --surface-alt: #0f2436;
      --border: rgba(0, 188, 212, 0.25);
      --border-strong: rgba(77, 208, 225, 0.55);
      --cyan: #00bcd4;
      --cyan-light: #4dd0e1;
      --text: #e6f4f7;
      --muted: #8fb4c2;
      --green: #22c55e;
      --red: #ef4444;
      --amber: #f59e0b;
      --radius: 12px;
      --font-sans: system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif;
      --font-mono: ui-monospace, 'Cascadia Code', 'Fira Code', monospace;
    }

    * { box-sizing: border-box; }

    body {
      margin: 0;
      font-family: var(--font-sans);
      background: radial-gradient(circle at top right, #0e2436 0%, var(--bg) 55%);
      color: var(--text);
      min-height: 100vh;
      line-height: 1.5;
    }

    .container {
      max-width: 1120px;
      margin: 0 auto;
      padding: 24px 16px 48px;
    }

    header {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      justify-content: space-between;
      gap: 16px;
      padding: 18px 22px;
      background: var(--surface);
      border: 1px solid var(--border);
      border-radius: var(--radius);
      margin-bottom: 20px;
    }

    .brand h1 {
      margin: 0;
      font-size: 1.5rem;
      letter-spacing: 1px;
    }

    .brand h1 span { color: var(--cyan-light); }

    .brand p {
      margin: 4px 0 0;
      color: var(--muted);
      font-size: 0.9rem;
    }

    .global-settings {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      gap: 12px;
    }

    label {
      display: block;
      font-size: 0.82rem;
      color: var(--muted);
      margin-bottom: 4px;
    }

    input, select, textarea {
      width: 100%;
      background: var(--bg);
      color: var(--text);
      border: 1px solid var(--border);
      border-radius: 8px;
      padding: 9px 11px;
      font-family: inherit;
      font-size: 0.92rem;
    }

    textarea, .mono {
      font-family: var(--font-mono);
      font-size: 0.86rem;
    }

    input:focus, select:focus, textarea:focus {
      outline: 2px solid var(--cyan);
      outline-offset: 1px;
      border-color: var(--cyan);
    }

    .tabs {
      display: flex;
      flex-wrap: wrap;
      gap: 8px;
      margin-bottom: 18px;
    }

    .tab-btn {
      background: var(--surface);
      color: var(--muted);
      border: 1px solid var(--border);
      border-radius: 9px;
      padding: 10px 16px;
      font-size: 0.9rem;
      font-weight: 600;
      cursor: pointer;
      transition: border-color 0.15s, color 0.15s, background 0.15s;
    }

    .tab-btn[aria-selected="true"] {
      background: var(--surface-alt);
      color: var(--cyan-light);
      border-color: var(--border-strong);
    }

    .panel {
      display: none;
      background: var(--surface);
      border: 1px solid var(--border);
      border-radius: var(--radius);
      padding: 20px;
    }

    .panel.active { display: block; }

    .grid-2 {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
      gap: 14px;
      margin-bottom: 14px;
    }

    .grid-4 {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
      gap: 12px;
      margin-bottom: 14px;
    }

    .actions {
      display: flex;
      flex-wrap: wrap;
      gap: 10px;
      align-items: center;
      margin-top: 14px;
    }

    button.primary {
      background: linear-gradient(90deg, #0097a7, var(--cyan));
      color: #031319;
      border: none;
      border-radius: 8px;
      padding: 10px 18px;
      font-weight: 700;
      font-size: 0.92rem;
      cursor: pointer;
    }

    button.secondary {
      background: var(--surface-alt);
      color: var(--cyan-light);
      border: 1px solid var(--border-strong);
      border-radius: 8px;
      padding: 9px 14px;
      font-weight: 600;
      font-size: 0.88rem;
      cursor: pointer;
    }

    button:disabled {
      opacity: 0.55;
      cursor: not-allowed;
    }

    .checkbox-row {
      display: inline-flex;
      align-items: center;
      gap: 8px;
      color: var(--text);
      font-size: 0.9rem;
      cursor: pointer;
      user-select: none;
    }

    .checkbox-row input {
      width: auto;
      accent-color: var(--cyan);
    }

    .stats {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(130px, 1fr));
      gap: 10px;
      margin: 18px 0 14px;
    }

    .stat-card {
      background: var(--bg);
      border: 1px solid var(--border);
      border-radius: 10px;
      padding: 12px 14px;
    }

    .stat-card .k { font-size: 0.78rem; color: var(--muted); }
    .stat-card .v { font-size: 1.35rem; font-weight: 700; margin-top: 2px; }

    .badge {
      display: inline-block;
      padding: 2px 8px;
      border-radius: 999px;
      font-size: 0.76rem;
      font-weight: 700;
      text-transform: uppercase;
    }

    .badge.valid { background: rgba(34, 197, 94, 0.16); color: var(--green); }
    .badge.invalid, .badge.invalid_format { background: rgba(239, 68, 68, 0.16); color: var(--red); }
    .badge.error { background: rgba(245, 158, 11, 0.16); color: var(--amber); }

    .table-wrap {
      overflow-x: auto;
      border: 1px solid var(--border);
      border-radius: 10px;
      margin-top: 12px;
    }

    table {
      width: 100%;
      border-collapse: collapse;
      font-size: 0.88rem;
    }

    th, td {
      padding: 10px 12px;
      text-align: left;
      border-bottom: 1px solid rgba(255, 255, 255, 0.06);
      vertical-align: top;
    }

    th {
      background: var(--surface-alt);
      color: var(--cyan-light);
      font-weight: 600;
    }

    pre.output-box {
      background: var(--bg);
      border: 1px solid var(--border);
      border-radius: 10px;
      padding: 14px;
      overflow-x: auto;
      font-family: var(--font-mono);
      font-size: 0.84rem;
      margin-top: 14px;
      white-space: pre-wrap;
      word-break: break-word;
    }

    .status-line {
      margin-top: 12px;
      font-size: 0.88rem;
      color: var(--cyan-light);
      min-height: 1.3em;
    }

    .hidden { display: none !important; }
  </style>
</head>
<body>
  <div class="container">
    <header>
      <div class="brand">
        <h1>TOKEN<span>CHECKER</span></h1>
        <p>Concurrent Telegram Bot Token Validator, Inspector &amp; Webhook Console</p>
      </div>
      <div class="global-settings">
        <div style="width: 230px;">
          <label for="global-proxy">Proxy (optional)</label>
          <input id="global-proxy" type="text" placeholder="http://127.0.0.1:10808"/>
        </div>
        <div style="width: 95px;">
          <label for="global-workers">Workers</label>
          <input id="global-workers" type="number" min="1" max="50" value="10"/>
        </div>
        <label class="checkbox-row" style="margin-top: 18px;">
          <input id="global-mask" type="checkbox"/>
          Mask secrets
        </label>
      </div>
    </header>

    <nav class="tabs" role="tablist" aria-label="TokenChecker Tools">
      <button class="tab-btn" role="tab" aria-selected="true" data-tab="batch">Batch Checker</button>
      <button class="tab-btn" role="tab" aria-selected="false" data-tab="inspect">Bot Inspector</button>
      <button class="tab-btn" role="tab" aria-selected="false" data-tab="webhook">Webhook &amp; Commands</button>
      <button class="tab-btn" role="tab" aria-selected="false" data-tab="messaging">Send &amp; Updates</button>
      <button class="tab-btn" role="tab" aria-selected="false" data-tab="extract">Token Extractor</button>
    </nav>

    <!-- Tab 1: Batch Checker -->
    <section id="tab-batch" class="panel active" role="tabpanel">
      <div class="grid-2">
        <div>
          <label for="batch-tokens">Bot Tokens (one per line, # comments allowed)</label>
          <textarea id="batch-tokens" rows="7" placeholder="123456789:AAH...&#10;987654321:BBG..."></textarea>
        </div>
        <div>
          <label for="batch-file">Or Upload Token List (.txt)</label>
          <input id="batch-file" type="file" accept=".txt,.list,.csv,.log"/>
          <div class="grid-2" style="margin-top: 12px;">
            <div>
              <label for="batch-mode">Inspection Mode</label>
              <select id="batch-mode">
                <option value="tokens">tokens (Valid list only)</option>
                <option value="getme">getme (Bot profile)</option>
                <option value="webhook">webhook (Webhook info)</option>
                <option value="full" selected>full (Bot + Webhook)</option>
              </select>
            </div>
            <div>
              <label for="batch-filter">Filter Table</label>
              <input id="batch-filter" type="search" placeholder="Search token, @username, URL..."/>
            </div>
          </div>
          <div class="actions">
            <button id="btn-run-batch" class="primary" type="button">Check Tokens</button>
            <button id="btn-dl-json" class="secondary hidden" type="button">Download JSON</button>
            <button id="btn-dl-csv" class="secondary hidden" type="button">Download CSV</button>
            <button id="btn-dl-txt" class="secondary hidden" type="button">Download TXT</button>
            <button id="btn-copy-valid" class="secondary hidden" type="button">Copy Valid Tokens</button>
          </div>
        </div>
      </div>

      <div id="batch-status" class="status-line" aria-live="polite"></div>

      <div id="batch-stats" class="stats hidden">
        <div class="stat-card"><div class="k">Total</div><div id="st-total" class="v">0</div></div>
        <div class="stat-card"><div class="k">Valid</div><div id="st-valid" class="v" style="color: var(--green);">0</div></div>
        <div class="stat-card"><div class="k">Invalid</div><div id="st-invalid" class="v" style="color: var(--red);">0</div></div>
        <div class="stat-card"><div class="k">Errors</div><div id="st-errors" class="v" style="color: var(--amber);">0</div></div>
        <div class="stat-card"><div class="k">Duplicates Skipped</div><div id="st-dups" class="v">0</div></div>
      </div>

      <div id="batch-table-wrap" class="table-wrap hidden">
        <table>
          <thead>
            <tr>
              <th>Status</th>
              <th>Token</th>
              <th>Bot</th>
              <th>Webhook</th>
              <th>Notes</th>
            </tr>
          </thead>
          <tbody id="batch-tbody"></tbody>
        </table>
      </div>
    </section>

    <!-- Tab 2: Bot Inspector -->
    <section id="tab-inspect" class="panel" role="tabpanel">
      <div class="grid-2">
        <div>
          <label for="inspect-token">Bot Token</label>
          <input id="inspect-token" class="mono" type="password" autocomplete="off" placeholder="123456789:AAH..."/>
        </div>
        <div class="actions" style="margin-top: 22px;">
          <button id="btn-toggle-inspect-vis" class="secondary" type="button">Show / Hide</button>
          <button id="btn-run-inspect" class="primary" type="button">Inspect Full Profile</button>
        </div>
      </div>
      <div id="inspect-status" class="status-line" aria-live="polite"></div>
      <pre id="inspect-out" class="output-box hidden"></pre>
    </section>

    <!-- Tab 3: Webhook & Commands -->
    <section id="tab-webhook" class="panel" role="tabpanel">
      <div class="grid-2">
        <div>
          <h3 style="margin-top: 0;">Webhook Manager</h3>
          <label for="wh-token">Bot Token(s) — one per line</label>
          <textarea id="wh-token" rows="3" placeholder="123456789:AAH..."></textarea>
          <div class="grid-2" style="margin-top: 10px;">
            <div>
              <label for="wh-url">HTTPS Webhook URL (for Set)</label>
              <input id="wh-url" type="url" placeholder="https://example.com/webhook"/>
            </div>
            <div>
              <label for="wh-secret">Secret Token (optional)</label>
              <input id="wh-secret" type="text" placeholder="my-secret-header-token"/>
            </div>
          </div>
          <label class="checkbox-row" style="margin-top: 8px;">
            <input id="wh-drop" type="checkbox"/>
            Drop pending updates
          </label>
          <div class="actions">
            <button id="btn-wh-info" class="secondary" type="button">Get Info</button>
            <button id="btn-wh-set" class="primary" type="button">Set Webhook</button>
            <button id="btn-wh-del" class="secondary" type="button">Delete Webhook</button>
          </div>
        </div>

        <div>
          <h3 style="margin-top: 0;">Bot Slash Commands</h3>
          <label for="cmd-token">Bot Token(s) — one per line</label>
          <textarea id="cmd-token" rows="3" placeholder="123456789:AAH..."></textarea>
          <label for="cmd-specs" style="margin-top: 10px;">Commands (one per line: command=description)</label>
          <textarea id="cmd-specs" rows="3" placeholder="start=Start the bot&#10;help=Show available commands"></textarea>
          <div class="actions">
            <button id="btn-cmd-info" class="secondary" type="button">Get Commands</button>
            <button id="btn-cmd-set" class="primary" type="button">Set Commands</button>
            <button id="btn-cmd-del" class="secondary" type="button">Delete Commands</button>
          </div>
        </div>
      </div>
      <div id="wh-status" class="status-line" aria-live="polite"></div>
      <pre id="wh-out" class="output-box hidden"></pre>
    </section>

    <!-- Tab 4: Send & Updates -->
    <section id="tab-messaging" class="panel" role="tabpanel">
      <div class="grid-2">
        <div>
          <h3 style="margin-top: 0;">Send Test Message</h3>
          <label for="msg-token">Bot Token</label>
          <input id="msg-token" class="mono" type="password" autocomplete="off" placeholder="123456789:AAH..."/>
          <div class="grid-2" style="margin-top: 10px;">
            <div>
              <label for="msg-chat">Target Chat ID / @username</label>
              <input id="msg-chat" type="text" placeholder="123456789 or @channel"/>
            </div>
            <div>
              <label for="msg-parse">Parse Mode</label>
              <select id="msg-parse">
                <option value="">Plain Text</option>
                <option value="HTML">HTML</option>
                <option value="MarkdownV2">MarkdownV2</option>
              </select>
            </div>
          </div>
          <label for="msg-text" style="margin-top: 10px;">Message Text</label>
          <textarea id="msg-text" rows="3">Hello from TokenChecker!</textarea>
          <div class="actions">
            <button id="btn-send-msg" class="primary" type="button">Send Message</button>
          </div>
        </div>

        <div>
          <h3 style="margin-top: 0;">Peek Pending Updates</h3>
          <label for="upd-token">Bot Token</label>
          <input id="upd-token" class="mono" type="password" autocomplete="off" placeholder="123456789:AAH..."/>
          <label for="upd-limit" style="margin-top: 10px;">Max Updates (1–100)</label>
          <input id="upd-limit" type="number" min="1" max="100" value="10"/>
          <div class="actions">
            <button id="btn-get-upd" class="primary" type="button">Fetch getUpdates</button>
          </div>
        </div>
      </div>
      <div id="msg-status" class="status-line" aria-live="polite"></div>
      <pre id="msg-out" class="output-box hidden"></pre>
    </section>

    <!-- Tab 5: Token Extractor -->
    <section id="tab-extract" class="panel" role="tabpanel">
      <label for="ext-raw">Paste raw text, logs, or config dumps</label>
      <textarea id="ext-raw" rows="7" placeholder="Paste any log or config text containing Telegram bot tokens..."></textarea>
      <div class="actions">
        <button id="btn-extract-only" class="primary" type="button">Extract Tokens</button>
        <button id="btn-extract-to-batch" class="secondary hidden" type="button">Send to Batch Checker</button>
      </div>
      <div id="ext-status" class="status-line" aria-live="polite"></div>
      <pre id="ext-out" class="output-box hidden"></pre>
    </section>
  </div>

  <script>
    (() => {
      const $ = (id) => document.getElementById(id);
      let lastBatchData = null;
      let lastExtractedTokens = [];

      // Tab switching
      const tabButtons = document.querySelectorAll('.tab-btn');
      tabButtons.forEach((btn) => {
        btn.addEventListener('click', () => {
          const target = btn.dataset.tab;
          tabButtons.forEach((b) => b.setAttribute('aria-selected', String(b === btn)));
          document.querySelectorAll('.panel').forEach((p) => {
            p.classList.toggle('active', p.id === `tab-${target}`);
          });
        });
      });

      function globalOpts() {
        return {
          proxy: $('global-proxy').value.trim(),
          workers: Number($('global-workers').value) || 10,
          mask: $('global-mask').checked,
        };
      }

      async function postJson(payload) {
        const res = await fetch('checker.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ ...globalOpts(), ...payload }),
        });
        const data = await res.json();
        if (!res.ok) {
          throw new Error(data.error || `HTTP ${res.status}`);
        }
        return data;
      }

      async function downloadBatch(format) {
        const form = new FormData();
        const file = $('batch-file').files[0];
        if (file) {
          form.append('file', file);
        } else {
          form.append('tokens', $('batch-tokens').value);
        }
        const opts = globalOpts();
        form.append('action', 'check');
        form.append('mode', $('batch-mode').value);
        form.append('format', format);
        form.append('download', 'true');
        form.append('workers', String(opts.workers));
        if (opts.proxy) form.append('proxy', opts.proxy);
        if (opts.mask) form.append('mask', 'true');

        const res = await fetch('checker.php', { method: 'POST', body: form });
        const blob = await res.blob();
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = `tokenchecker_report.${format}`;
        document.body.appendChild(a);
        a.click();
        a.remove();
        URL.revokeObjectURL(url);
      }

      function renderBatchTable() {
        if (!lastBatchData) return;
        const filter = $('batch-filter').value.trim().toLowerCase();
        const tbody = $('batch-tbody');
        tbody.textContent = '';

        for (const row of lastBatchData.results || []) {
          const botStr = row.bot ? `${row.bot.first_name || ''} ${row.bot.username || ''}`.trim() : '';
          const whStr = row.webhook ? (row.webhook.error || `${row.webhook.url || ''} (pending: ${row.webhook.pending_update_count ?? 0})`) : '';
          const haystack = `${row.status} ${row.token} ${botStr} ${whStr} ${row.error || ''}`.toLowerCase();
          if (filter && !haystack.includes(filter)) continue;

          const tr = document.createElement('tr');

          const tdStatus = document.createElement('td');
          const badge = document.createElement('span');
          badge.className = `badge ${row.status}`;
          badge.textContent = row.status;
          tdStatus.appendChild(badge);

          const tdTok = document.createElement('td');
          tdTok.className = 'mono';
          tdTok.textContent = row.token;

          const tdBot = document.createElement('td');
          tdBot.textContent = botStr || '—';

          const tdWh = document.createElement('td');
          tdWh.textContent = whStr || '—';

          const tdNotes = document.createElement('td');
          tdNotes.textContent = row.error || (row.bot ? `ID: ${row.bot.id}` : '—');

          tr.append(tdStatus, tdTok, tdBot, tdWh, tdNotes);
          tbody.appendChild(tr);
        }
      }

      $('batch-filter').addEventListener('input', renderBatchTable);
      $('btn-dl-json').addEventListener('click', () => downloadBatch('json'));
      $('btn-dl-csv').addEventListener('click', () => downloadBatch('csv'));
      $('btn-dl-txt').addEventListener('click', () => downloadBatch('txt'));

      $('btn-copy-valid').addEventListener('click', async () => {
        if (!lastBatchData) return;
        const validTokens = (lastBatchData.results || [])
          .filter((r) => r.status === 'valid')
          .map((r) => r.token)
          .join('\n');
        await navigator.clipboard.writeText(validTokens);
        $('batch-status').textContent = 'Copied valid tokens to clipboard.';
      });

      $('btn-run-batch').addEventListener('click', async () => {
        const status = $('batch-status');
        status.textContent = 'Checking tokens...';
        try {
          const file = $('batch-file').files[0];
          let data;
          if (file) {
            const form = new FormData();
            const opts = globalOpts();
            form.append('action', 'check');
            form.append('mode', $('batch-mode').value);
            form.append('format', 'json');
            form.append('workers', String(opts.workers));
            if (opts.proxy) form.append('proxy', opts.proxy);
            if (opts.mask) form.append('mask', 'true');
            form.append('file', file);
            const res = await fetch('checker.php', { method: 'POST', body: form });
            data = await res.json();
            if (!res.ok) throw new Error(data.error || `HTTP ${res.status}`);
          } else {
            data = await postJson({
              action: 'check',
              mode: $('batch-mode').value,
              format: 'json',
              tokens: $('batch-tokens').value,
            });
          }

          lastBatchData = data;
          const s = data.summary || {};
          $('st-total').textContent = s.total ?? 0;
          $('st-valid').textContent = s.valid ?? 0;
          $('st-invalid').textContent = s.invalid ?? 0;
          $('st-errors').textContent = s.errors ?? 0;
          $('st-dups').textContent = s.duplicates_skipped ?? 0;

          $('batch-stats').classList.remove('hidden');
          $('batch-table-wrap').classList.remove('hidden');
          ['btn-dl-json', 'btn-dl-csv', 'btn-dl-txt', 'btn-copy-valid'].forEach((id) => $(id).classList.remove('hidden'));
          renderBatchTable();
          status.textContent = `Completed check for ${s.total ?? 0} unique token(s).`;
        } catch (err) {
          status.textContent = `Error: ${err.message}`;
        }
      });

      // Inspector
      $('btn-toggle-inspect-vis').addEventListener('click', () => {
        const el = $('inspect-token');
        el.type = el.type === 'password' ? 'text' : 'password';
      });

      $('btn-run-inspect').addEventListener('click', async () => {
        const status = $('inspect-status');
        const out = $('inspect-out');
        status.textContent = 'Fetching full bot profile...';
        try {
          const data = await postJson({ action: 'inspect', token: $('inspect-token').value });
          out.textContent = JSON.stringify(data.results?.[0] || data, null, 2);
          out.classList.remove('hidden');
          status.textContent = 'Inspection complete.';
        } catch (err) {
          status.textContent = `Error: ${err.message}`;
        }
      });

      // Webhook & Commands
      async function runWhOrCmd(payload, label) {
        const status = $('wh-status');
        const out = $('wh-out');
        status.textContent = `${label}...`;
        try {
          const data = await postJson(payload);
          out.textContent = JSON.stringify(data, null, 2);
          out.classList.remove('hidden');
          status.textContent = `${label} completed.`;
        } catch (err) {
          status.textContent = `Error: ${err.message}`;
        }
      }

      $('btn-wh-info').addEventListener('click', () => runWhOrCmd({
        action: 'webhook_info',
        tokens: $('wh-token').value,
      }, 'Fetching webhook info'));

      $('btn-wh-set').addEventListener('click', () => runWhOrCmd({
        action: 'webhook_set',
        tokens: $('wh-token').value,
        url: $('wh-url').value,
        secret_token: $('wh-secret').value,
        drop_pending_updates: $('wh-drop').checked,
      }, 'Setting webhook'));

      $('btn-wh-del').addEventListener('click', () => runWhOrCmd({
        action: 'webhook_delete',
        tokens: $('wh-token').value,
        drop_pending_updates: $('wh-drop').checked,
      }, 'Deleting webhook'));

      $('btn-cmd-info').addEventListener('click', () => runWhOrCmd({
        action: 'commands_info',
        tokens: $('cmd-token').value,
      }, 'Fetching bot commands'));

      $('btn-cmd-set').addEventListener('click', () => runWhOrCmd({
        action: 'commands_set',
        tokens: $('cmd-token').value,
        commands: $('cmd-specs').value,
      }, 'Updating bot commands'));

      $('btn-cmd-del').addEventListener('click', () => runWhOrCmd({
        action: 'commands_delete',
        tokens: $('cmd-token').value,
      }, 'Deleting bot commands'));

      // Send & Updates
      $('btn-send-msg').addEventListener('click', async () => {
        const status = $('msg-status');
        const out = $('msg-out');
        status.textContent = 'Sending message...';
        try {
          const data = await postJson({
            action: 'send_message',
            token: $('msg-token').value,
            chat_id: $('msg-chat').value,
            text: $('msg-text').value,
            parse_mode: $('msg-parse').value,
          });
          out.textContent = JSON.stringify(data, null, 2);
          out.classList.remove('hidden');
          status.textContent = 'Message sent.';
        } catch (err) {
          status.textContent = `Error: ${err.message}`;
        }
      });

      $('btn-get-upd').addEventListener('click', async () => {
        const status = $('msg-status');
        const out = $('msg-out');
        status.textContent = 'Fetching updates...';
        try {
          const data = await postJson({
            action: 'updates',
            token: $('upd-token').value,
            limit: Number($('upd-limit').value) || 10,
          });
          out.textContent = JSON.stringify(data, null, 2);
          out.classList.remove('hidden');
          status.textContent = 'Updates fetched.';
        } catch (err) {
          status.textContent = `Error: ${err.message}`;
        }
      });

      // Extractor
      $('btn-extract-only').addEventListener('click', async () => {
        const status = $('ext-status');
        const out = $('ext-out');
        status.textContent = 'Extracting tokens...';
        try {
          const data = await postJson({ action: 'extract', raw_text: $('ext-raw').value });
          lastExtractedTokens = data.tokens || [];
          out.textContent = lastExtractedTokens.join('\n') || 'No tokens found.';
          out.classList.remove('hidden');
          $('btn-extract-to-batch').classList.toggle('hidden', lastExtractedTokens.length === 0);
          status.textContent = `Extracted ${data.extracted_count} unique token(s) (${data.duplicates_skipped} duplicates skipped).`;
        } catch (err) {
          status.textContent = `Error: ${err.message}`;
        }
      });

      $('btn-extract-to-batch').addEventListener('click', () => {
        $('batch-tokens').value = lastExtractedTokens.join('\n');
        document.querySelector('[data-tab="batch"]').click();
      });
    })();
  </script>
</body>
</html>
