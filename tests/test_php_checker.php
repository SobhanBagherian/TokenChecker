<?php
/**
 * Functional and security tests for PHP/checker.php.
 */

declare(strict_types=1);

define('TOKENCHECKER_LIBRARY_ONLY', true);
require_once __DIR__ . '/../PHP/checker.php';

function assertTrue(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

function assertSameValue(mixed $expected, mixed $actual, string $message): void
{
    if ($expected !== $actual) {
        fwrite(STDERR, "FAIL: {$message} (expected " . var_export($expected, true) . ", got " . var_export($actual, true) . ")\n");
        exit(1);
    }
}

$validToken = '123456789:ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghi';
$badToken = 'not-a-valid-token';

// 1. Token format validation & masking
assertTrue(validateTokenFormat($validToken), 'Valid token format should pass');
assertTrue(!validateTokenFormat($badToken), 'Malformed token should fail');
$masked = maskToken($validToken);
assertTrue(str_starts_with($masked, '123456789:ABCD...'), 'Masked token preserves prefix');
assertTrue(str_ends_with($masked, 'fghi'), 'Masked token preserves suffix');
assertTrue(!str_contains($masked, 'EFGHIJKLMNOP'), 'Masked token hides middle');

// 2. Deduplication & comment skipping
$parsed = parseTokensFromText("  # comment\n\n  {$validToken}  \n{$validToken}\n{$badToken}\n");
assertSameValue(1, $parsed['duplicates'], 'Should count 1 duplicate');
assertSameValue([$validToken, $badToken], $parsed['tokens'], 'Should keep unique tokens in order');

// 2b. Raw text token extraction & command spec parsing
$extracted = extractTokensFromRawText("ENV BOT_TOKEN={$validToken} other={$validToken} invalid=123:abc");
assertSameValue(1, $extracted['duplicates'], 'Extractor counts duplicate tokens');
assertSameValue([$validToken], $extracted['tokens'], 'Extractor extracts unique valid-pattern tokens');

$parsedCmds = parseCommandSpecs("/Start=Begin\nhelp:Show help");
assertSameValue([
    ['command' => 'start', 'description' => 'Begin'],
    ['command' => 'help', 'description' => 'Show help'],
], $parsedCmds, 'Command specs parser normalizes command names and descriptions');

// 3. Output formatting (json, csv, txt)
$sampleResults = [
    [
        'token' => $validToken,
        'status' => 'valid',
        'bot_info' => [
            'id' => 123456789,
            'first_name' => 'TestBot',
            'username' => 'test_bot',
            'can_join_groups' => true,
            'can_read_all_group_messages' => false,
            'supports_inline_queries' => true,
            'can_connect_to_business' => false,
        ],
        'webhook_info' => [
            'url' => 'https://example.com/hook',
            'has_custom_certificate' => false,
            'pending_update_count' => 2,
            'ip_address' => '93.184.216.34',
        ],
        'error' => '',
    ],
    [
        'token' => $badToken,
        'status' => 'invalid_format',
        'bot_info' => [],
        'webhook_info' => [],
        'error' => 'Invalid Telegram bot token format',
    ],
];

$jsonOut = json_decode(formatResults($sampleResults, 'full', 'json', true, 1), true);
assertSameValue(1, $jsonOut['summary']['valid'], 'JSON summary valid count');
assertSameValue(1, $jsonOut['summary']['invalid'], 'JSON summary invalid count');
assertSameValue(1, $jsonOut['summary']['duplicates_skipped'], 'JSON summary duplicates count');
assertSameValue('@test_bot', $jsonOut['results'][0]['bot']['username'], 'JSON bot username');
assertSameValue('https://example.com/hook', $jsonOut['results'][0]['webhook']['url'], 'JSON webhook URL');
assertTrue(str_contains($jsonOut['results'][0]['token'], '...'), 'JSON token should be masked');

$csvOut = formatResults($sampleResults, 'getme', 'csv');
assertTrue(str_contains($csvOut, '@test_bot'), 'CSV contains username');

$txtOut = formatResults($sampleResults, 'full', 'txt');
assertTrue(str_contains($txtOut, 'Username : @test_bot'), 'TXT contains username');
assertTrue(str_contains($txtOut, 'URL : https://example.com/hook'), 'TXT contains webhook URL');

// 4. Local format-only batch check (no HTTP calls needed for invalid_format)
$client = new TelegramClient(2, null, 0, 'http://127.0.0.1:1');
$formatOnlyResults = checkTokensBatch([$badToken], $client, 2, true, false);
assertSameValue('invalid_format', $formatOnlyResults[0]['status'], 'Malformed token rejected before network');

// 5. HTTP security checks via PHP built-in server
$docRoot = realpath(__DIR__ . '/../PHP');
$port = random_int(28000, 38000);
$cmd = sprintf('php -S 127.0.0.1:%d -t %s >/dev/null 2>&1 & echo $!', $port, escapeshellarg((string) $docRoot));
$pid = (int) trim((string) shell_exec($cmd));
usleep(300000);

try {
    // 5a. GET without params returns API status
    $ctx = stream_context_create(['http' => ['ignore_errors' => true]]);
    $getBody = (string) file_get_contents("http://127.0.0.1:{$port}/checker.php", false, $ctx);
    $getJson = json_decode($getBody, true);
    assertSameValue('ready', $getJson['status'] ?? null, 'HTTP GET returns ready status');

    // 5b. Legacy GET ?type=checker&address=/etc/passwd MUST be rejected (405)
    $legacyBody = (string) file_get_contents("http://127.0.0.1:{$port}/checker.php?type=checker&address=/etc/passwd", false, $ctx);
    assertTrue(str_contains($http_response_header[0] ?? '', '405'), 'Legacy GET query execution rejected with 405');
    assertTrue(str_contains($legacyBody, 'disabled for security'), 'Legacy GET returns security error');

    // 5c. POST JSON with malformed token returns structured JSON without touching disk
    $postCtx = stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => "Content-Type: application/json\r\n",
            'content' => json_encode(['action' => 'check', 'tokens' => [$badToken, $badToken]]),
            'ignore_errors' => true,
        ],
    ]);
    $postBody = (string) file_get_contents("http://127.0.0.1:{$port}/checker.php", false, $postCtx);
    $postJson = json_decode($postBody, true);
    assertSameValue(1, $postJson['summary']['invalid'] ?? null, 'POST check handles invalid format');
    assertSameValue(1, $postJson['summary']['duplicates_skipped'] ?? null, 'POST check deduplicates');

    // 5d. POST JSON extract endpoint
    $extCtx = stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => "Content-Type: application/json\r\n",
            'content' => json_encode(['action' => 'extract', 'raw_text' => "token={$validToken} dup={$validToken}"]),
            'ignore_errors' => true,
        ],
    ]);
    $extJson = json_decode((string) file_get_contents("http://127.0.0.1:{$port}/checker.php", false, $extCtx), true);
    assertSameValue(1, $extJson['extracted_count'] ?? null, 'POST extract finds 1 unique token');
    assertSameValue(1, $extJson['duplicates_skipped'] ?? null, 'POST extract counts duplicate');

    // 5e. Web dashboard index.php renders cleanly
    $uiHtml = (string) file_get_contents("http://127.0.0.1:{$port}/index.php", false, $ctx);
    assertTrue(str_contains($uiHtml, 'TokenChecker Dashboard'), 'Web dashboard index.php loads');
} finally {
    if ($pid > 0) {
        exec("kill {$pid} 2>/dev/null");
    }
}

// 6. PHP CLI end-to-end check with malformed token + quiet JSON output
$cliCmd = sprintf(
    'php %s --action=check --token=%s --mode=getme --format=json --quiet',
    escapeshellarg(__DIR__ . '/../PHP/checker.php'),
    escapeshellarg($badToken)
);
$cliOut = (string) shell_exec($cliCmd);
$cliJson = json_decode($cliOut, true);
assertSameValue(1, $cliJson['summary']['invalid'] ?? null, 'PHP CLI reports invalid format token in JSON');

echo "All PHP tests passed.\n";
