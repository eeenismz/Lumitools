<?php
// Single API entry point. Routing is by ?route=; every route needs the X-App-Token header.
require_once __DIR__ . '/lib/config.php';
require_once __DIR__ . '/lib/db.php';
require_once __DIR__ . '/lib/auth.php';
require_once __DIR__ . '/lib/providers/DataProvider.php';
require_once __DIR__ . '/lib/providers/MockProvider.php';
require_once __DIR__ . '/lib/providers/ExplorerProvider.php';
require_once __DIR__ . '/lib/insights.php';

// All responses are JSON and must never be cached (personal data).
header('Content-Type: application/json');
header('Cache-Control: no-store');

// Sends a JSON body with the HTTP status code and stops the script.
function lumi_respond($code, $data) {
    http_response_code($code);
    echo json_encode($data);
    exit;
}

// Returns the data source picked by DATA_PROVIDER: "mock" (fictional files) or "explorer" (real data).
// One instance per request, so the explorer is asked at most once per request.
function lumi_provider() {
    static $provider = null;
    if ($provider !== null) {
        return $provider;
    }
    $kind = lumi_env('DATA_PROVIDER', 'mock');
    if ($kind === 'mock') {
        $provider = new MockProvider();
    } elseif ($kind === 'explorer') {
        $provider = new ExplorerProvider(lumi_env('CHARACTER_NAME', ''));
    } else {
        lumi_respond(500, array('error' => 'unknown data provider'));
    }
    return $provider;
}

// A gear serial: uppercase letters, digits and dashes, 4 to 40 characters.
// The /D modifier makes "$" match only at the very end (not before a trailing newline).
function lumi_valid_serial($serial) {
    return is_string($serial) && preg_match('/^[A-Z0-9-]{4,40}$/D', $serial) === 1;
}

// Shapes a gear_tags row into the GearTag JSON the app expects.
function lumi_tag_out($row) {
    return array(
        'serial' => $row['serial'],
        'set' => $row['set_name'],
        'note' => $row['note'],
        'updatedAt' => $row['updated_at'],
    );
}

$route = isset($_GET['route']) && is_string($_GET['route']) ? $_GET['route'] : '';
// The cron jobs (cron-job.org) have their own token, so the app token never has to leave the phone.
if ($route === 'cron-silver' || $route === 'cron-poll') {
    lumi_require_token('CRON_TOKEN', 'HTTP_X_CRON_TOKEN');
} else {
    lumi_require_token();
}
$method = $_SERVER['REQUEST_METHOD'];
$jobs = array('kensei', 'ironfist');

// Route table: which HTTP methods each route accepts.
$allowed = array(
    'status' => array('GET'),
    'snapshot' => array('GET'),
    'templates' => array('GET'),
    'tags' => array('GET', 'POST', 'DELETE'),
    'gear-info' => array('GET'),
    'silver' => array('GET'),
    'cron-silver' => array('GET'),
    'cron-poll' => array('GET'),
);
if (!isset($allowed[$route])) {
    lumi_respond(404, array('error' => 'not found'));
}
if (!in_array($method, $allowed[$route], true)) {
    header('Allow: ' . implode(', ', $allowed[$route]));
    lumi_respond(405, array('error' => 'method not allowed'));
}

try {
    if ($route === 'status') {
        $provider = lumi_provider();
        lumi_respond(200, array(
            'provider' => lumi_env('DATA_PROVIDER', 'mock'),
            'characterName' => lumi_env('CHARACTER_NAME', ''),
            'currentJob' => $provider->getCurrentJob(),
        ));
    }

    if ($route === 'snapshot') {
        $provider = lumi_provider();
        // job omitted (or empty) means the job the game is on now
        $job = (isset($_GET['job']) && $_GET['job'] !== '') ? $_GET['job'] : $provider->getCurrentJob();
        if (!in_array($job, $jobs, true)) {
            lumi_respond(400, array('error' => 'unknown job'));
        }
        $snapshot = $provider->getSnapshot($job);
        if ($snapshot === null) {
            // Not seen on this job yet (the explorer only shows the current job's worn gear)
            lumi_respond(404, array('error' => 'no data for this job yet', 'code' => 'no_snapshot'));
        }
        lumi_respond(200, $snapshot);
    }

    // Routes below need real data: with the mock provider they answer 409 code needs_explorer.
    if (in_array($route, array('gear-info', 'silver', 'cron-silver', 'cron-poll'), true)
        && lumi_env('DATA_PROVIDER', 'mock') !== 'explorer') {
        lumi_respond(409, array('error' => 'needs real data', 'code' => 'needs_explorer'));
    }
    $character = lumi_env('CHARACTER_NAME', '');

    if ($route === 'gear-info') {
        $serial = isset($_GET['serial']) ? $_GET['serial'] : '';
        if (!lumi_valid_serial($serial)) {
            lumi_respond(400, array('error' => 'invalid serial'));
        }
        // 10 minutes: history rarely changes, and the sheet may be opened many times
        $find = lumi_explorer_cached('find_item', array('name' => $character, 'item' => $serial), 600);
        $trace = lumi_explorer_cached('trace_gear', array('serial' => $serial), 600);
        $out = lumi_gear_info($find['data'], $trace['data']);
        $out['serial'] = $serial;
        $out['fetchedAt'] = $find['fetchedAt'];
        $out['stale'] = $find['stale'] || $trace['stale'];
        lumi_respond(200, $out);
    }

    if ($route === 'silver') {
        $hours = isset($_GET['hours']) ? (int) $_GET['hours'] : 24;
        if ($hours !== 24 && $hours !== 72) {
            lumi_respond(400, array('error' => 'hours must be 24 or 72'));
        }
        // Refresh the snapshot first (also records a Silver point), then the window summary
        lumi_provider()->getCurrentJob();
        $w = lumi_explorer_cached('where_did_silver_go', array('name' => $character, 'hours' => $hours), 600);
        $since = isset($w['data']['since']) ? $w['data']['since'] : gmdate('Y-m-d\TH:i:s\Z', time() - $hours * 3600);
        $out = lumi_silver_window($w['data'], $hours, lumi_silver_point_after($since));
        $rows = lumi_db()->query('SELECT * FROM silver_days ORDER BY day DESC LIMIT 31')->fetchAll();
        $out['days'] = lumi_silver_days(array_reverse($rows));
        // Today's Silver points (Thailand midnight onwards) for the hourly chart. ISO UTC strings sort as text.
        $nowTs = time();
        $tz = new DateTimeZone('Asia/Bangkok');
        $dayStart = gmdate('Y-m-d\TH:i:s\Z', (new DateTime('today', $tz))->getTimestamp());
        $pointStmt = lumi_db()->prepare('SELECT at, silver FROM silver_points WHERE at >= ? ORDER BY at');
        $pointStmt->execute(array($dayStart));
        $out['today'] = lumi_silver_hourly($pointStmt->fetchAll(), $nowTs);
        // Leaks compare the 24 h against the usual days before today (today's row may exist after a manual cron run)
        $todayDay = (new DateTime('now', $tz))->format('Y-m-d');
        $past = array_values(array_filter($out['days'], function ($d) use ($todayDay) {
            return $d['day'] < $todayDay;
        }));
        $out['leaks'] = $hours === 24 ? lumi_silver_leaks($out['byKind'], array_slice($past, -7)) : array();
        $out['fetchedAt'] = $w['fetchedAt'];
        $out['stale'] = $w['stale'];
        lumi_respond(200, $out);
    }

    if ($route === 'cron-silver') {
        // Records the 24 hours before now under today's Thailand date. Run once a day at a fixed time.
        $w = lumi_explorer_call('where_did_silver_go', array('name' => $character, 'hours' => 24));
        $win = lumi_silver_window($w, 24);
        $day = (new DateTime('now', new DateTimeZone('Asia/Bangkok')))->format('Y-m-d');
        $now = gmdate('Y-m-d\TH:i:s\Z');
        // The farm formula assumes 24 h between rows: a second run on the same day (a manual test, a
        // retry) would replace the row with a different window, so it is refused.
        $prev = lumi_db()->prepare('SELECT recorded_at FROM silver_days WHERE day = ?');
        $prev->execute(array($day));
        $prevAt = $prev->fetchColumn();
        if ($prevAt !== false && time() - strtotime($prevAt) < 20 * 3600) {
            lumi_respond(200, array('ok' => true, 'day' => $day, 'skipped' => 'already recorded today'));
        }
        $stmt = lumi_db()->prepare('INSERT OR REPLACE INTO silver_days
            (day, silver_end, paid, by_kind, sent, received, recorded_at) VALUES (?, ?, ?, ?, ?, ?, ?)');
        $stmt->execute(array($day, (int) $win['silverNow'], $win['paidTotal'], json_encode($win['byKind']),
            $win['sent'], $win['received'], $now));
        lumi_record_silver_point($now, (int) $win['silverNow']);
        lumi_respond(200, array('ok' => true, 'day' => $day));
    }

    if ($route === 'cron-poll') {
        // Hourly (cron-job.org): refreshes the snapshot if it is older than 5 min, which saves a Silver point
        // for the hourly chart. Replies with the newest point.
        lumi_provider()->getCurrentJob();
        $latest = lumi_db()->query('SELECT at, silver FROM silver_points ORDER BY at DESC LIMIT 1')->fetch();
        lumi_respond(200, array(
            'ok' => true,
            'at' => $latest ? $latest['at'] : null,
            'silver' => $latest ? (int) $latest['silver'] : null,
        ));
    }

    if ($route === 'templates') {
        $pdo = lumi_db();
        $rows = $pdo->query('SELECT job, json, updated_at FROM templates ORDER BY job')->fetchAll();
        $out = array();
        foreach ($rows as $row) {
            // object mode keeps empty JSON objects as {} instead of []
            $template = json_decode($row['json']);
            if (!is_object($template)) {
                continue;
            }
            $template->updatedAt = $row['updated_at'];
            $out[] = $template;
        }
        lumi_respond(200, $out);
    }

    if ($route === 'tags' && $method === 'GET') {
        $pdo = lumi_db();
        $rows = $pdo->query('SELECT serial, set_name, note, updated_at FROM gear_tags ORDER BY serial')->fetchAll();
        lumi_respond(200, array_map('lumi_tag_out', $rows));
    }

    if ($route === 'tags' && $method === 'POST') {
        $body = json_decode(file_get_contents('php://input'), true);
        if (!is_array($body)) {
            lumi_respond(400, array('error' => 'invalid json'));
        }
        $serial = isset($body['serial']) ? $body['serial'] : '';
        $set = isset($body['set']) && is_string($body['set']) ? trim($body['set']) : '';
        if (isset($body['note']) && !is_string($body['note'])) {
            lumi_respond(400, array('error' => 'invalid note'));
        }
        $note = isset($body['note']) && $body['note'] !== '' ? $body['note'] : null;
        if (!lumi_valid_serial($serial)) {
            lumi_respond(400, array('error' => 'invalid serial'));
        }
        // /u counts characters (not bytes), so Thai set names get the full 40 characters
        // \p{C} = control/invisible characters (NUL etc.), never valid in a set name
        if ($set === '' || preg_match('/^.{1,40}$/su', $set) !== 1 || preg_match('/\p{C}/u', $set) === 1) {
            lumi_respond(400, array('error' => 'invalid set'));
        }
        if ($note !== null && preg_match('/^.{0,500}$/su', $note) !== 1) {
            lumi_respond(400, array('error' => 'note too long'));
        }
        $now = gmdate('Y-m-d\TH:i:s\Z');
        // INSERT OR REPLACE is the upsert: a serial that is already tagged gets its set and note overwritten
        $stmt = lumi_db()->prepare('INSERT OR REPLACE INTO gear_tags (serial, set_name, note, updated_at) VALUES (?, ?, ?, ?)');
        $stmt->execute(array($serial, $set, $note, $now));
        lumi_respond(200, array('serial' => $serial, 'set' => $set, 'note' => $note, 'updatedAt' => $now));
    }

    if ($route === 'tags' && $method === 'DELETE') {
        $serial = isset($_GET['serial']) ? $_GET['serial'] : '';
        if (!lumi_valid_serial($serial)) {
            lumi_respond(400, array('error' => 'invalid serial'));
        }
        $stmt = lumi_db()->prepare('DELETE FROM gear_tags WHERE serial = ?');
        $stmt->execute(array($serial));
        lumi_respond(200, array('ok' => true));
    }
} catch (Throwable $e) {
    // Log the real reason on the server, but send the app only a generic message
    error_log('lumitools: ' . $e->getMessage());
    lumi_respond(500, array('error' => 'data error'));
}

// Not reached: every allowed route returns above.
lumi_respond(500, array('error' => 'data error'));
