<?php
require_once __DIR__ . '/DataProvider.php';
require_once __DIR__ . '/../mcp.php';
require_once __DIR__ . '/../normalize.php';

// Real data from the Lumivara Explorer's public MCP server, for the character in CHARACTER_NAME.
// The explorer only shows the worn gear of the job the character is on now, so each job's latest
// snapshot is kept in SQLite (table snapshots). The other job keeps its last known gear and takenAt.
class ExplorerProvider implements DataProvider {
    // Seconds a stored snapshot counts as fresh before the explorer is asked again (be polite to their server)
    const FRESH_SECONDS = 300;
    // After a failed call, wait this long before asking the explorer again, so an outage doesn't make
    // every request hang for the curl timeout (each app load sends several requests)
    const RETRY_AFTER_FAIL_SECONDS = 60;

    private $name;
    private $refreshed = false;

    public function __construct($name) {
        if (!is_string($name) || trim($name) === '') {
            throw new RuntimeException('CHARACTER_NAME is not set');
        }
        $this->name = trim($name);
    }

    public function getCurrentJob(): string {
        $this->refresh();
        // The current job is the one seen most recently
        $row = lumi_db()->query('SELECT job FROM snapshots ORDER BY taken_at DESC LIMIT 1')->fetch();
        if (!$row) {
            throw new RuntimeException('no snapshot stored yet');
        }
        return $row['job'];
    }

    public function getSnapshot(string $job): ?array {
        $this->refresh();
        $stmt = lumi_db()->prepare('SELECT json FROM snapshots WHERE job = ?');
        $stmt->execute(array($job));
        $row = $stmt->fetch();
        if (!$row) {
            return null; // never seen on this job yet
        }
        $snapshot = json_decode($row['json'], true);
        return is_array($snapshot) ? $snapshot : null;
    }

    // Asks the explorer for fresh data at most once per request, and only when the newest stored
    // snapshot is older than FRESH_SECONDS. If the explorer fails but stored data exists, the stored
    // data is served (and the failure logged); with nothing stored the error goes up to index.php.
    private function refresh() {
        if ($this->refreshed) {
            return;
        }
        $this->refreshed = true;

        $pdo = lumi_db();
        $latest = $pdo->query('SELECT MAX(taken_at) AS t FROM snapshots')->fetch();
        $latestAt = ($latest && $latest['t']) ? strtotime($latest['t']) : 0;
        if ($latestAt && time() - $latestAt < self::FRESH_SECONDS) {
            return;
        }

        // The mtime of this file marks the last failed call (public/api/data/, writable by PHP, denied by nginx)
        $failMark = dirname(__DIR__, 2) . '/data/explorer-failed';
        $recentFail = is_file($failMark) && time() - filemtime($failMark) < self::RETRY_AFTER_FAIL_SECONDS;
        if ($recentFail) {
            if ($latestAt) {
                return;
            }
            throw new RuntimeException('explorer failed recently, waiting before retry');
        }

        try {
            $character = lumi_mcp_call('get_character', array('name' => $this->name));
            if (is_file($failMark)) {
                @unlink($failMark);
            }
        } catch (Exception $e) {
            @touch($failMark);
            if ($latestAt) {
                error_log('lumitools: explorer refresh failed, serving stored data: ' . $e->getMessage());
                return;
            }
            throw $e;
        }

        $now = gmdate('Y-m-d\TH:i:s\Z');
        $snapshot = lumi_normalize_character($character, $now);
        if ($snapshot['job'] === '') {
            throw new RuntimeException('explorer reply has no classId');
        }
        $stmt = $pdo->prepare('INSERT OR REPLACE INTO snapshots (job, json, taken_at) VALUES (?, ?, ?)');
        $stmt->execute(array($snapshot['job'], json_encode($snapshot), $now));
    }
}
