<?php
// Goal Coach calculations (no database, no network), so tests/goals-test.php can check them with fictional numbers.
// index.php gathers the inputs (snapshots, Silver, saved refine rates, saved days) and calls these functions.

define('LUMI_GOAL_JOBS', array('kensei', 'ironfist'));
define('LUMI_GEAR_SLOTS', array('head', 'face', 'mouth', 'sword', 'armor', 'shield', 'garment', 'shoes', 'ammo', 'accessory1', 'accessory2'));

// --- validation ----------------------------------------------------------------

// A goal title or checklist item: a string of 1..$max characters, with no control or invisible characters.
// /u counts characters, not bytes, so Thai text gets the full length. /D stops "$" before a trailing newline.
function lumi_goal_text_ok($text, $max) {
    return is_string($text)
        && preg_match('/^.{1,' . $max . '}$/suD', $text) === 1
        && preg_match('/\p{C}/u', $text) !== 1;
}

// Checks a goal from the app (create or edit). Returns array('error' => message) when invalid, or
// array('type' => ..., 'title' => ..., 'target' => ...) with the target rebuilt from the known fields only.
// The gear start refine is not an input: the server reads it from the snapshot when the goal is created.
function lumi_goal_check($input) {
    if (!is_array($input)) {
        return array('error' => 'invalid goal');
    }
    $type = isset($input['type']) ? $input['type'] : '';
    if (!in_array($type, array('silver', 'gear', 'level', 'custom'), true)) {
        return array('error' => 'unknown goal type');
    }
    // Trimmed first, so spaces alone count as empty
    $title = isset($input['title']) && is_string($input['title']) ? trim($input['title']) : '';
    if (!lumi_goal_text_ok($title, 80)) {
        return array('error' => 'title must be 1 to 80 characters');
    }
    $t = isset($input['target']) && is_array($input['target']) ? $input['target'] : array();

    if ($type === 'silver') {
        $amount = isset($t['amount']) ? $t['amount'] : null;
        // Whole numbers only (JSON 1.5 or "100" are refused)
        if (!is_int($amount) || $amount < 1 || $amount > 2000000000) {
            return array('error' => 'amount must be a whole number of Silver above 0');
        }
        $target = array('amount' => $amount);
    } elseif ($type === 'gear') {
        $job = isset($t['job']) ? $t['job'] : '';
        $slot = isset($t['slot']) ? $t['slot'] : '';
        $refine = isset($t['refine']) ? $t['refine'] : null;
        if (!in_array($job, LUMI_GOAL_JOBS, true)) {
            return array('error' => 'unknown job');
        }
        if (!in_array($slot, LUMI_GEAR_SLOTS, true)) {
            return array('error' => 'unknown gear slot');
        }
        if (!is_int($refine) || $refine < 1 || $refine > 20) {
            return array('error' => 'refine must be a whole number from 1 to 20');
        }
        $target = array('job' => $job, 'slot' => $slot, 'refine' => $refine);
    } elseif ($type === 'level') {
        $kind = isset($t['kind']) ? $t['kind'] : '';
        $job = isset($t['job']) ? $t['job'] : '';
        $level = isset($t['level']) ? $t['level'] : null;
        if (!in_array($kind, array('base', 'job'), true)) {
            return array('error' => 'kind must be base or job');
        }
        if (!in_array($job, LUMI_GOAL_JOBS, true)) {
            return array('error' => 'unknown job');
        }
        if (!is_int($level) || $level < 1 || $level > 200) {
            return array('error' => 'level must be a whole number from 1 to 200');
        }
        $target = array('kind' => $kind, 'job' => $job, 'level' => $level);
    } else {
        $items = isset($t['items']) && is_array($t['items']) ? array_values($t['items']) : array();
        if (count($items) < 1 || count($items) > 30) {
            return array('error' => 'a checklist needs 1 to 30 items');
        }
        $clean = array();
        foreach ($items as $item) {
            $text = is_array($item) && isset($item['text']) && is_string($item['text']) ? trim($item['text']) : '';
            // done must be true or false, not missing
            $done = is_array($item) && isset($item['done']) ? $item['done'] : null;
            if (!lumi_goal_text_ok($text, 120) || !is_bool($done)) {
                return array('error' => 'each item needs text (1 to 120 characters) and done true or false');
            }
            $clean[] = array('text' => $text, 'done' => $done);
        }
        $target = array('items' => $clean);
    }
    return array('type' => $type, 'title' => $title, 'target' => $target);
}

// Checks the refine success rates from the app: an object of level => percent. Levels 1 to 20, percent above 0
// and up to 100. null means "unknown" and is left out. Returns array('error' => ...) or array('rates' => ...).
function lumi_refine_rates_check($input) {
    if (!is_array($input)) {
        return array('error' => 'invalid rates');
    }
    $rates = array();
    foreach ($input as $level => $percent) {
        if ($percent === null) {
            continue;
        }
        // Keys that are not plain integers (for example "01" or "abc") stay strings and fail this test
        if (!is_int($level) || $level < 1 || $level > 20) {
            return array('error' => 'levels must be 1 to 20');
        }
        if (!(is_int($percent) || is_float($percent)) || $percent <= 0 || $percent > 100) {
            return array('error' => 'percent must be a number above 0 and up to 100');
        }
        $rates[$level] = $percent;
    }
    ksort($rates);
    return array('rates' => $rates);
}

// Turns a goals table row into the array the rest of the code uses (target and start decoded from JSON).
function lumi_goal_from_row($row) {
    $target = json_decode($row['target'], true);
    $start = isset($row['start']) && $row['start'] !== null ? json_decode($row['start'], true) : null;
    return array(
        'id' => (int) $row['id'],
        'type' => $row['type'],
        'title' => $row['title'],
        'target' => is_array($target) ? $target : array(),
        'start' => is_array($start) ? $start : null,
        'createdAt' => $row['created_at'],
        'updatedAt' => $row['updated_at'],
    );
}

// --- progress ------------------------------------------------------------------

// Keeps a progress value between 0 and 1, so the bar never goes below 0% or above 100%.
function lumi_goal_clamp01($x) {
    if ($x < 0) {
        return 0.0;
    }
    if ($x > 1) {
        return 1.0;
    }
    return (float) $x;
}

// Silver still to earn for a Silver goal (never negative).
function lumi_silver_needed($amount, $silverNow) {
    return max(0, $amount - $silverNow);
}

// Silver goal progress: Silver now over the amount, capped at 1.
function lumi_silver_progress($amount, $silverNow) {
    if ($amount <= 0) {
        return 1.0;
    }
    return lumi_goal_clamp01($silverNow / $amount);
}

// Refine in one slot of a snapshot. The explorer leaves refine out when it is 0, so a missing value is 0,
// and so is an empty slot.
function lumi_worn_refine($snapshot, $slot) {
    $worn = isset($snapshot['wornGear']) && is_array($snapshot['wornGear']) ? $snapshot['wornGear'] : array();
    foreach ($worn as $piece) {
        if (is_array($piece) && isset($piece['slot']) && $piece['slot'] === $slot) {
            return isset($piece['refine']) ? (int) $piece['refine'] : 0;
        }
    }
    return 0;
}

// Gear goal progress from the refine at the start to the target. A target at or below the start is done
// once the current refine reaches it (so there is never a division by zero).
function lumi_gear_progress($start, $target, $current) {
    if ($target <= $start) {
        return $current >= $target ? 1.0 : 0.0;
    }
    return lumi_goal_clamp01(($current - $start) / ($target - $start));
}

// Level goal progress: current level over the target, capped at 1.
function lumi_level_progress($current, $target) {
    return lumi_goal_clamp01($current / $target);
}

// Checklist progress: items done over items total (the checker guarantees at least one item).
function lumi_checklist_progress($items) {
    $total = count($items);
    $done = 0;
    foreach ($items as $item) {
        if (!empty($item['done'])) {
            $done++;
        }
    }
    return $total > 0 ? lumi_goal_clamp01($done / $total) : 0.0;
}

// --- refine cost ---------------------------------------------------------------

// Attempts needed to go from refine level $from to $to, one level at a time. $rates is level => percent.
// Per level with success chance p: best = 1 try (lucky), expected = 1/p (average), worst = the 90th percentile
// of the number of tries, ceil(ln 0.1 / ln(1-p)). At p = 100% every level takes 1 try.
// Returns array('attempts' => array(best, expected, worst) or null, 'reason' => null or 'no_rates').
function lumi_refine_attempts($from, $to, $rates) {
    $best = 0;
    $expected = 0.0;
    $worst = 0;
    for ($level = $from + 1; $level <= $to; $level++) {
        // A level with no saved rate (or a rate of 0) makes the whole estimate unknown
        if (!isset($rates[$level]) || $rates[$level] <= 0) {
            return array('attempts' => null, 'reason' => 'no_rates');
        }
        $p = $rates[$level] / 100;
        $best += 1;
        $expected += 1 / $p;
        $worst += $p >= 1 ? 1 : (int) ceil(log(0.1) / log(1 - $p));
    }
    return array('attempts' => array('best' => $best, 'expected' => $expected, 'worst' => $worst), 'reason' => null);
}

// Silver cost of a refine goal: attempts x Silver per attempt.
// Returns array('silver' => array(best, expected, worst) or null, 'reason' => null, 'no_rates' or 'no_refine_cost').
function lumi_refine_cost($from, $to, $rates, $perAttempt) {
    $r = lumi_refine_attempts($from, $to, $rates);
    if ($r['attempts'] === null) {
        return array('silver' => null, 'reason' => $r['reason']);
    }
    $a = $r['attempts'];
    // Already at the target: nothing left to pay, so no rate or refine figure is needed
    if ($a['best'] === 0) {
        return array('silver' => array('best' => 0.0, 'expected' => 0.0, 'worst' => 0.0), 'reason' => null);
    }
    if ($perAttempt === null) {
        return array('silver' => null, 'reason' => 'no_refine_cost');
    }
    return array('silver' => array(
        'best' => $a['best'] * $perAttempt,
        'expected' => $a['expected'] * $perAttempt,
        'worst' => $a['worst'] * $perAttempt,
    ), 'reason' => null);
}

// Silver per refine attempt from the saved days (lumi_silver_days output, oldest first): total refine Silver over
// total refine attempts. Amounts are magnitudes (spend can be stored negative). Null when no attempts are saved.
function lumi_refine_per_attempt($days) {
    $silver = 0;
    $count = 0;
    foreach ($days as $d) {
        foreach (isset($d['byKind']) && is_array($d['byKind']) ? $d['byKind'] : array() as $k) {
            if (isset($k['how']) && $k['how'] === 'refine') {
                $silver += abs(isset($k['silver']) ? (int) $k['silver'] : 0);
                $count += isset($k['count']) ? (int) $k['count'] : 0;
            }
        }
    }
    return $count > 0 ? (int) round($silver / $count) : null;
}

// --- farm and time -------------------------------------------------------------

// Median of a list of numbers, or null for an empty list.
function lumi_median($values) {
    sort($values);
    $n = count($values);
    if ($n === 0) {
        return null;
    }
    $mid = (int) floor($n / 2);
    return $n % 2 === 1 ? (float) $values[$mid] : ($values[$mid - 1] + $values[$mid]) / 2;
}

// Typical daily Silver farm: median of the non-null farm values of the last 7 saved days (lumi_silver_days output).
// Needs at least 3 values and a median above 0. Returns array('value' => float or null, 'reason' => null or 'no_farm_history').
function lumi_daily_farm($days) {
    $farm = array();
    foreach (array_slice($days, -7) as $d) {
        if (isset($d['farm'])) {
            $farm[] = (float) $d['farm'];
        }
    }
    if (count($farm) < 3) {
        return array('value' => null, 'reason' => 'no_farm_history');
    }
    $median = lumi_median($farm);
    if ($median <= 0) {
        return array('value' => null, 'reason' => 'no_farm_history');
    }
    return array('value' => $median, 'reason' => null);
}

// Days to earn a Silver amount at the daily farm. Rounded UP to 0.1 day, so a short estimate never shows as 0.
function lumi_days_for($silver, $dailyFarm) {
    if ($silver <= 0) {
        return 0.0;
    }
    return ceil($silver / $dailyFarm * 10) / 10;
}

// The Thailand calendar date (Y-m-d) that is $days after $nowTs.
function lumi_thai_date_after($nowTs, $days) {
    $d = new DateTime('@' . (int) floor($nowTs + $days * 86400));
    $d->setTimezone(new DateTimeZone('Asia/Bangkok'));
    return $d->format('Y-m-d');
}

// Estimate for a Silver or gear goal. $silver is array(best, expected, worst) in Silver, or null with $silverReason
// saying why. Days need $dailyFarm; without it the Silver figures stay and $farmReason says why.
// Returns array('silver' => ints or null, 'days' => floats or null, 'eta' => Y-m-d or null, 'reason' => code or null).
function lumi_goal_estimate($silver, $silverReason, $dailyFarm, $farmReason, $nowTs) {
    $out = array('silver' => null, 'days' => null, 'eta' => null, 'reason' => null);
    if ($silver === null) {
        $out['reason'] = $silverReason;
        return $out;
    }
    $out['silver'] = array(
        'best' => (int) round($silver['best']),
        'expected' => (int) round($silver['expected']),
        'worst' => (int) round($silver['worst']),
    );
    if ($dailyFarm === null) {
        $out['reason'] = $farmReason;
        return $out;
    }
    $out['days'] = array(
        'best' => lumi_days_for($silver['best'], $dailyFarm),
        'expected' => lumi_days_for($silver['expected'], $dailyFarm),
        'worst' => lumi_days_for($silver['worst'], $dailyFarm),
    );
    $out['eta'] = lumi_thai_date_after($nowTs, $out['days']['expected']);
    return $out;
}

// --- one goal for the app --------------------------------------------------------

// Shapes one goal for the app: progress (0..1, or null when it cannot be known), progressReason, and the estimate
// (silver and gear goals only; null for the others).
// $ctx (gathered by index.php once per request):
//   snapshots   job => CharacterSnapshot or null
//   silverNow   Silver held now, or null
//   rates       level => percent (saved refine success rates)
//   perAttempt  Silver per refine attempt, or null
//   dailyFarm   float or null; farmReason says why it is null
//   now         timestamp
function lumi_goal_view($goal, $ctx) {
    $target = $goal['target'];
    $progress = null;
    $reason = null;
    $estimate = null;
    $now = $ctx['now'];

    if ($goal['type'] === 'silver') {
        if ($ctx['silverNow'] === null) {
            $reason = 'no_snapshot';
            $estimate = lumi_goal_estimate(null, 'no_snapshot', null, null, $now);
        } else {
            $needed = lumi_silver_needed($target['amount'], $ctx['silverNow']);
            $progress = lumi_silver_progress($target['amount'], $ctx['silverNow']);
            $silver = array('best' => $needed, 'expected' => $needed, 'worst' => $needed);
            $estimate = lumi_goal_estimate($silver, null, $ctx['dailyFarm'], $ctx['farmReason'], $now);
        }
    } elseif ($goal['type'] === 'gear') {
        $snap = isset($ctx['snapshots'][$target['job']]) ? $ctx['snapshots'][$target['job']] : null;
        if ($snap === null) {
            $reason = 'no_snapshot';
            $estimate = lumi_goal_estimate(null, 'no_snapshot', null, null, $now);
        } else {
            $current = lumi_worn_refine($snap, $target['slot']);
            $start = isset($goal['start']['refine']) ? (int) $goal['start']['refine'] : 0;
            $progress = lumi_gear_progress($start, $target['refine'], $current);
            // Attempts run from the refine worn now (not the start): the cost is what is left to pay
            $cost = lumi_refine_cost($current, $target['refine'], $ctx['rates'], $ctx['perAttempt']);
            $estimate = lumi_goal_estimate($cost['silver'], $cost['reason'], $ctx['dailyFarm'], $ctx['farmReason'], $now);
        }
    } elseif ($goal['type'] === 'level') {
        $snap = isset($ctx['snapshots'][$target['job']]) ? $ctx['snapshots'][$target['job']] : null;
        if ($snap === null) {
            $reason = 'no_snapshot';
        } else {
            $current = $target['kind'] === 'base' ? (int) $snap['baseLevel'] : (int) $snap['jobLevel'];
            $progress = lumi_level_progress($current, $target['level']);
        }
    } else {
        $progress = lumi_checklist_progress($target['items']);
    }

    return array(
        'id' => $goal['id'],
        'type' => $goal['type'],
        'title' => $goal['title'],
        'target' => $target,
        'start' => $goal['start'],
        'createdAt' => $goal['createdAt'],
        'updatedAt' => $goal['updatedAt'],
        'progress' => $progress,
        'progressReason' => $reason,
        'estimate' => $estimate,
    );
}
