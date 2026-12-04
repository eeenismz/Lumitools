<?php
// Cached, rate-limited access to the explorer's MCP tools, shared by every route that needs real data.
require_once __DIR__ . '/mcp.php';

// After a failed call, wait this long before asking the explorer again, so an outage doesn't make
// every request hang for the curl timeout (each app load sends several requests).
define('LUMI_EXPLORER_RETRY_AFTER_FAIL', 60);

// The mtime of this file marks the last failed call (public/api/data/: writable by PHP, denied by nginx).
function lumi_explorer_fail_mark() {
    return dirname(__DIR__) . '/data/explorer-failed';
}

// True when the explorer failed less than LUMI_EXPLORER_RETRY_AFTER_FAIL seconds ago.
function lumi_explorer_failed_recently() {
    $mark = lumi_explorer_fail_mark();
    return is_file($mark) && time() - filemtime($mark) < LUMI_EXPLORER_RETRY_AFTER_FAIL;
}

// Calls a tool with the back-off applied. Throws RuntimeException on failure (and marks it).
function lumi_explorer_call($tool, $args) {
    if (lumi_explorer_failed_recently()) {
        throw new RuntimeException('explorer failed recently, waiting before retry');
    }
    $mark = lumi_explorer_fail_mark();
    try {
        $data = lumi_mcp_call($tool, $args);
    } catch (Exception $e) {
        @touch($mark);
        throw $e;
    }
    if (is_file($mark)) {
        @unlink($mark);
    }
    return $data;
}

// Same as lumi_explorer_call, but answers from the explorer_cache table when the stored reply is younger
// than $ttl seconds. If the explorer fails, an older stored reply is returned instead (with stale = true).
// Returns array('data' => ..., 'fetchedAt' => ISO time, 'stale' => bool).
function lumi_explorer_cached($tool, $args, $ttl) {
    $pdo = lumi_db();
    $key = $tool . ':' . json_encode($args);
    $stmt = $pdo->prepare('SELECT json, fetched_at FROM explorer_cache WHERE cache_key = ?');
    $stmt->execute(array($key));
    $row = $stmt->fetch();
    if ($row && time() - strtotime($row['fetched_at']) < $ttl) {
        return array('data' => json_decode($row['json'], true), 'fetchedAt' => $row['fetched_at'], 'stale' => false);
    }
    try {
        $data = lumi_explorer_call($tool, $args);
    } catch (Exception $e) {
        if ($row) {
            error_log('lumitools: explorer ' . $tool . ' failed, serving cached reply: ' . $e->getMessage());
            return array('data' => json_decode($row['json'], true), 'fetchedAt' => $row['fetched_at'], 'stale' => true);
        }
        throw $e;
    }
    $now = gmdate('Y-m-d\TH:i:s\Z');
    $save = $pdo->prepare('INSERT OR REPLACE INTO explorer_cache (cache_key, json, fetched_at) VALUES (?, ?, ?)');
    $save->execute(array($key, json_encode($data), $now));
    // Keep the table small: replies older than 7 days are never served anyway
    $pdo->prepare('DELETE FROM explorer_cache WHERE fetched_at < ?')->execute(array(gmdate('Y-m-d\\TH:i:s\\Z', time() - 7 * 86400)));
    return array('data' => $data, 'fetchedAt' => $now, 'stale' => false);
}

// Saves the Silver held at time $at (ISO UTC) and drops points older than 40 days.
function lumi_record_silver_point($at, $silver) {
    $pdo = lumi_db();
    $pdo->prepare('INSERT OR REPLACE INTO silver_points (at, silver) VALUES (?, ?)')->execute(array($at, (int) $silver));
    $pdo->prepare('DELETE FROM silver_points WHERE at < ?')->execute(array(gmdate('Y-m-d\\TH:i:s\\Z', time() - 40 * 86400)));
}

// The first Silver point at or after $since (ISO UTC), or null. Used as the window's starting balance.
function lumi_silver_point_after($since) {
    $stmt = lumi_db()->prepare('SELECT at, silver FROM silver_points WHERE at >= ? ORDER BY at LIMIT 1');
    $stmt->execute(array($since));
    $row = $stmt->fetch();
    return $row ? array('at' => $row['at'], 'silver' => (int) $row['silver']) : null;
}
