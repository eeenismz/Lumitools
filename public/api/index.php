<?php
// Single API entry point. Routing is by ?route=; every route needs the X-App-Token header.
require_once __DIR__ . '/lib/config.php';
require_once __DIR__ . '/lib/db.php';
require_once __DIR__ . '/lib/auth.php';
require_once __DIR__ . '/lib/providers/DataProvider.php';
require_once __DIR__ . '/lib/providers/MockProvider.php';
require_once __DIR__ . '/lib/providers/ExplorerProvider.php';
require_once __DIR__ . '/lib/insights.php';
require_once __DIR__ . '/lib/goals.php';
require_once __DIR__ . '/lib/digest.php';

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

// Refine success rates saved in the settings table (level => percent). Empty array when none are saved.
function lumi_refine_rates_load() {
    $row = lumi_db()->query("SELECT json FROM settings WHERE key = 'refine_rates'")->fetch();
    $rates = $row ? json_decode($row['json'], true) : null;
    return is_array($rates) ? $rates : array();
}

// Everything the goal calculations need, gathered once per request. A provider that fails only leaves its input
// empty, so the goal says why (progressReason) instead of the whole list failing.
function lumi_goal_context() {
    $provider = lumi_provider();
    $snapshots = array();
    foreach (LUMI_GOAL_JOBS as $job) {
        try {
            $snapshots[$job] = $provider->getSnapshot($job);
        } catch (Exception $e) {
            error_log('lumitools: goals snapshot ' . $job . ' failed: ' . $e->getMessage());
            $snapshots[$job] = null;
        }
    }
    // Silver now comes from the newest snapshot (both jobs are the same character)
    $silverNow = null;
    $newest = '';
    foreach ($snapshots as $snap) {
        if ($snap !== null && isset($snap['silver'], $snap['takenAt']) && $snap['takenAt'] > $newest) {
            $newest = $snap['takenAt'];
            $silverNow = (int) $snap['silver'];
        }
    }
    // Farm and refine cost come from the saved days (up to 31, oldest first)
    $rows = lumi_db()->query('SELECT * FROM silver_days ORDER BY day DESC LIMIT 31')->fetchAll();
    $days = lumi_silver_days(array_reverse($rows));
    $farm = lumi_daily_farm($days);
    $perAttempt = lumi_refine_per_attempt($days);
    if ($perAttempt === null) {
        // No saved day has refines yet: fall back to the newest cached 24 h window
        $stmt = lumi_db()->prepare('SELECT json FROM explorer_cache WHERE cache_key LIKE ? ORDER BY fetched_at DESC LIMIT 1');
        $stmt->execute(array('where_did_silver_go:%"hours":24}'));
        $cached = $stmt->fetch();
        $w = $cached ? json_decode($cached['json'], true) : null;
        if (is_array($w)) {
            $perAttempt = lumi_silver_window($w, 24)['refinePerAttempt'];
        }
    }
    return array(
        'snapshots' => $snapshots,
        'silverNow' => $silverNow,
        'rates' => lumi_refine_rates_load(),
        'perAttempt' => $perAttempt,
        'dailyFarm' => $farm['value'],
        'farmReason' => $farm['reason'],
        'now' => time(),
    );
}

$route =isset($_GET['route']) && is_string($_GET['route']) ? $_GET['route'] : '';
// The cron jobs (cron-job.org) have their own token, so the app token never has to leave the phone.
// The digest job posts with its own token too (X-Digest-Token); its GET is the app's, like every other read.
if ($route === 'cron-silver' || $route === 'cron-poll') {
    lumi_require_token('CRON_TOKEN', 'HTTP_X_CRON_TOKEN');
} elseif ($route === 'digest' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    lumi_require_token('DIGEST_TOKEN', 'HTTP_X_DIGEST_TOKEN');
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
    'goals' => array('GET', 'POST', 'DELETE'),
    'refine-rates' => array('GET', 'POST'),
    'gear-info' => array('GET'),
    'silver' => array('GET'),
    'cron-silver' => array('GET'),
    'cron-poll' => array('GET'),
    'digest' => array('GET', 'POST'),
    'export' => array('GET'),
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
        // The provider serves the stored copy when the explorer is down, so check that a point was really saved
        // just now: a 502 makes cron-job.org report the failure instead of showing green while the chart has gaps
        $fresh = $latest && time() - strtotime($latest['at']) <= 15 * 60;
        lumi_respond($fresh ? 200 : 502, array(
            'ok' => $fresh,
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

    if ($route === 'goals' && $method === 'GET') {
        $ctx = lumi_goal_context();
        $rows = lumi_db()->query('SELECT * FROM goals ORDER BY id')->fetchAll();
        $out = array();
        foreach ($rows as $row) {
            $out[] = lumi_goal_view(lumi_goal_from_row($row), $ctx);
        }
        lumi_respond(200, $out);
    }

    if ($route === 'goals' && $method === 'POST') {
        $body = json_decode(file_get_contents('php://input'), true);
        if (!is_array($body)) {
            lumi_respond(400, array('error' => 'invalid json'));
        }
        $check = lumi_goal_check($body);
        if (isset($check['error'])) {
            lumi_respond(400, array('error' => $check['error']));
        }
        $pdo = lumi_db();
        $now = gmdate('Y-m-d\TH:i:s\Z');
        $ctx = lumi_goal_context();
        if (isset($body['id'])) {
            // Edit (checklist ticks, title, amounts, levels). The type, and a gear goal's job and slot, stay
            // as they were, because the start refine belongs to that piece.
            $id = $body['id'];
            if (!is_int($id) || $id < 1) {
                lumi_respond(400, array('error' => 'invalid id'));
            }
            $stmt = $pdo->prepare('SELECT * FROM goals WHERE id = ?');
            $stmt->execute(array($id));
            $row = $stmt->fetch();
            if (!$row) {
                lumi_respond(404, array('error' => 'not found'));
            }
            $stored = lumi_goal_from_row($row);
            if ($stored['type'] !== $check['type']) {
                lumi_respond(400, array('error' => 'a goal keeps its type'));
            }
            if ($check['type'] === 'gear' && ($stored['target']['job'] !== $check['target']['job']
                || $stored['target']['slot'] !== $check['target']['slot'])) {
                lumi_respond(400, array('error' => 'gear job and slot cannot change, add a new goal instead'));
            }
            $pdo->prepare('UPDATE goals SET title = ?, target = ?, updated_at = ? WHERE id = ?')
                ->execute(array($check['title'], json_encode($check['target']), $now, $id));
        } else {
            $start = null;
            if ($check['type'] === 'gear') {
                // The refine worn now is the start; without the job's gear it cannot be recorded
                $snap = isset($ctx['snapshots'][$check['target']['job']]) ? $ctx['snapshots'][$check['target']['job']] : null;
                if ($snap === null) {
                    lumi_respond(409, array('error' => 'no saved gear for this job yet', 'code' => 'no_snapshot'));
                }
                $start = json_encode(array('refine' => lumi_worn_refine($snap, $check['target']['slot'])));
            }
            $pdo->prepare('INSERT INTO goals (type, title, target, start, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?)')
                ->execute(array($check['type'], $check['title'], json_encode($check['target']), $start, $now, $now));
            $id = (int) $pdo->lastInsertId();
        }
        $stmt = $pdo->prepare('SELECT * FROM goals WHERE id = ?');
        $stmt->execute(array($id));
        lumi_respond(200, lumi_goal_view(lumi_goal_from_row($stmt->fetch()), $ctx));
    }

    if ($route === 'goals' && $method === 'DELETE') {
        $id = isset($_GET['id']) ? $_GET['id'] : '';
        if (!is_string($id) || preg_match('/^[1-9][0-9]{0,9}$/D', $id) !== 1) {
            lumi_respond(400, array('error' => 'invalid id'));
        }
        lumi_db()->prepare('DELETE FROM goals WHERE id = ?')->execute(array((int) $id));
        lumi_respond(200, array('ok' => true));
    }

    if ($route === 'refine-rates' && $method === 'GET') {
        // (object) keeps an empty set as {} (an empty PHP array would send [])
        lumi_respond(200, (object) lumi_refine_rates_load());
    }

    if ($route === 'export' && $method === 'GET') {
        // Everything the user saved, as one file for the app to download. Left out on purpose: the env file and
        // tokens, explorer_cache, snapshots and silver_points (cache-like data that rebuilds itself).
        $pdo = lumi_db();
        $tags = array_map('lumi_tag_out', $pdo->query('SELECT serial, set_name, note, updated_at FROM gear_tags ORDER BY serial')->fetchAll());
        $templates = array();
        foreach ($pdo->query('SELECT job, json, updated_at FROM templates ORDER BY job')->fetchAll() as $row) {
            // object mode keeps empty JSON objects as {} instead of []
            $template = json_decode($row['json']);
            if (!is_object($template)) {
                continue;
            }
            $template->updatedAt = $row['updated_at'];
            $templates[] = $template;
        }
        // Goals: the columns as saved, with target and start decoded back from JSON
        $goals = array();
        foreach ($pdo->query('SELECT * FROM goals ORDER BY id')->fetchAll() as $row) {
            $row['id'] = (int) $row['id'];
            $row['target'] = json_decode($row['target']);
            $row['start'] = $row['start'] !== null ? json_decode($row['start']) : null;
            $goals[] = $row;
        }
        // Silver days: one row per Thailand date, by_kind decoded
        $silverDays = array();
        foreach ($pdo->query('SELECT * FROM silver_days ORDER BY day')->fetchAll() as $row) {
            $row['silver_end'] = (int) $row['silver_end'];
            $row['paid'] = (int) $row['paid'];
            $row['sent'] = (int) $row['sent'];
            $row['received'] = (int) $row['received'];
            $row['by_kind'] = json_decode($row['by_kind']);
            $silverDays[] = $row;
        }
        // Digest items: every saved item, summary, tags and matched decoded
        $digest = array();
        foreach ($pdo->query('SELECT * FROM digest_items ORDER BY posted_at, id')->fetchAll() as $row) {
            $row['affects_build'] = (int) $row['affects_build'];
            $row['summary'] = json_decode($row['summary']);
            $row['tags'] = json_decode($row['tags']);
            $row['matched'] = json_decode($row['matched']);
            $digest[] = $row;
        }
        lumi_respond(200, array(
            'exportedAt' => gmdate('Y-m-d\TH:i:s\Z'),
            'app' => 'lumitools',
            'version' => 1,
            'tags' => $tags,
            'templates' => $templates,
            'goals' => $goals,
            // (object) keeps an empty set as {}
            'refineRates' => (object) lumi_refine_rates_load(),
            'silverDays' => $silverDays,
            'digest' => $digest,
        ));
    }

    if ($route === 'digest' && $method === 'GET') {
        // Newest first. days is 1 to 60 (default 14), counted back from now by posted time.
        $days = isset($_GET['days']) ? $_GET['days'] : '14';
        if (!is_string($days) || preg_match('/^[1-9][0-9]?$/D', $days) !== 1 || (int) $days > 60) {
            lumi_respond(400, array('error' => 'days must be 1 to 60'));
        }
        $cutoff = gmdate('Y-m-d\TH:i:s\Z', time() - (int) $days * 86400);
        $stmt = lumi_db()->prepare('SELECT * FROM digest_items WHERE posted_at >= ? ORDER BY posted_at DESC, id');
        $stmt->execute(array($cutoff));
        $out = array();
        foreach ($stmt->fetchAll() as $row) {
            $out[] = lumi_digest_view($row);
        }
        lumi_respond(200, $out);
    }

    if ($route === 'digest' && $method === 'POST') {
        $body = json_decode(file_get_contents('php://input'), true);
        if (!is_array($body)) {
            lumi_respond(400, array('error' => 'invalid json'));
        }
        // Every item is checked first: one bad item means nothing is saved
        $check = lumi_digest_check($body, time());
        if (isset($check['error'])) {
            lumi_respond(400, array('error' => $check['error']));
        }
        $pdo = lumi_db();
        // The build templates, keyed by job. An item's channel is its job name.
        $templates = array();
        foreach ($pdo->query('SELECT job, json FROM templates')->fetchAll() as $row) {
            $templates[$row['job']] = json_decode($row['json'], true);
        }
        $now = gmdate('Y-m-d\TH:i:s\Z');
        $pdo->beginTransaction();
        // Pruned on every post: posted more than 60 days ago
        $pdo->prepare('DELETE FROM digest_items WHERE posted_at < ?')
            ->execute(array(gmdate('Y-m-d\TH:i:s\Z', time() - 60 * 86400)));
        // INSERT OR REPLACE is the upsert: an item sent again (same id) is updated
        $stmt = $pdo->prepare('INSERT OR REPLACE INTO digest_items
            (id, channel, author, posted_at, summary, link, tags, affects_build, matched, received_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $affects = 0;
        foreach ($check['items'] as $item) {
            $template = isset($templates[$item['channel']]) ? $templates[$item['channel']] : null;
            $matched = lumi_digest_match($item, $template);
            if (count($matched) > 0) {
                $affects++;
            }
            $stmt->execute(array($item['id'], $item['channel'], $item['author'], $item['postedAt'],
                json_encode($item['summary']), $item['link'], json_encode($item['tags']),
                count($matched) > 0 ? 1 : 0, json_encode($matched), $now));
        }
        $pdo->commit();
        lumi_respond(200, array('ok' => true, 'saved' => count($check['items']), 'affectsBuild' => $affects));
    }

    if ($route === 'refine-rates' && $method === 'POST') {
        $body = json_decode(file_get_contents('php://input'), true);
        if (!is_array($body)) {
            lumi_respond(400, array('error' => 'invalid json'));
        }
        $check = lumi_refine_rates_check($body);
        if (isset($check['error'])) {
            lumi_respond(400, array('error' => $check['error']));
        }
        // The whole object is replaced: a level left blank in the app is removed here
        $stmt = lumi_db()->prepare('INSERT OR REPLACE INTO settings (key, json, updated_at) VALUES (?, ?, ?)');
        $stmt->execute(array('refine_rates', json_encode($check['rates']), gmdate('Y-m-d\TH:i:s\Z')));
        lumi_respond(200, (object) $check['rates']);
    }
} catch (Throwable $e) {
    // Log the real reason on the server, but send the app only a generic message
    error_log('lumitools: ' . $e->getMessage());
    lumi_respond(500, array('error' => 'data error'));
}

// Not reached: every allowed route returns above.
lumi_respond(500, array('error' => 'data error'));
