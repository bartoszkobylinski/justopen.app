<?php

/**
 * Optional, privacy-preserving click analytics for justopen.app.
 *
 * OPT-IN. Nothing is written unless a writable `data/` directory exists next to
 * this file. Create the directory to enable counting, delete it to disable and
 * return the app to its fully stateless default.
 *
 * What is stored: one aggregated row per (day, short path, platform) holding a
 * counter. No IP addresses, no user agents, no cookies, no per-visit rows — an
 * individual visitor cannot be identified or reconstructed from this data.
 *
 * The `data/` directory must not be reachable over HTTP; the shipped .htaccess
 * blocks it. See the "Analytics" section of README.md.
 */

const JO_STATS_DIR      = __DIR__ . '/data';
const JO_STATS_DB       = JO_STATS_DIR . '/stats.sqlite';
const JO_STATS_KEY_FILE = JO_STATS_DIR . '/stats.key';
const JO_STATS_KEY_MIN  = 8;
const JO_STATS_TOP_LINKS = 100;
const JO_STATS_DAYS      = 14;
const JO_STATS_PATH_MAX  = 300;


/* -------------------------------------------------------------------------
 * Opt-in switch and storage
 * ------------------------------------------------------------------------- */

function jo_stats_enabled(): bool
{
    return is_dir(JO_STATS_DIR) && is_writable(JO_STATS_DIR);
}

function jo_stats_db(): ?PDO
{
    static $db     = null;
    static $failed = false;

    if ($db !== null) {
        return $db;
    }
    if ($failed || !jo_stats_enabled()) {
        return null;
    }

    try {
        $pdo = new PDO('sqlite:' . JO_STATS_DB, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_TIMEOUT => 5,
        ]);
        $pdo->exec('PRAGMA busy_timeout = 5000');
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS clicks (
                day        TEXT    NOT NULL,
                short_path TEXT    NOT NULL,
                provider   TEXT    NOT NULL,
                platform   TEXT    NOT NULL,
                hits       INTEGER NOT NULL DEFAULT 0,
                PRIMARY KEY (day, short_path, platform)
            )'
        );
        $db = $pdo;
        return $db;
    } catch (Throwable $exception) {
        $failed = true;
        return null;
    }
}


/* -------------------------------------------------------------------------
 * Bot filtering
 *
 * Short links get pasted into chats, and every messenger fetches them to build
 * a preview card. Without this filter a single share into a group chat inflates
 * the counter by several "clicks" nobody made.
 * ------------------------------------------------------------------------- */

function jo_is_bot(string $userAgent): bool
{
    if (trim($userAgent) === '') {
        return true;
    }

    return preg_match(
        '~bot|crawl|spider|slurp|preview'
        . '|facebookexternalhit|whatsapp|telegram|slack|discord|skype|viber'
        . '|twitterbot|linkedinbot|pinterest|redditbot|embedly|quora'
        . '|curl|wget|python-requests|libwww|okhttp|go-http-client|java/|headless~i',
        $userAgent
    ) === 1;
}


/* -------------------------------------------------------------------------
 * Recording a click
 * ------------------------------------------------------------------------- */

function jo_track(string $shortPath, string $provider, string $platform, string $userAgent): void
{
    if (!jo_stats_enabled() || jo_is_bot($userAgent)) {
        return;
    }

    $db = jo_stats_db();
    if ($db === null) {
        return;
    }

    try {
        $params = [
            ':day'      => gmdate('Y-m-d'),
            ':path'     => substr($shortPath, 0, JO_STATS_PATH_MAX),
            ':platform' => $platform,
        ];

        // Two portable statements instead of UPSERT: ON CONFLICT needs SQLite
        // 3.24+, which shared hosting does not always ship.
        $db->prepare(
            'INSERT OR IGNORE INTO clicks (day, short_path, provider, platform, hits)
             VALUES (:day, :path, :provider, :platform, 0)'
        )->execute($params + [':provider' => $provider]);

        $db->prepare(
            'UPDATE clicks SET hits = hits + 1
             WHERE day = :day AND short_path = :path AND platform = :platform'
        )->execute($params);
    } catch (Throwable $exception) {
        // Analytics must never break a redirect. Swallow and move on.
    }
}


/* -------------------------------------------------------------------------
 * Stats page access
 *
 * Fail-closed: without a `data/stats.key` file holding a secret of at least
 * JO_STATS_KEY_MIN characters, the stats page does not exist.
 * ------------------------------------------------------------------------- */

function jo_stats_key_valid(string $provided): bool
{
    if (!jo_stats_enabled() || !is_file(JO_STATS_KEY_FILE)) {
        return false;
    }

    $expected = trim((string) @file_get_contents(JO_STATS_KEY_FILE));
    if (strlen($expected) < JO_STATS_KEY_MIN) {
        return false;
    }

    return hash_equals($expected, trim($provided));
}


/* -------------------------------------------------------------------------
 * Reading the numbers
 * ------------------------------------------------------------------------- */

function jo_stats_summary(): array
{
    $summary = [
        'total' => 0,
        'today' => 0,
        'last7' => 0,
        'links' => [],
        'days'  => [],
    ];

    $db = jo_stats_db();
    if ($db === null) {
        return $summary;
    }

    try {
        $now = time();

        $summary['total'] = (int) $db->query('SELECT COALESCE(SUM(hits), 0) FROM clicks')->fetchColumn();

        $statement = $db->prepare('SELECT COALESCE(SUM(hits), 0) FROM clicks WHERE day = :day');
        $statement->execute([':day' => gmdate('Y-m-d', $now)]);
        $summary['today'] = (int) $statement->fetchColumn();

        $statement = $db->prepare('SELECT COALESCE(SUM(hits), 0) FROM clicks WHERE day >= :from');
        $statement->execute([':from' => gmdate('Y-m-d', $now - 6 * 86400)]);
        $summary['last7'] = (int) $statement->fetchColumn();

        $summary['links'] = $db->query(
            'SELECT short_path,
                    provider,
                    SUM(hits) AS total,
                    SUM(CASE WHEN platform =  \'desktop\' THEN hits ELSE 0 END) AS desktop,
                    SUM(CASE WHEN platform <> \'desktop\' THEN hits ELSE 0 END) AS mobile
             FROM clicks
             GROUP BY short_path, provider
             ORDER BY total DESC, short_path ASC
             LIMIT ' . JO_STATS_TOP_LINKS
        )->fetchAll(PDO::FETCH_ASSOC);

        $statement = $db->prepare(
            'SELECT day, SUM(hits) AS total
             FROM clicks
             WHERE day >= :from
             GROUP BY day
             ORDER BY day ASC'
        );
        $statement->execute([':from' => gmdate('Y-m-d', $now - (JO_STATS_DAYS - 1) * 86400)]);
        $summary['days'] = $statement->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $exception) {
        // A broken or unreadable database shows as zeros, never as a fatal error.
    }

    return $summary;
}
