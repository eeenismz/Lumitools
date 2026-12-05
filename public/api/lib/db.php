<?php
// SQLite access via PDO. The database file lives in public/api/data/ (gitignored).
// Tables are created on demand, and each job's template is seeded only if its row is missing.

// Returns the shared PDO connection, creating the file and tables on first use.
function lumi_db() {
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }

    // dirname(__DIR__) is public/api, so this is public/api/data/lumitools.sqlite
    $path = dirname(__DIR__) . '/data/lumitools.sqlite';
    $pdo = new PDO('sqlite:' . $path);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

    $pdo->exec('CREATE TABLE IF NOT EXISTS gear_tags (
        serial TEXT PRIMARY KEY,
        set_name TEXT NOT NULL,
        note TEXT,
        updated_at TEXT
    )');
    // Latest explorer snapshot per job (ExplorerProvider). json is a CharacterSnapshot.
    $pdo->exec('CREATE TABLE IF NOT EXISTS snapshots (
        job TEXT PRIMARY KEY,
        json TEXT NOT NULL,
        taken_at TEXT NOT NULL
    )');
    // Short-lived copies of explorer tool replies (lib/explorer.php). cache_key = tool + arguments.
    $pdo->exec('CREATE TABLE IF NOT EXISTS explorer_cache (
        cache_key TEXT PRIMARY KEY,
        json TEXT NOT NULL,
        fetched_at TEXT NOT NULL
    )');
    // One row per Thailand date, written by the daily cron (route cron-silver): the 24 h before the run.
    // by_kind is the paidToGame.byKind list as JSON.
    $pdo->exec('CREATE TABLE IF NOT EXISTS silver_days (
        day TEXT PRIMARY KEY,
        silver_end INTEGER NOT NULL,
        paid INTEGER NOT NULL,
        by_kind TEXT NOT NULL,
        sent INTEGER NOT NULL,
        received INTEGER NOT NULL,
        recorded_at TEXT NOT NULL
    )');
    // Silver held at each explorer refresh (at most one per 5 minutes), so the app can measure Silver
    // gained over a window; the explorer itself only reports Silver now. Kept for 40 days.
    $pdo->exec('CREATE TABLE IF NOT EXISTS silver_points (
        at TEXT PRIMARY KEY,
        silver INTEGER NOT NULL
    )');
    $pdo->exec('CREATE TABLE IF NOT EXISTS templates (
        job TEXT PRIMARY KEY,
        json TEXT NOT NULL,
        updated_at TEXT
    )');
    // Goal Coach goals (lib/goals.php). target and start are JSON; start is only set for gear goals
    // (the refine worn when the goal was made).
    $pdo->exec('CREATE TABLE IF NOT EXISTS goals (
        id INTEGER PRIMARY KEY,
        type TEXT NOT NULL,
        title TEXT NOT NULL,
        target TEXT NOT NULL,
        start TEXT,
        created_at TEXT NOT NULL,
        updated_at TEXT NOT NULL
    )');
    // Discord Digest items, written by the external digest job (POST route=digest, X-Digest-Token). summary, tags and
    // matched are JSON. affects_build is 1 when a build name matched at post time (lib/digest.php). Pruned after 60 days.
    $pdo->exec('CREATE TABLE IF NOT EXISTS digest_items (
        id TEXT PRIMARY KEY,
        channel TEXT NOT NULL,
        author TEXT NOT NULL,
        posted_at TEXT NOT NULL,
        summary TEXT NOT NULL,
        link TEXT NOT NULL,
        tags TEXT NOT NULL,
        affects_build INTEGER NOT NULL,
        matched TEXT NOT NULL,
        received_at TEXT NOT NULL
    )');
    // Small app-wide settings as JSON. Used for refine_rates: level => success percent, entered by hand.
    $pdo->exec('CREATE TABLE IF NOT EXISTS settings (
        key TEXT PRIMARY KEY,
        json TEXT NOT NULL,
        updated_at TEXT
    )');

    // INSERT OR IGNORE keeps any template the user has already edited
    $templates = require __DIR__ . '/seed-templates.php';
    $now = gmdate('Y-m-d\TH:i:s\Z');
    $seed = $pdo->prepare('INSERT OR IGNORE INTO templates (job, json, updated_at) VALUES (?, ?, ?)');
    foreach ($templates as $job => $template) {
        $seed->execute(array($job, json_encode($template), $now));
    }
    return $pdo;
}
