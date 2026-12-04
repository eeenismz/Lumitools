<?php
// Single API entry point. Routing is by ?route=; every route needs the X-App-Token header.
require_once __DIR__ . '/lib/config.php';
require_once __DIR__ . '/lib/db.php';
require_once __DIR__ . '/lib/auth.php';
require_once __DIR__ . '/lib/providers/DataProvider.php';
require_once __DIR__ . '/lib/providers/MockProvider.php';
require_once __DIR__ . '/lib/providers/ExplorerProvider.php';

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

lumi_require_token();

$route = isset($_GET['route']) && is_string($_GET['route']) ? $_GET['route'] : '';
$method = $_SERVER['REQUEST_METHOD'];
$jobs = array('kensei', 'ironfist');

// Route table: which HTTP methods each route accepts.
$allowed = array(
    'status' => array('GET'),
    'snapshot' => array('GET'),
    'templates' => array('GET'),
    'tags' => array('GET', 'POST', 'DELETE'),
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
