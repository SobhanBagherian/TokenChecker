<?php
/**
 * TokenChecker - High-speed Telegram Bot Token Checker & Webhook Manager (PHP CLI & Hardened HTTP API).
 *
 * @author  Sobhan Bagherian
 * @license MIT
 */

declare(strict_types=1);

const TOKENCHECKER_VERSION = '1.0.0';
const TELEGRAM_API_BASE = 'https://api.telegram.org';
const TOKEN_REGEX = '/^\d{6,15}:[A-Za-z0-9_-]{25,64}$/';
const DEFAULT_WORKERS = 10;
const MAX_WORKERS = 50;
const DEFAULT_TIMEOUT = 10;
const DEFAULT_RETRIES = 2;
const MAX_RETRY_AFTER = 15;

/**
 * Mask a Telegram bot token secret while preserving bot ID and last 4 characters.
 */
function maskToken(string $token): string
{
    if (!str_contains($token, ':')) {
        $len = strlen($token);
        if ($len <= 8) {
            return str_repeat('*', $len);
        }
        return substr($token, 0, 4) . '...' . substr($token, -4);
    }

    [$botId, $secret] = explode(':', $token, 2);
    $secretLen = strlen($secret);
    if ($secretLen <= 8) {
        return $botId . ':' . str_repeat('*', $secretLen);
    }

    return $botId . ':' . substr($secret, 0, 4) . '...' . substr($secret, -4);
}

/**
 * Validate Telegram bot token format (<digits>:<secret>).
 */
function validateTokenFormat(string $token): bool
{
    return preg_match(TOKEN_REGEX, $token) === 1;
}

/**
 * Parse, clean, and deduplicate tokens from raw text while preserving order.
 *
 * @return array{tokens: list<string>, duplicates: int}
 */
function parseTokensFromText(string $content): array
{
    $lines = preg_split('/\R/', $content) ?: [];
    $seen = [];
    $unique = [];
    $duplicates = 0;

    foreach ($lines as $rawLine) {
        $token = trim($rawLine);
        if ($token === '' || str_starts_with($token, '#')) {
            continue;
        }
        if (isset($seen[$token])) {
            $duplicates++;
            continue;
        }
        $seen[$token] = true;
        $unique[] = $token;
    }

    return [
        'tokens' => $unique,
        'duplicates' => $duplicates,
    ];
}

/**
 * Lightweight concurrent Telegram Bot API client powered by curl_multi.
 */
final class TelegramClient
{
    private string $apiBase;
    private int $timeout;
    private int $maxRetries;
    private ?string $proxy;

    public function __construct(
        int $timeout = DEFAULT_TIMEOUT,
        ?string $proxy = null,
        int $maxRetries = DEFAULT_RETRIES,
        string $apiBase = TELEGRAM_API_BASE
    ) {
        $this->timeout = max(1, $timeout);
        $this->proxy = ($proxy !== null && trim($proxy) !== '') ? trim($proxy) : null;
        $this->maxRetries = max(0, $maxRetries);
        $this->apiBase = rtrim($apiBase, '/');
    }

    /**
     * Execute a single Telegram Bot API request with retry and 429 handling.
     *
     * @param array<string, mixed>|null $payload
     * @return array<string, mixed>
     */
    public function call(string $token, string $method, ?array $payload = null): array
    {
        $batch = $this->callBatch(
            [['key' => 0, 'token' => $token, 'method' => $method, 'payload' => $payload]],
            1
        );
        return $batch[0] ?? [
            'ok' => false,
            'status_code' => 0,
            'description' => 'Empty cURL response',
            'error_type' => 'network',
        ];
    }

    /**
     * Execute multiple Telegram Bot API requests concurrently using curl_multi.
     *
     * @param list<array{key: int|string, token: string, method: string, payload?: array<string, mixed>|null}> $requests
     * @return array<int|string, array<string, mixed>>
     */
    public function callBatch(array $requests, int $workers = DEFAULT_WORKERS): array
    {
        if ($requests === []) {
            return [];
        }

        $concurrency = max(1, min($workers, MAX_WORKERS, count($requests)));
        $results = [];
        $pending = [];

        foreach ($requests as $req) {
            $pending[] = [
                'key' => $req['key'],
                'token' => $req['token'],
                'method' => $req['method'],
                'payload' => $req['payload'] ?? null,
                'attempt' => 0,
            ];
        }

        while ($pending !== []) {
            $chunk = array_splice($pending, 0, $concurrency);
            $multi = curl_multi_init();
            $handles = [];

            foreach ($chunk as $idx => $item) {
                $ch = $this->createHandle($item['token'], $item['method'], $item['payload']);
                $handles[$idx] = ['handle' => $ch, 'item' => $item];
                curl_multi_add_handle($multi, $ch);
            }

            $active = null;
            do {
                $status = curl_multi_exec($multi, $active);
                if ($active && $status === CURLM_OK) {
                    curl_multi_select($multi, 0.2);
                }
            } while ($active && $status === CURLM_OK);

            $retryAfterDelay = 0;

            foreach ($handles as $entry) {
                $ch = $entry['handle'];
                $item = $entry['item'];
                $rawBody = curl_multi_getcontent($ch);
                $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
                $curlErrNo = curl_errno($ch);
                $curlErr = curl_error($ch);

                curl_multi_remove_handle($multi, $ch);
                curl_close($ch);

                $parsed = $this->parseResponse($rawBody, $httpCode, $curlErrNo, $curlErr);

                if (!$parsed['ok'] && $item['attempt'] < $this->maxRetries) {
                    $shouldRetry = false;
                    if ($parsed['error_type'] === 'rate_limit') {
                        $delay = (int) ($parsed['retry_after'] ?? 1);
                        if ($delay <= MAX_RETRY_AFTER) {
                            $shouldRetry = true;
                            $retryAfterDelay = max($retryAfterDelay, max(1, $delay));
                        }
                    } elseif ($parsed['error_type'] === 'network' || $httpCode >= 500) {
                        $shouldRetry = true;
                        $retryAfterDelay = max($retryAfterDelay, 1);
                    }

                    if ($shouldRetry) {
                        $item['attempt']++;
                        $pending[] = $item;
                        continue;
                    }
                }

                $results[$item['key']] = $parsed;
            }

            curl_multi_close($multi);

            if ($retryAfterDelay > 0 && $pending !== []) {
                sleep($retryAfterDelay);
            }
        }

        return $results;
    }

    /**
     * @param array<string, mixed>|null $payload
     */
    private function createHandle(string $token, string $method, ?array $payload): CurlHandle
    {
        $url = $this->apiBase . '/bot' . rawurlencode($token) . '/' . ltrim($method, '/');
        $ch = curl_init();

        $options = [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => min(5, $this->timeout),
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_USERAGENT => 'TokenChecker-PHP/' . TOKENCHECKER_VERSION,
        ];

        if ($this->proxy !== null) {
            $options[CURLOPT_PROXY] = $this->proxy;
        }

        if ($payload !== null) {
            $json = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            $options[CURLOPT_POST] = true;
            $options[CURLOPT_POSTFIELDS] = $json === false ? '{}' : $json;
            $options[CURLOPT_HTTPHEADER] = ['Content-Type: application/json'];
        }

        curl_setopt_array($ch, $options);
        return $ch;
    }

    /**
     * @param string|false $rawBody
     * @return array<string, mixed>
     */
    private function parseResponse($rawBody, int $httpCode, int $curlErrNo, string $curlErr): array
    {
        if ($curlErrNo !== 0 || $rawBody === false) {
            return [
                'ok' => false,
                'status_code' => 0,
                'description' => $curlErr !== '' ? $curlErr : 'Network error',
                'error_type' => 'network',
            ];
        }

        $data = json_decode($rawBody, true);
        if (!is_array($data)) {
            return [
                'ok' => false,
                'status_code' => $httpCode,
                'description' => "Invalid JSON response (HTTP {$httpCode})",
                'error_type' => 'http',
            ];
        }

        if ($httpCode === 429) {
            $retryAfter = (int) ($data['parameters']['retry_after'] ?? 1);
            return [
                'ok' => false,
                'status_code' => 429,
                'retry_after' => $retryAfter,
                'description' => (string) ($data['description'] ?? 'Too Many Requests'),
                'error_type' => 'rate_limit',
            ];
        }

        if (($data['ok'] ?? false) === true) {
            return [
                'ok' => true,
                'status_code' => $httpCode,
                'result' => is_array($data['result'] ?? null) ? $data['result'] : [],
                'description' => (string) ($data['description'] ?? ''),
            ];
        }

        $errorType = in_array($httpCode, [401, 404], true) ? 'auth' : 'api';
        return [
            'ok' => false,
            'status_code' => $httpCode,
            'description' => (string) ($data['description'] ?? "HTTP {$httpCode}"),
            'error_type' => $errorType,
        ];
    }
}

/**
 * Normalize Telegram getMe payload with safe defaults.
 *
 * @param array<string, mixed> $info
 * @return array<string, mixed>
 */
function serializeBotInfo(array $info): array
{
    $username = $info['username'] ?? '';
    return [
        'id' => $info['id'] ?? null,
        'first_name' => (string) ($info['first_name'] ?? ''),
        'username' => $username !== '' ? '@' . $username : '',
        'can_join_groups' => $info['can_join_groups'] ?? null,
        'can_read_all_group_messages' => $info['can_read_all_group_messages'] ?? null,
        'supports_inline_queries' => $info['supports_inline_queries'] ?? null,
        'can_connect_to_business' => $info['can_connect_to_business'] ?? null,
        'has_main_web_app' => $info['has_main_web_app'] ?? null,
    ];
}

/**
 * Normalize Telegram getWebhookInfo payload with safe defaults.
 *
 * @param array<string, mixed> $info
 * @return array<string, mixed>
 */
function serializeWebhookInfo(array $info): array
{
    if (isset($info['error']) && count($info) === 1) {
        return ['error' => $info['error']];
    }

    $url = (string) ($info['url'] ?? '');
    return [
        'url' => $url !== '' ? $url : 'Empty',
        'has_custom_certificate' => (bool) ($info['has_custom_certificate'] ?? false),
        'pending_update_count' => (int) ($info['pending_update_count'] ?? 0),
        'ip_address' => (string) ($info['ip_address'] ?? ''),
        'max_connections' => $info['max_connections'] ?? null,
        'last_error_date' => $info['last_error_date'] ?? null,
        'last_error_message' => (string) ($info['last_error_message'] ?? ''),
    ];
}

/**
 * Validate a batch of tokens concurrently using getMe and optional getWebhookInfo.
 *
 * @param list<string> $tokens
 * @return list<array<string, mixed>>
 */
function checkTokensBatch(
    array $tokens,
    TelegramClient $client,
    int $workers = DEFAULT_WORKERS,
    bool $checkFormat = true,
    bool $fetchWebhook = false
): array {
    $results = [];
    $meRequests = [];

    foreach ($tokens as $idx => $token) {
        if ($checkFormat && !validateTokenFormat($token)) {
            $results[$idx] = [
                'token' => $token,
                'status' => 'invalid_format',
                'bot_info' => [],
                'webhook_info' => [],
                'error' => 'Invalid Telegram bot token format',
            ];
        } else {
            $meRequests[] = [
                'key' => $idx,
                'token' => $token,
                'method' => 'getMe',
                'payload' => null,
            ];
        }
    }

    $meResponses = $client->callBatch($meRequests, $workers);
    $whRequests = [];

    foreach ($meRequests as $req) {
        $idx = $req['key'];
        $token = $req['token'];
        $resp = $meResponses[$idx] ?? ['ok' => false, 'error_type' => 'network', 'description' => 'No response'];

        if (($resp['ok'] ?? false) === true) {
            $results[$idx] = [
                'token' => $token,
                'status' => 'valid',
                'bot_info' => $resp['result'] ?? [],
                'webhook_info' => [],
                'error' => '',
            ];
            if ($fetchWebhook) {
                $whRequests[] = [
                    'key' => $idx,
                    'token' => $token,
                    'method' => 'getWebhookInfo',
                    'payload' => null,
                ];
            }
        } else {
            $errType = $resp['error_type'] ?? 'api';
            $status = in_array($errType, ['network', 'rate_limit', 'http'], true) ? 'error' : 'invalid';
            $results[$idx] = [
                'token' => $token,
                'status' => $status,
                'bot_info' => [],
                'webhook_info' => [],
                'error' => (string) ($resp['description'] ?? 'Unauthorized'),
            ];
        }
    }

    if ($fetchWebhook && $whRequests !== []) {
        $whResponses = $client->callBatch($whRequests, $workers);
        foreach ($whRequests as $req) {
            $idx = $req['key'];
            $whResp = $whResponses[$idx] ?? ['ok' => false, 'description' => 'No response'];
            if (($whResp['ok'] ?? false) === true) {
                $results[$idx]['webhook_info'] = $whResp['result'] ?? [];
            } else {
                $results[$idx]['webhook_info'] = [
                    'error' => (string) ($whResp['description'] ?? 'Failed to fetch webhook info'),
                ];
            }
        }
    }

    ksort($results);
    return array_values($results);
}

/**
 * Build structured JSON array for check results.
 *
 * @param list<array<string, mixed>> $results
 * @return array<string, mixed>
 */
function buildCheckReportPayload(
    array $results,
    string $mode = 'tokens',
    bool $mask = false,
    int $duplicatesRemoved = 0
): array {
    $valid = 0;
    $invalid = 0;
    $errors = 0;
    $items = [];

    foreach ($results as $res) {
        $status = $res['status'];
        if ($status === 'valid') {
            $valid++;
        } elseif ($status === 'error') {
            $errors++;
        } else {
            $invalid++;
        }

        $entry = [
            'token' => $mask ? maskToken($res['token']) : $res['token'],
            'status' => $status,
        ];
        if ($res['error'] !== '') {
            $entry['error'] = $res['error'];
        }
        if ($status === 'valid') {
            if (in_array($mode, ['getme', 'full'], true)) {
                $entry['bot'] = serializeBotInfo($res['bot_info']);
            }
            if (in_array($mode, ['webhook', 'full'], true)) {
                $entry['webhook'] = serializeWebhookInfo($res['webhook_info']);
            }
        }
        $items[] = $entry;
    }

    return [
        'summary' => [
            'total' => count($results),
            'valid' => $valid,
            'invalid' => $invalid,
            'errors' => $errors,
            'duplicates_skipped' => $duplicatesRemoved,
        ],
        'results' => $items,
    ];
}

/**
 * Format check results into txt, json, or csv.
 *
 * @param list<array<string, mixed>> $results
 */
function formatResults(
    array $results,
    string $mode = 'tokens',
    string $format = 'txt',
    bool $mask = false,
    int $duplicatesRemoved = 0
): string {
    if ($format === 'json') {
        $payload = buildCheckReportPayload($results, $mode, $mask, $duplicatesRemoved);
        $encoded = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        return ($encoded === false ? '{}' : $encoded) . "\n";
    }

    $validResults = array_values(array_filter($results, static fn(array $r): bool => $r['status'] === 'valid'));
    $displayTok = static fn(string $t): string => $mask ? maskToken($t) : $t;
    $boolStr = static fn($v): string => $v === null ? 'N/A' : ($v ? 'true' : 'false');

    if ($format === 'csv') {
        $stream = fopen('php://temp', 'r+');
        if ($stream === false) {
            return '';
        }

        if ($mode === 'tokens') {
            fputcsv($stream, ['token', 'status']);
            foreach ($validResults as $res) {
                fputcsv($stream, [$displayTok($res['token']), $res['status']]);
            }
        } elseif ($mode === 'getme') {
            fputcsv($stream, [
                'token', 'id', 'first_name', 'username',
                'can_join_groups', 'can_read_all_group_messages',
                'supports_inline_queries', 'can_connect_to_business',
            ]);
            foreach ($validResults as $res) {
                $bot = serializeBotInfo($res['bot_info']);
                fputcsv($stream, [
                    $displayTok($res['token']),
                    $bot['id'],
                    $bot['first_name'],
                    $bot['username'],
                    $boolStr($bot['can_join_groups']),
                    $boolStr($bot['can_read_all_group_messages']),
                    $boolStr($bot['supports_inline_queries']),
                    $boolStr($bot['can_connect_to_business']),
                ]);
            }
        } elseif ($mode === 'webhook') {
            fputcsv($stream, [
                'token', 'url', 'has_custom_certificate',
                'pending_update_count', 'ip_address', 'last_error_message',
            ]);
            foreach ($validResults as $res) {
                $wh = serializeWebhookInfo($res['webhook_info']);
                fputcsv($stream, [
                    $displayTok($res['token']),
                    $wh['url'] ?? '',
                    $boolStr($wh['has_custom_certificate'] ?? null),
                    $wh['pending_update_count'] ?? '',
                    $wh['ip_address'] ?? '',
                    $wh['last_error_message'] ?? '',
                ]);
            }
        } else {
            fputcsv($stream, [
                'token', 'id', 'first_name', 'username',
                'can_join_groups', 'can_read_all_group_messages',
                'supports_inline_queries', 'can_connect_to_business',
                'webhook_url', 'has_custom_certificate',
                'pending_update_count', 'ip_address', 'last_error_message',
            ]);
            foreach ($validResults as $res) {
                $bot = serializeBotInfo($res['bot_info']);
                $wh = serializeWebhookInfo($res['webhook_info']);
                fputcsv($stream, [
                    $displayTok($res['token']),
                    $bot['id'],
                    $bot['first_name'],
                    $bot['username'],
                    $boolStr($bot['can_join_groups']),
                    $boolStr($bot['can_read_all_group_messages']),
                    $boolStr($bot['supports_inline_queries']),
                    $boolStr($bot['can_connect_to_business']),
                    $wh['url'] ?? '',
                    $boolStr($wh['has_custom_certificate'] ?? null),
                    $wh['pending_update_count'] ?? '',
                    $wh['ip_address'] ?? '',
                    $wh['last_error_message'] ?? '',
                ]);
            }
        }

        rewind($stream);
        $csv = stream_get_contents($stream);
        fclose($stream);
        return $csv === false ? '' : $csv;
    }

    // Plain text format
    if ($mode === 'tokens') {
        $out = '';
        foreach ($validResults as $res) {
            $out .= $displayTok($res['token']) . "\n";
        }
        return $out;
    }

    $blocks = [];
    foreach ($validResults as $res) {
        $lines = ['# ------------------------------ #', $displayTok($res['token'])];
        if (in_array($mode, ['getme', 'full'], true)) {
            $bot = serializeBotInfo($res['bot_info']);
            $lines[] = 'ID Bot : ' . ($bot['id'] ?? 'N/A');
            $lines[] = 'First name : ' . $bot['first_name'];
            $lines[] = 'Username : ' . ($bot['username'] !== '' ? $bot['username'] : 'N/A');
            $lines[] = 'Can join groups : ' . $boolStr($bot['can_join_groups']);
            $lines[] = 'Can read all group messages : ' . $boolStr($bot['can_read_all_group_messages']);
            $lines[] = 'Supports inline queries : ' . $boolStr($bot['supports_inline_queries']);
            $lines[] = 'Can connect to business : ' . $boolStr($bot['can_connect_to_business']);
        }
        if (in_array($mode, ['webhook', 'full'], true)) {
            $wh = serializeWebhookInfo($res['webhook_info']);
            if (isset($wh['error'])) {
                $lines[] = 'Webhook Error : ' . $wh['error'];
            } else {
                $lines[] = 'URL : ' . $wh['url'];
                $lines[] = 'Has custom certificate : ' . $boolStr($wh['has_custom_certificate']);
                $lines[] = 'Pending update count : ' . $wh['pending_update_count'];
                if ($wh['ip_address'] !== '') {
                    $lines[] = 'IP address : ' . $wh['ip_address'];
                }
                if ($wh['last_error_message'] !== '') {
                    $lines[] = 'Last error : ' . $wh['last_error_message'];
                }
            }
        }
        $lines[] = '# ------------------------------ #';
        $blocks[] = implode("\n", $lines);
    }

    return $blocks === [] ? '' : implode("\n\n", $blocks) . "\n";
}

/**
 * Execute webhook info/set/delete across one or more tokens concurrently.
 *
 * @param list<string> $tokens
 * @param array<string, mixed> $params
 * @return list<array<string, mixed>>
 */
function runWebhookBatch(
    array $tokens,
    string $action,
    TelegramClient $client,
    array $params = [],
    int $workers = DEFAULT_WORKERS,
    bool $mask = false
): array {
    $method = match ($action) {
        'info' => 'getWebhookInfo',
        'set' => 'setWebhook',
        'delete' => 'deleteWebhook',
        default => throw new InvalidArgumentException("Unsupported webhook action: {$action}"),
    };

    $payload = null;
    if ($action === 'set') {
        $payload = ['url' => (string) ($params['url'] ?? '')];
        if (!empty($params['secret_token'])) {
            $payload['secret_token'] = (string) $params['secret_token'];
        }
        if (isset($params['max_connections']) && $params['max_connections'] !== null) {
            $payload['max_connections'] = (int) $params['max_connections'];
        }
        if (!empty($params['ip_address'])) {
            $payload['ip_address'] = (string) $params['ip_address'];
        }
        if (!empty($params['drop_pending_updates'])) {
            $payload['drop_pending_updates'] = true;
        }
    } elseif ($action === 'delete') {
        $payload = !empty($params['drop_pending_updates']) ? ['drop_pending_updates' => true] : [];
    }

    $requests = [];
    foreach ($tokens as $idx => $token) {
        $requests[] = [
            'key' => $idx,
            'token' => $token,
            'method' => $method,
            'payload' => $payload,
        ];
    }

    $responses = $client->callBatch($requests, $workers);
    $output = [];

    foreach ($tokens as $idx => $token) {
        $resp = $responses[$idx] ?? ['ok' => false, 'description' => 'No response'];
        $entry = [
            'token' => $mask ? maskToken($token) : $token,
            'ok' => (bool) ($resp['ok'] ?? false),
            'description' => (string) ($resp['description'] ?? ''),
        ];
        if ($action === 'info' && $entry['ok']) {
            $entry['webhook'] = serializeWebhookInfo($resp['result'] ?? []);
        } elseif ($action === 'set' && $entry['ok']) {
            $entry['url'] = (string) ($params['url'] ?? '');
        }
        $output[] = $entry;
    }

    return $output;
}

/**
 * Send JSON HTTP response and exit.
 *
 * @param array<string, mixed>|list<mixed> $data
 */
function sendJsonResponse(array $data, int $statusCode = 200): never
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
    exit;
}

/**
 * Handle hardened HTTP API requests (no arbitrary filesystem reads or writes).
 */
function handleHttpRequest(): never
{
    $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

    if ($method === 'GET') {
        if (isset($_GET['type']) || isset($_GET['address']) || isset($_GET['output']) || isset($_GET['token'])) {
            sendJsonResponse([
                'error' => 'Query-string execution is disabled for security. Send a POST JSON or multipart/form-data request instead.',
            ], 405);
        }

        sendJsonResponse([
            'service' => 'TokenChecker PHP API',
            'version' => TOKENCHECKER_VERSION,
            'status' => 'ready',
            'endpoints' => [
                'POST /checker.php' => [
                    'actions' => ['check', 'webhook_info', 'webhook_set', 'webhook_delete'],
                    'content_types' => ['application/json', 'multipart/form-data'],
                ],
            ],
        ], 200);
    }

    if ($method !== 'POST') {
        sendJsonResponse(['error' => 'Method not allowed. Use POST.'], 405);
    }

    $contentType = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? ''));
    $body = [];

    if (str_contains($contentType, 'application/json')) {
        $raw = file_get_contents('php://input');
        $decoded = json_decode($raw === false ? '' : $raw, true);
        if (!is_array($decoded)) {
            sendJsonResponse(['error' => 'Invalid JSON request body.'], 400);
        }
        $body = $decoded;
    } else {
        $body = $_POST;
    }

    $action = strtolower(trim((string) ($body['action'] ?? 'check')));
    $workers = max(1, min((int) ($body['workers'] ?? DEFAULT_WORKERS), MAX_WORKERS));
    $timeout = max(1, min((int) ($body['timeout'] ?? DEFAULT_TIMEOUT), 60));
    $retries = max(0, min((int) ($body['retries'] ?? DEFAULT_RETRIES), 5));
    $proxy = isset($body['proxy']) ? trim((string) $body['proxy']) : null;
    $mask = filter_var($body['mask'] ?? false, FILTER_VALIDATE_BOOLEAN);
    $checkFormat = !filter_var($body['no_format_check'] ?? false, FILTER_VALIDATE_BOOLEAN);

    // Collect tokens safely from JSON array, string, or uploaded file (never local filesystem paths)
    $rawText = '';
    if (isset($_FILES['file']) && is_array($_FILES['file'])) {
        $uploadErr = (int) ($_FILES['file']['error'] ?? UPLOAD_ERR_NO_FILE);
        $tmpName = (string) ($_FILES['file']['tmp_name'] ?? '');
        if ($uploadErr === UPLOAD_ERR_OK && $tmpName !== '' && is_uploaded_file($tmpName)) {
            $rawText = (string) file_get_contents($tmpName);
        } elseif ($uploadErr !== UPLOAD_ERR_NO_FILE) {
            sendJsonResponse(['error' => 'File upload failed.'], 400);
        }
    } elseif (isset($body['tokens'])) {
        $rawText = is_array($body['tokens'])
            ? implode("\n", array_map('strval', $body['tokens']))
            : (string) $body['tokens'];
    } elseif (isset($body['token'])) {
        $rawText = (string) $body['token'];
    }

    $parsed = parseTokensFromText($rawText);
    $tokens = $parsed['tokens'];
    $duplicates = $parsed['duplicates'];

    if ($tokens === []) {
        sendJsonResponse(['error' => 'No tokens provided. Pass "token", "tokens", or upload "file".'], 400);
    }

    $client = new TelegramClient($timeout, $proxy, $retries);

    if ($action === 'check') {
        $mode = strtolower(trim((string) ($body['mode'] ?? 'tokens')));
        if (!in_array($mode, ['tokens', 'getme', 'webhook', 'full'], true)) {
            sendJsonResponse(['error' => 'Invalid mode. Use tokens, getme, webhook, or full.'], 400);
        }

        $format = strtolower(trim((string) ($body['format'] ?? 'json')));
        if (!in_array($format, ['json', 'txt', 'csv'], true)) {
            sendJsonResponse(['error' => 'Invalid format. Use json, txt, or csv.'], 400);
        }

        $fetchWebhook = in_array($mode, ['webhook', 'full'], true);
        $results = checkTokensBatch($tokens, $client, $workers, $checkFormat, $fetchWebhook);

        $download = filter_var($body['download'] ?? false, FILTER_VALIDATE_BOOLEAN);
        if ($download || $format !== 'json') {
            $rendered = formatResults($results, $mode, $format, $mask, $duplicates);
            $mime = match ($format) {
                'json' => 'application/json; charset=utf-8',
                'csv' => 'text/csv; charset=utf-8',
                default => 'text/plain; charset=utf-8',
            };
            http_response_code(200);
            header('Content-Type: ' . $mime);
            header('X-Content-Type-Options: nosniff');
            if ($download) {
                header('Content-Disposition: attachment; filename="tokenchecker_report.' . $format . '"');
            }
            echo $rendered;
            exit;
        }

        sendJsonResponse(buildCheckReportPayload($results, $mode, $mask, $duplicates), 200);
    }

    if (in_array($action, ['webhook_info', 'webhook_set', 'webhook_delete'], true)) {
        $whAction = substr($action, strlen('webhook_'));
        $params = [];

        if ($whAction === 'set') {
            $url = trim((string) ($body['url'] ?? ''));
            if ($url === '' || filter_var($url, FILTER_VALIDATE_URL) === false || !str_starts_with(strtolower($url), 'https://')) {
                sendJsonResponse(['error' => 'A valid https:// webhook URL is required.'], 400);
            }
            $params['url'] = $url;
            if (!empty($body['secret_token'])) {
                $params['secret_token'] = (string) $body['secret_token'];
            }
            if (isset($body['max_connections'])) {
                $params['max_connections'] = (int) $body['max_connections'];
            }
            if (!empty($body['ip_address'])) {
                $params['ip_address'] = (string) $body['ip_address'];
            }
            $params['drop_pending_updates'] = filter_var($body['drop_pending_updates'] ?? false, FILTER_VALIDATE_BOOLEAN);
        } elseif ($whAction === 'delete') {
            $params['drop_pending_updates'] = filter_var($body['drop_pending_updates'] ?? false, FILTER_VALIDATE_BOOLEAN);
        }

        $responses = runWebhookBatch($tokens, $whAction, $client, $params, $workers, $mask);
        sendJsonResponse(['results' => $responses], 200);
    }

    sendJsonResponse(['error' => "Unknown action: {$action}"], 400);
}

/**
 * Print PHP CLI help text.
 */
function printCliHelp(): void
{
    $help = <<<TXT
TokenChecker PHP CLI v%s

Usage:
  php checker.php --action=check (--input=<file|-> | --token=<token>) [options]
  php checker.php --action=webhook-info (--input=<file|-> | --token=<token>) [options]
  php checker.php --action=webhook-set (--input=<file|-> | --token=<token>) --url=<https://...> [options]
  php checker.php --action=webhook-delete (--input=<file|-> | --token=<token>) [options]

Options:
  --action=<name>          check | webhook-info | webhook-set | webhook-delete (default: check)
  --input=<path|->         Path to token file (or '-' for stdin)
  --token=<token>          Single Telegram bot token
  --output=<path|->        Output file path (or '-' for stdout)
  --mode=<mode>            tokens | getme | webhook | full (default: tokens)
  --format=<fmt>           txt | json | csv (default: txt)
  --url=<url>              Webhook HTTPS URL (required for webhook-set)
  --secret-token=<secret>  Optional webhook secret token header
  --max-connections=<n>    Max simultaneous webhook connections (1-100)
  --ip-address=<ip>        Fixed webhook IP address
  --drop-pending           Drop pending updates on webhook-set / webhook-delete
  --workers=<n>            Concurrent cURL workers (1-50, default: 10)
  --timeout=<sec>          Request timeout in seconds (default: 10)
  --retries=<n>            Retry attempts on transient/429 errors (default: 2)
  --proxy=<url>            Optional HTTP/HTTPS/SOCKS5 proxy URL
  --mask                   Mask bot token secrets in terminal and output reports
  --no-format-check        Send malformed tokens to Telegram API anyway
  --quiet                  Suppress progress output
  --version                Print version and exit
  --help                   Show this help message

TXT;
    echo sprintf($help, TOKENCHECKER_VERSION);
}

/**
 * Run PHP CLI entrypoint.
 */
function runCli(): int
{
    $opts = getopt('', [
        'action:',
        'input:',
        'token:',
        'output:',
        'mode:',
        'format:',
        'url:',
        'secret-token:',
        'max-connections:',
        'ip-address:',
        'drop-pending',
        'workers:',
        'timeout:',
        'retries:',
        'proxy:',
        'mask',
        'no-format-check',
        'quiet',
        'version',
        'help',
    ]);

    if ($opts === false || isset($opts['help'])) {
        printCliHelp();
        return 0;
    }

    if (isset($opts['version'])) {
        echo 'tokenchecker-php ' . TOKENCHECKER_VERSION . "\n";
        return 0;
    }

    $action = strtolower((string) ($opts['action'] ?? 'check'));
    $workers = max(1, min((int) ($opts['workers'] ?? DEFAULT_WORKERS), MAX_WORKERS));
    $timeout = max(1, (int) ($opts['timeout'] ?? DEFAULT_TIMEOUT));
    $retries = max(0, (int) ($opts['retries'] ?? DEFAULT_RETRIES));
    $proxy = isset($opts['proxy']) ? (string) $opts['proxy'] : null;
    $mask = isset($opts['mask']);
    $quiet = isset($opts['quiet']);
    $checkFormat = !isset($opts['no-format-check']);

    $rawText = '';
    if (isset($opts['token'])) {
        $rawText = (string) $opts['token'];
    } elseif (isset($opts['input'])) {
        $inputPath = (string) $opts['input'];
        if ($inputPath === '-') {
            $rawText = (string) stream_get_contents(STDIN);
        } else {
            if (!is_file($inputPath) || !is_readable($inputPath)) {
                fwrite(STDERR, "Error: Input file not readable: {$inputPath}\n");
                return 1;
            }
            $rawText = (string) file_get_contents($inputPath);
        }
    } else {
        fwrite(STDERR, "Error: Either --input or --token is required.\n");
        return 2;
    }

    $parsed = parseTokensFromText($rawText);
    $tokens = $parsed['tokens'];
    $duplicates = $parsed['duplicates'];

    if ($tokens === []) {
        fwrite(STDERR, "Error: No tokens found to process.\n");
        return 1;
    }

    $client = new TelegramClient($timeout, $proxy, $retries);

    if ($action === 'check') {
        $mode = strtolower((string) ($opts['mode'] ?? 'tokens'));
        $format = strtolower((string) ($opts['format'] ?? 'txt'));
        if (!in_array($mode, ['tokens', 'getme', 'webhook', 'full'], true)) {
            fwrite(STDERR, "Error: Invalid --mode '{$mode}'.\n");
            return 2;
        }
        if (!in_array($format, ['txt', 'json', 'csv'], true)) {
            fwrite(STDERR, "Error: Invalid --format '{$format}'.\n");
            return 2;
        }

        $fetchWebhook = in_array($mode, ['webhook', 'full'], true);
        $results = checkTokensBatch($tokens, $client, $workers, $checkFormat, $fetchWebhook);

        $outputPath = isset($opts['output']) ? (string) $opts['output'] : null;
        $progressToStderr = ($outputPath === '-') || ($outputPath === null && $format === 'json');
        $logStream = $progressToStderr ? STDERR : STDOUT;

        $validCount = 0;
        $invalidCount = 0;
        $errorCount = 0;

        foreach ($results as $res) {
            $label = $mask ? maskToken($res['token']) : $res['token'];
            if ($res['status'] === 'valid') {
                $validCount++;
                if (!$quiet) {
                    $username = $res['bot_info']['username'] ?? '';
                    $tag = $username !== '' ? " (@{$username})" : '';
                    fwrite($logStream, "[+] {$label}{$tag}\n");
                }
            } elseif ($res['status'] === 'error') {
                $errorCount++;
                if (!$quiet) {
                    fwrite($logStream, "[?] {$label} ({$res['error']})\n");
                }
            } else {
                $invalidCount++;
                if (!$quiet) {
                    $reason = $res['status'] === 'invalid_format' ? ' (invalid format)' : '';
                    fwrite($logStream, "[-] {$label}{$reason}\n");
                }
            }
        }

        if (!$quiet) {
            $dupNote = $duplicates > 0 ? " | Duplicates skipped: {$duplicates}" : '';
            fwrite($logStream, "\nValid: {$validCount} | Invalid: {$invalidCount} | Errors: {$errorCount}{$dupNote}\n");
        }

        if ($outputPath !== null || $format === 'json') {
            $rendered = formatResults($results, $mode, $format, $mask, $duplicates);
            if ($outputPath !== null && $outputPath !== '-') {
                if (file_put_contents($outputPath, $rendered) === false) {
                    fwrite(STDERR, "Error: Failed to write output file: {$outputPath}\n");
                    return 1;
                }
                if (!$quiet) {
                    fwrite($logStream, "Saved output to {$outputPath}\n");
                }
            } else {
                echo $rendered;
            }
        }

        return ($validCount > 0 || $errorCount === 0) ? 0 : 1;
    }

    if (in_array($action, ['webhook-info', 'webhook-set', 'webhook-delete'], true)) {
        $whAction = substr($action, strlen('webhook-'));
        $params = [];
        if ($whAction === 'set') {
            $url = trim((string) ($opts['url'] ?? ''));
            if ($url === '') {
                fwrite(STDERR, "Error: --url is required for webhook-set.\n");
                return 2;
            }
            $params['url'] = $url;
            if (isset($opts['secret-token'])) {
                $params['secret_token'] = (string) $opts['secret-token'];
            }
            if (isset($opts['max-connections'])) {
                $params['max_connections'] = (int) $opts['max-connections'];
            }
            if (isset($opts['ip-address'])) {
                $params['ip_address'] = (string) $opts['ip-address'];
            }
            $params['drop_pending_updates'] = isset($opts['drop-pending']);
        } elseif ($whAction === 'delete') {
            $params['drop_pending_updates'] = isset($opts['drop-pending']);
        }

        $responses = runWebhookBatch($tokens, $whAction, $client, $params, $workers, $mask);
        $format = strtolower((string) ($opts['format'] ?? 'txt'));

        if ($format === 'json') {
            echo json_encode($responses, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
        } elseif (!$quiet) {
            foreach ($responses as $item) {
                if ($item['ok']) {
                    if ($whAction === 'info') {
                        $wh = $item['webhook'];
                        echo "[+] {$item['token']} -> URL: {$wh['url']} | Pending: {$wh['pending_update_count']}\n";
                    } else {
                        $desc = $item['description'] !== '' ? $item['description'] : 'Success';
                        echo "[+] {$item['token']} -> {$desc}\n";
                    }
                } else {
                    echo "[-] {$item['token']} -> {$item['description']}\n";
                }
            }
        }

        foreach ($responses as $item) {
            if (!$item['ok']) {
                return 1;
            }
        }
        return 0;
    }

    fwrite(STDERR, "Error: Unknown --action '{$action}'.\n");
    return 2;
}

if (!defined('TOKENCHECKER_LIBRARY_ONLY')) {
    if (PHP_SAPI === 'cli') {
        exit(runCli());
    }
    handleHttpRequest();
}
