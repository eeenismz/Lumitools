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
