<?php
// Pure functions that shape explorer replies into what the app shows (no database, no network),
// so they can be tested with fixtures (tests/insights-test.php).

// Keeps only the scalar fields of a list of event arrays (drops nested lists), at most $max entries.
function lumi_flat_events($list, $max) {
    $out = array();
    foreach (is_array($list) ? array_slice($list, 0, $max) : array() as $event) {
        if (!is_array($event)) {
            continue;
        }
        $flat = array();
        foreach ($event as $k => $v) {
            if (is_scalar($v) || $v === null) {
                $flat[$k] = $v;
            }
        }
        $out[] = $flat;
    }
    return $out;
}

// find_item (by serial) + trace_gear -> {where, history[], left[], summary}.
// where: "worn" | "bag" | "storage" | null (not held any more).
function lumi_gear_info($find, $trace) {
    $where = null;
    foreach (array('bag', 'storage') as $place) {
        $gear = isset($find['holding'][$place]['gear']) ? $find['holding'][$place]['gear'] : array();
        foreach ($gear as $g) {
            $where = !empty($g['worn']) ? 'worn' : $place;
            break 2;
        }
    }
    $history = array();
    $receipts = isset($trace['receipts']) && is_array($trace['receipts']) ? $trace['receipts'] : array();
    foreach (array_slice($receipts, 0, 20) as $r) {
        $history[] = array(
            'at' => isset($r['at']) ? $r['at'] : null,
            'how' => isset($r['meaning']) ? $r['meaning'] : (isset($r['kind']) ? $r['kind'] : ''),
            'from' => isset($r['from']) ? $r['from'] : '',
            'to' => isset($r['to']) ? $r['to'] : '',
            // gear market replies carry amount (price paid); trades may only have silver
            'silver' => isset($r['amount']) ? (int) $r['amount'] : (isset($r['silver']) ? (int) $r['silver'] : null),
        );
    }
    return array(
        'where' => $where,
        'history' => $history,
        'left' => lumi_flat_events(isset($find['leftTheBag']) ? $find['leftTheBag'] : array(), 20),
        'summary' => isset($find['summary']) ? (string) $find['summary'] : '',
    );
}

// silver_days rows (oldest first) -> same rows plus derived farm income.
// Monster drops, quests and NPC sales are invisible to the explorer, so a day's farm income is derived:
// farm = (silver at end - silver at end of the day before) + paid to the game + sent to players - received.
// Only possible when the row for the previous calendar day exists; otherwise farm is null.
function lumi_silver_days($rows) {
    $out = array();
    $prev = null;
    foreach ($rows as $row) {
        $farm = null;
        if ($prev !== null && date('Y-m-d', strtotime($row['day'] . ' -1 day')) === $prev['day']) {
            $farm = (int) $row['silver_end'] - (int) $prev['silver_end']
                + (int) $row['paid'] + (int) $row['sent'] - (int) $row['received'];
        }
        $byKind = json_decode($row['by_kind'], true);
        $out[] = array(
            'day' => $row['day'],
            'silverEnd' => (int) $row['silver_end'],
            'paid' => (int) $row['paid'],
            'byKind' => is_array($byKind) ? $byKind : array(),
            'sent' => (int) $row['sent'],
            'received' => (int) $row['received'],
            'farm' => $farm,
        );
        $prev = $row;
    }
    return $out;
}

// where_did_silver_go reply -> the Silver screen's window summary.
// $start is the first saved Silver point inside the window (array at, silver) or null. Net and the derived
// farm income need it; they stay null when no point lies within 2 hours after the window start.
function lumi_silver_window($w, $hours, $start = null) {
    $byKind = isset($w['paidToGame']['byKind']) && is_array($w['paidToGame']['byKind']) ? $w['paidToGame']['byKind'] : array();
    $kinds = array();
    $refinePerAttempt = null;
    foreach ($byKind as $k) {
        $how = isset($k['how']) ? (string) $k['how'] : '';
        $silver = isset($k['silver']) ? (int) $k['silver'] : 0;
        $count = isset($k['count']) ? (int) $k['count'] : 0;
        $kinds[] = array('how' => $how, 'silver' => $silver, 'count' => $count);
        if ($how === 'refine' && $count > 0) {
            $refinePerAttempt = (int) round($silver / $count);
        }
    }
    // biggest spending first
    usort($kinds, function ($a, $b) { return $b['silver'] - $a['silver']; });
    $p = isset($w['betweenPlayers']) ? $w['betweenPlayers'] : array();
    $receipts = array();
    foreach (isset($p['receipts']) && is_array($p['receipts']) ? array_slice($p['receipts'], 0, 30) : array() as $r) {
        $receipts[] = array(
            'at' => isset($r['at']) ? $r['at'] : null,
            'how' => isset($r['meaning']) ? $r['meaning'] : '',
            'direction' => isset($r['direction']) ? $r['direction'] : '',
            'silver' => isset($r['silver']) ? (int) $r['silver'] : 0,
            'item' => isset($r['item']) ? $r['item'] : '',
            'quantity' => isset($r['quantity']) ? (int) $r['quantity'] : null,
            // the other player: the receiver when we paid, the sender when we were paid
            'who' => (isset($r['direction']) && $r['direction'] === 'out')
                ? (isset($r['to']) ? $r['to'] : '') : (isset($r['from']) ? $r['from'] : ''),
        );
    }
    $paidTotal = isset($w['paidToGame']['total']) ? (int) $w['paidToGame']['total'] : 0;
    $sent = isset($p['sent']) ? (int) $p['sent'] : 0;
    $received = isset($p['received']) ? (int) $p['received'] : 0;
    $silverNow = isset($w['silverNow']) ? (int) $w['silverNow'] : null;
    $net = null;
    $farm = null;
    $since = isset($w['since']) ? strtotime($w['since']) : false;
    if ($start !== null && $silverNow !== null && $since !== false
        && strtotime($start['at']) - $since <= 2 * 3600) {
        $net = $silverNow - (int) $start['silver'];
        // same formula as lumi_silver_days: what changed + what left to the game and players - what came in
        $farm = $net + $paidTotal + $sent - $received;
    }
    return array(
        'hours' => (int) $hours,
        'net' => $net,
        'farm' => $farm,
        'startAt' => $start !== null ? $start['at'] : null,
        'since' => isset($w['since']) ? $w['since'] : null,
        'silverNow' => isset($w['silverNow']) ? (int) $w['silverNow'] : null,
        'paidTotal' => $paidTotal,
        'byKind' => $kinds,
        'refinePerAttempt' => $refinePerAttempt,
        'sent' => $sent,
        'received' => $received,
        'receipts' => $receipts,
    );
}

// Silver points of the current Thailand day ($points: rows with at (ISO UTC) and silver) -> 24 hourly values
// for the Silver chart. Each hour keeps its LAST point. An hour without one is null (a gap: never interpolated),
// and so is every hour after the current one. Thailand has no DST, so an hour is a whole hour past local midnight.
function lumi_silver_hourly($points, $nowTs) {
    $tz = new DateTimeZone('Asia/Bangkok');
    $now = new DateTime('@' . (int) $nowTs);
    $now->setTimezone($tz);
    $dayStart = (new DateTime($now->format('Y-m-d') . ' 00:00:00', $tz))->getTimestamp();
    $currentHour = (int) $now->format('G');
    $latest = array_fill(0, 24, null); // hour => array(timestamp, silver) of the latest point in that hour
    foreach ($points as $p) {
        $ts = isset($p['at']) ? strtotime($p['at']) : false;
        if ($ts === false) {
            continue;
        }
        $hour = (int) floor(($ts - $dayStart) / 3600);
        if ($hour < 0 || $hour > 23 || $hour > $currentHour) {
            continue;
        }
        if ($latest[$hour] === null || $ts >= $latest[$hour][0]) {
            $latest[$hour] = array($ts, (int) $p['silver']);
        }
    }
    $out = array();
    for ($h = 0; $h < 24; $h++) {
        $out[] = array('hour' => $h, 'silver' => $latest[$h] === null ? null : $latest[$h][1]);
    }
    return $out;
}

// Spend leaks: kinds whose silver in the last 24 h is far above a usual day.
// $byKind24h = the window's byKind list (how, silver, count). $dayRows = saved days, oldest first (lumi_silver_days).
// Needs at least 3 saved days; only the last 7 count. A day without the kind counts as 0 in the average.
// Flagged when silver >= 5000 AND silver > 2 x average. A kind with no usual spend (average 0) is flagged
// too when it is >= 5000, and its ratio is null. Result: flagged kinds, no usual spend first, then biggest ratio.
function lumi_silver_leaks($byKind24h, $dayRows) {
    $days = is_array($dayRows) ? array_slice($dayRows, -7) : array();
    if (count($days) < 3) {
        return array();
    }
    // Total silver per kind over those days. Amounts are compared as magnitudes, like the Silver screen shows them.
    $sumByHow = array();
    foreach ($days as $d) {
        foreach (isset($d['byKind']) && is_array($d['byKind']) ? $d['byKind'] : array() as $k) {
            $how = isset($k['how']) ? (string) $k['how'] : '';
            $amount = abs(isset($k['silver']) ? (int) $k['silver'] : 0);
            $sumByHow[$how] = (isset($sumByHow[$how]) ? $sumByHow[$how] : 0) + $amount;
        }
    }
    $n = count($days);
    $leaks = array();
    foreach ($byKind24h as $k) {
        $how = isset($k['how']) ? (string) $k['how'] : '';
        $silver = abs(isset($k['silver']) ? (int) $k['silver'] : 0);
        $avg = (isset($sumByHow[$how]) ? $sumByHow[$how] : 0) / $n;
        // Average 0: any amount is more than 2 x 0, so only the 5000 floor applies.
        if ($silver < 5000 || $silver <= 2 * $avg) {
            continue;
        }
        $leaks[] = array(
            'how' => $how,
            'silver' => $silver,
            'average' => (int) round($avg),
            'ratio' => $avg > 0 ? round($silver / $avg, 1) : null,
        );
    }
    // INF stands in for a null ratio so "no usual spend" sorts first
    usort($leaks, function ($a, $b) {
        $ra = $a['ratio'] === null ? INF : $a['ratio'];
        $rb = $b['ratio'] === null ? INF : $b['ratio'];
        if ($ra === $rb) {
            return 0;
        }
        return $ra < $rb ? 1 : -1;
    });
    return $leaks;
}
