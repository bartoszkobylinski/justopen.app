<?php

/**
 * Minimal test suite for justopen.app URL generation.
 * Run: php tests.php
 */

require_once __DIR__ . '/engine.php';

$passed = 0;
$failed = 0;

function assert_eq($actual, $expected, string $label): void
{
    global $passed, $failed;
    if ($actual === $expected) {
        $passed++;
        echo "  ✓ {$label}\n";
    } else {
        $failed++;
        echo "  ✗ {$label}\n";
        echo "    expected: " . var_export($expected, true) . "\n";
        echo "    actual:   " . var_export($actual, true) . "\n";
    }
}

function assert_contains(string $haystack, string $needle, string $label): void
{
    global $passed, $failed;
    if (strpos($haystack, $needle) !== false) {
        $passed++;
        echo "  ✓ {$label}\n";
    } else {
        $failed++;
        echo "  ✗ {$label}\n";
        echo "    '{$needle}' not found in:\n    {$haystack}\n";
    }
}

function assert_not_contains(string $haystack, string $needle, string $label): void
{
    global $passed, $failed;
    if (strpos($haystack, $needle) === false) {
        $passed++;
        echo "  ✓ {$label}\n";
    } else {
        $failed++;
        echo "  ✗ {$label}\n";
        echo "    '{$needle}' should NOT be in:\n    {$haystack}\n";
    }
}

function assert_true(bool $actual, string $label): void
{
    assert_eq($actual, true, $label);
}

function assert_false(bool $actual, string $label): void
{
    assert_eq($actual, false, $label);
}

// ─── YouTube video URL parsing ──────────────────────────────────────────────

echo "\n[YouTube video parsing]\n";

$result = jo_parse_input_url('https://www.youtube.com/watch?v=dQw4w9WgXcQ');
assert_eq($result['provider'], 'yt', 'provider is yt');
assert_eq($result['route'], 'video', 'route is video');
assert_eq($result['identifier'], 'dQw4w9WgXcQ', 'video id extracted');
assert_eq($result['short_path'], '/yt/dQw4w9WgXcQ', 'short_path correct');

$result2 = jo_parse_input_url('https://youtu.be/dQw4w9WgXcQ');
assert_eq($result2['identifier'], 'dQw4w9WgXcQ', 'youtu.be short URL parsed');

$result3 = jo_parse_input_url('https://www.youtube.com/shorts/dQw4w9WgXcQ');
assert_eq($result3['identifier'], 'dQw4w9WgXcQ', 'shorts URL parsed');

// ─── YouTube channel URL parsing ────────────────────────────────────────────

echo "\n[YouTube channel parsing]\n";

$result = jo_parse_input_url('https://www.youtube.com/@MrBeast');
assert_eq($result['provider'], 'yt', 'provider is yt');
assert_eq($result['route'], 'channel', 'route is channel');
assert_eq($result['identifier'], 'MrBeast', 'handle extracted');
assert_eq($result['short_path'], '/yt/@MrBeast', 'short_path correct');

// ─── Short path resolution: YouTube video ───────────────────────────────────

echo "\n[Short path resolution - YouTube video]\n";

$resolved = jo_resolve_short_path('/yt/dQw4w9WgXcQ');
assert_eq($resolved['provider'], 'yt', 'resolved provider is yt');
assert_eq($resolved['canonical_url'], 'https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'canonical URL');
assert_contains($resolved['ios_url'], 'youtube://', 'iOS uses youtube:// scheme');
assert_contains($resolved['android_url'], 'intent://', 'Android uses intent:// scheme');
assert_contains($resolved['android_url'], 'scheme=vnd.youtube', 'Android intent uses vnd.youtube scheme (ReVanced compatible)');
assert_contains($resolved['android_url'], 'S.browser_fallback_url=', 'Android has fallback URL');
assert_not_contains($resolved['android_url'], 'package=', 'Android intent has NO hardcoded package (ReVanced fix)');

// ─── Short path resolution: YouTube channel ─────────────────────────────────

echo "\n[Short path resolution - YouTube channel]\n";

$resolved = jo_resolve_short_path('/yt/@MrBeast');
assert_eq($resolved['canonical_url'], 'https://www.youtube.com/@MrBeast', 'canonical URL');
assert_not_contains($resolved['android_url'], 'package=', 'Channel android_url has NO hardcoded package');
assert_contains($resolved['android_url'], 'intent://www.youtube.com/@MrBeast', 'Channel intent URL correct');

// ─── X (Twitter) still has package= (unchanged) ────────────────────────────

echo "\n[X/Twitter - unchanged, still has package]\n";

$resolved = jo_resolve_short_path('/x/1234567890');
assert_contains($resolved['android_url'], 'package=com.twitter.android', 'X still uses package=');

// ─── Instagram - unchanged ──────────────────────────────────────────────────

echo "\n[Instagram - unchanged, uses HTTPS approach]\n";

$result = jo_parse_input_url('https://www.instagram.com/p/ABC123456xyz');
assert_eq($result['provider'], 'ig', 'provider is ig');

// ─── Invalid URL handling ───────────────────────────────────────────────────

echo "\n[Invalid URL handling]\n";

$threw = false;
try { jo_parse_input_url(''); } catch (InvalidArgumentException $e) { $threw = true; }
assert_eq($threw, true, 'empty URL throws');

$threw = false;
try { jo_parse_input_url('ftp://example.com'); } catch (InvalidArgumentException $e) { $threw = true; }
assert_eq($threw, true, 'ftp:// throws');

$threw = false;
try { jo_parse_input_url('https://evil.com/watch?v=abc'); } catch (InvalidArgumentException $e) { $threw = true; }
assert_eq($threw, true, 'unsupported host throws');

// ─── Analytics: bot filtering ───────────────────────────────────────────────

echo "\n[Analytics - bot filtering]\n";

assert_eq(jo_is_bot('Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 Mobile/15E148 Safari/604.1'), false, 'real iPhone browser is not a bot');
assert_eq(jo_is_bot('Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/120.0 Safari/537.36'), false, 'real desktop browser is not a bot');
assert_eq(jo_is_bot('Mozilla/5.0 (Linux; Android 14) AppleWebKit/537.36 Chrome/120.0 Mobile Safari/537.36'), false, 'real Android browser is not a bot');
assert_eq(jo_is_bot('facebookexternalhit/1.1'), true, 'Facebook link preview is a bot');
assert_eq(jo_is_bot('WhatsApp/2.23.20.79'), true, 'WhatsApp preview is a bot');
assert_eq(jo_is_bot('TelegramBot (like TwitterBot)'), true, 'Telegram preview is a bot');
assert_eq(jo_is_bot('Slackbot-LinkExpanding 1.0'), true, 'Slack preview is a bot');
assert_eq(jo_is_bot('Discordbot/2.0'), true, 'Discord preview is a bot');
assert_eq(jo_is_bot('LinkedInBot/1.0'), true, 'LinkedIn preview is a bot');
assert_eq(jo_is_bot('curl/8.4.0'), true, 'curl is a bot');
assert_eq(jo_is_bot(''), true, 'empty user agent is a bot');

// ─── Analytics: opt-in storage and stats page ───────────────────────────────

echo "\n[Analytics - opt-in storage]\n";

if (is_dir(JO_STATS_DIR)) {
    echo "  … skipped: data/ already exists, refusing to touch live analytics data\n";
} else {
    assert_eq(jo_stats_enabled(), false, 'analytics is off while data/ is absent');
    assert_false(jo_stats_key_valid('anything-at-all'), 'stats key is invalid while analytics is off');

    $summary = jo_stats_summary();
    assert_eq($summary['total'], 0, 'summary is empty while analytics is off');

    jo_track('/yt/dQw4w9WgXcQ', 'yt', 'desktop', 'Mozilla/5.0 Chrome/120.0');
    assert_eq(is_file(JO_STATS_DB), false, 'no database is created while analytics is off');

    file_put_contents(JO_STATS_DIR, "not-a-directory\n");
    clearstatcache();
    assert_eq(jo_stats_enabled(), false, 'analytics stays off when data path is a file');
    @unlink(JO_STATS_DIR);

    mkdir(JO_STATS_DIR, 0775);
    clearstatcache();
    assert_eq(jo_stats_enabled(), true, 'analytics is on once data/ exists');

    chmod(JO_STATS_DIR, 0555);
    clearstatcache();
    assert_false(jo_stats_enabled(), 'analytics turns off when data/ is read-only');
    jo_track('/yt/dQw4w9WgXcQ', 'yt', 'desktop', 'Mozilla/5.0 Chrome/120.0');
    assert_eq(is_file(JO_STATS_DB), false, 'read-only data/ does not create a database');
    chmod(JO_STATS_DIR, 0775);
    clearstatcache();
    assert_true(jo_stats_enabled(), 'analytics turns back on once data/ is writable again');

    $human   = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/120.0 Safari/537.36';
    $phone   = 'Mozilla/5.0 (Linux; Android 14) AppleWebKit/537.36 Chrome/120.0 Mobile Safari/537.36';
    jo_track('/yt/dQw4w9WgXcQ', 'yt', 'desktop', $human);
    jo_track('/yt/dQw4w9WgXcQ', 'yt', 'desktop', $human);
    jo_track('/yt/dQw4w9WgXcQ', 'yt', 'android', $phone);
    jo_track('/yt/dQw4w9WgXcQ', 'yt', 'desktop', 'facebookexternalhit/1.1');

    $db = jo_stats_db();
    if ($db instanceof PDO) {
        $statement = $db->prepare(
            'INSERT INTO clicks (day, short_path, provider, platform, hits)
             VALUES (:day, :path, :provider, :platform, :hits)'
        );
        $statement->execute([
            ':day' => gmdate('Y-m-d', time() - 2 * 86400),
            ':path' => '/yt/dQw4w9WgXcQ',
            ':provider' => 'yt',
            ':platform' => 'desktop',
            ':hits' => 4,
        ]);
        $statement->execute([
            ':day' => gmdate('Y-m-d', time() - 2 * 86400),
            ':path' => '/yt/dQw4w9WgXcQ',
            ':provider' => 'yt',
            ':platform' => 'android',
            ':hits' => 5,
        ]);
        $statement->execute([
            ':day' => gmdate('Y-m-d', time() - 8 * 86400),
            ':path' => '/ig/ABC123',
            ':provider' => 'ig',
            ':platform' => 'desktop',
            ':hits' => 7,
        ]);
    }

    $summary = jo_stats_summary();
    assert_eq($summary['total'], 19, 'summary total includes tracked and historical clicks');
    assert_eq($summary['today'], 3, 'today counts only current-day clicks');
    assert_eq($summary['last7'], 12, 'last7 excludes clicks older than seven days');
    assert_eq((string) $summary['links'][0]['short_path'], '/yt/dQw4w9WgXcQ', 'clicks grouped by short path');
    assert_eq((int) $summary['links'][0]['total'], 12, 'link totals aggregate across days');
    assert_eq((int) $summary['links'][0]['desktop'], 6, 'desktop clicks aggregated across days');
    assert_eq((int) $summary['links'][0]['mobile'], 6, 'mobile clicks aggregated across days');
    assert_eq((string) $summary['links'][1]['short_path'], '/ig/ABC123', 'second link remains visible in summary');
    assert_eq(count($summary['days']), 3, 'daily summary keeps only days with clicks inside the dashboard window');

    echo "\n[Analytics - stats page is fail-closed]\n";

    $missingKey = jo_route_request(['REQUEST_URI' => '/stats'], [], []);
    $notFound = jo_route_request(['REQUEST_URI' => '/definitely-missing'], [], []);
    assert_eq($missingKey['status'], 404, 'stats page is hidden without data/stats.key');
    assert_eq($missingKey['body'], $notFound['body'], 'stats page without a key is indistinguishable from a missing page');

    assert_false(jo_stats_key_valid('s3cret-key-value'), 'stats key is invalid before stats.key exists');

    file_put_contents(JO_STATS_KEY_FILE, "s3cret-key-value\n");

    assert_true(jo_stats_key_valid(" s3cret-key-value \n"), 'stats key validation trims surrounding whitespace');
    assert_false(jo_stats_key_valid('wrong-key-value'), 'stats key rejects the wrong value');

    $response = jo_route_request(['REQUEST_URI' => '/stats'], ['key' => 'wrong-key-value'], []);
    assert_eq($response['status'], 404, 'stats page rejects a wrong key');
    assert_eq($response['body'], $notFound['body'], 'stats page with a wrong key is indistinguishable from a missing page');

    $response = jo_route_request(['REQUEST_URI' => '/stats'], ['key' => ['s3cret-key-value']], []);
    assert_eq($response['status'], 404, 'stats page rejects a non-string key');

    $response = jo_route_request(['REQUEST_URI' => '/stats'], ['key' => 's3cret-key-value'], []);
    assert_eq($response['status'], 200, 'stats page opens with the right key');
    assert_contains($response['body'], '/yt/dQw4w9WgXcQ', 'stats page lists the tracked link');
    assert_contains($response['body'], '/ig/ABC123', 'stats page lists older links from the dashboard window');

    file_put_contents(JO_STATS_KEY_FILE, "short\n");
    assert_false(jo_stats_key_valid('short'), 'a short stats key is treated as unconfigured');
    $response = jo_route_request(['REQUEST_URI' => '/stats'], ['key' => 'short'], []);
    assert_eq($response['status'], 404, 'a key below the minimum length counts as unconfigured');

    echo "\n[Analytics - raw HTML escaping]\n";

    $rowsHtml = jo_stats_rows_html([[
        'short_path' => '/x/"<script>alert(1)</script>',
        'total' => '7<script>',
        'mobile' => '2abc',
        'desktop' => '3xyz',
    ]]);
    assert_not_contains($rowsHtml, '<script>alert(1)</script>', 'stats rows escape HTML in short paths');
    assert_contains($rowsHtml, '&lt;script&gt;alert(1)&lt;/script&gt;', 'stats rows render escaped path text');
    assert_contains($rowsHtml, '>7<', 'stats rows cast totals to integers');

    $daysHtml = jo_stats_days_html([
        ['day' => '2026-08-04<script>', 'total' => '5abc'],
        ['day' => '2026-08-05', 'total' => '10xyz'],
    ]);
    assert_not_contains($daysHtml, '<script>', 'stats days escape HTML in day labels');
    assert_contains($daysHtml, 'width: 50%', 'stats days scale bar widths from integer totals');
    assert_contains($daysHtml, '>5<', 'stats days cast totals to integers');

    @unlink(JO_STATS_DB);
    @unlink(JO_STATS_KEY_FILE);
    @rmdir(JO_STATS_DIR);
}

// ─── Summary ────────────────────────────────────────────────────────────────

echo "\n" . str_repeat('─', 50) . "\n";
echo "Results: {$passed} passed, {$failed} failed\n";
exit($failed > 0 ? 1 : 0);
