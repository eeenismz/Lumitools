<?php
// CLI test for the Goal Coach calculations and validation. Run: php tests/goals-test.php
// Fictional data only.
require __DIR__ . '/../public/api/lib/goals.php';

$fail = 0;
$pass = 0;
function check($label, $actual, $expected) {
    global $fail, $pass;
    if ($actual === $expected) { $pass++; return; }
    $fail++;
    echo "FAIL $label: expected " . var_export($expected, true) . ', got ' . var_export($actual, true) . "\n";
}
// Float comparison with a small tolerance (days and attempts are not always exact in binary)
function near($label, $actual, $expected) {
    global $fail, $pass;
    if ($actual !== null && abs($actual - $expected) < 1e-9) { $pass++; return; }
    $fail++;
    echo "FAIL $label: expected " . var_export($expected, true) . ', got ' . var_export($actual, true) . "\n";
}
// The validation error message for an input, or null when it is valid
function err($input) {
    $r = lumi_goal_check($input);
    return isset($r['error']) ? $r['error'] : null;
}

$now = strtotime('2026-12-05T00:00:00Z'); // 07:00 in Thailand on 5 Dec
// Rates in percent: level 1 is certain, levels 2 and 4 are 50%, levels 3 and 5 are 25%
$rates = array(1 => 100, 2 => 50, 3 => 25, 4 => 50, 5 => 25);

// --- validation
check('valid silver trims title', lumi_goal_check(array('type' => 'silver', 'title' => '  Mock sword  ', 'target' => array('amount' => 5000))),
    array('type' => 'silver', 'title' => 'Mock sword', 'target' => array('amount' => 5000)));
check('unknown type', err(array('type' => 'pet', 'title' => 'x', 'target' => array())), 'unknown goal type');
check('empty title', err(array('type' => 'silver', 'title' => '   ', 'target' => array('amount' => 1))), 'title must be 1 to 80 characters');
check('title 80 ok', err(array('type' => 'silver', 'title' => str_repeat('a', 80), 'target' => array('amount' => 1))), null);
check('title 81 too long', err(array('type' => 'silver', 'title' => str_repeat('a', 81), 'target' => array('amount' => 1))), 'title must be 1 to 80 characters');
check('Thai title counts characters', err(array('type' => 'silver', 'title' => str_repeat('ก', 80), 'target' => array('amount' => 1))), null);
check('title control char refused', err(array('type' => 'silver', 'title' => "bad\x01title", 'target' => array('amount' => 1))), 'title must be 1 to 80 characters');
check('silver amount float refused', err(array('type' => 'silver', 'title' => 'x', 'target' => array('amount' => 5000.0))), 'amount must be a whole number of Silver above 0');
check('silver amount string refused', err(array('type' => 'silver', 'title' => 'x', 'target' => array('amount' => '5000'))), 'amount must be a whole number of Silver above 0');
check('silver amount zero refused', err(array('type' => 'silver', 'title' => 'x', 'target' => array('amount' => 0))), 'amount must be a whole number of Silver above 0');
check('gear unknown job', err(array('type' => 'gear', 'title' => 'x', 'target' => array('job' => 'shaman', 'slot' => 'sword', 'refine' => 5))), 'unknown job');
check('gear unknown slot', err(array('type' => 'gear', 'title' => 'x', 'target' => array('job' => 'kensei', 'slot' => 'legs', 'refine' => 5))), 'unknown gear slot');
check('gear refine 21 refused', err(array('type' => 'gear', 'title' => 'x', 'target' => array('job' => 'kensei', 'slot' => 'sword', 'refine' => 21))), 'refine must be a whole number from 1 to 20');
check('gear refine 0 refused', err(array('type' => 'gear', 'title' => 'x', 'target' => array('job' => 'kensei', 'slot' => 'sword', 'refine' => 0))), 'refine must be a whole number from 1 to 20');
check('gear keeps only known fields', lumi_goal_check(array('type' => 'gear', 'title' => 'x',
    'target' => array('job' => 'kensei', 'slot' => 'sword', 'refine' => 10, 'start' => array('refine' => 1))))['target'],
    array('job' => 'kensei', 'slot' => 'sword', 'refine' => 10));
check('level kind refused', err(array('type' => 'level', 'title' => 'x', 'target' => array('kind' => 'max', 'job' => 'kensei', 'level' => 50))), 'kind must be base or job');
check('level 201 refused', err(array('type' => 'level', 'title' => 'x', 'target' => array('kind' => 'base', 'job' => 'kensei', 'level' => 201))), 'level must be a whole number from 1 to 200');
check('level unknown job', err(array('type' => 'level', 'title' => 'x', 'target' => array('kind' => 'job', 'job' => 'bard', 'level' => 50))), 'unknown job');
check('valid level', lumi_goal_check(array('type' => 'level', 'title' => 'Job 50', 'target' => array('kind' => 'job', 'job' => 'ironfist', 'level' => 50)))['target'],
    array('kind' => 'job', 'job' => 'ironfist', 'level' => 50));
check('checklist empty refused', err(array('type' => 'custom', 'title' => 'x', 'target' => array('items' => array()))), 'a checklist needs 1 to 30 items');
$thirtyOne = array();
for ($i = 0; $i < 31; $i++) { $thirtyOne[] = array('text' => 'item', 'done' => false); }
check('checklist 31 refused', err(array('type' => 'custom', 'title' => 'x', 'target' => array('items' => $thirtyOne))), 'a checklist needs 1 to 30 items');
check('checklist empty item text refused', err(array('type' => 'custom', 'title' => 'x', 'target' => array('items' => array(array('text' => ' ', 'done' => false))))),
    'each item needs text (1 to 120 characters) and done true or false');
check('checklist missing done refused', err(array('type' => 'custom', 'title' => 'x', 'target' => array('items' => array(array('text' => 'Buy scroll'))))),
    'each item needs text (1 to 120 characters) and done true or false');
check('checklist done not bool refused', err(array('type' => 'custom', 'title' => 'x', 'target' => array('items' => array(array('text' => 'Buy', 'done' => 'yes'))))),
    'each item needs text (1 to 120 characters) and done true or false');
check('checklist item 121 chars refused', err(array('type' => 'custom', 'title' => 'x', 'target' => array('items' => array(array('text' => str_repeat('b', 121), 'done' => false))))),
    'each item needs text (1 to 120 characters) and done true or false');
check('valid checklist trims text', lumi_goal_check(array('type' => 'custom', 'title' => 'Prep', 'target' => array('items' => array(
    array('text' => ' Buy scroll ', 'done' => false), array('text' => 'Fill bag', 'done' => true)))))['target'],
    array('items' => array(array('text' => 'Buy scroll', 'done' => false), array('text' => 'Fill bag', 'done' => true))));
check('non-array goal refused', lumi_goal_check('x'), array('error' => 'invalid goal'));
check('silver target missing refused', err(array('type' => 'silver', 'title' => 'x')), 'amount must be a whole number of Silver above 0');

// --- refine rates validation
check('rates valid', lumi_refine_rates_check(array(1 => 100, 2 => 50.5, 20 => 1)), array('rates' => array(1 => 100, 2 => 50.5, 20 => 1)));
check('rates null is unknown (dropped)', lumi_refine_rates_check(array(1 => null, 2 => 40)), array('rates' => array(2 => 40)));
check('rates empty ok', lumi_refine_rates_check(array()), array('rates' => array()));
check('rates level 0 refused', lumi_refine_rates_check(array(0 => 50))['error'], 'levels must be 1 to 20');
check('rates level 21 refused', lumi_refine_rates_check(array(21 => 50))['error'], 'levels must be 1 to 20');
check('rates level "abc" refused', lumi_refine_rates_check(array('abc' => 50))['error'], 'levels must be 1 to 20');
check('rates level "01" refused', lumi_refine_rates_check(array('01' => 50))['error'], 'levels must be 1 to 20');
check('rates percent 0 refused', lumi_refine_rates_check(array(1 => 0))['error'], 'percent must be a number above 0 and up to 100');
check('rates percent 101 refused', lumi_refine_rates_check(array(1 => 101))['error'], 'percent must be a number above 0 and up to 100');
check('rates percent string refused', lumi_refine_rates_check(array(1 => '50'))['error'], 'percent must be a number above 0 and up to 100');
check('rates percent 100 ok', lumi_refine_rates_check(array(1 => 100))['rates'], array(1 => 100));
check('rates non-array refused', lumi_refine_rates_check('x')['error'], 'invalid rates');

// --- row decoding
$row = array('id' => '3', 'type' => 'gear', 'title' => 'Sword 5', 'target' => '{"job":"kensei","slot":"sword","refine":5}',
    'start' => '{"refine":3}', 'created_at' => 'a', 'updated_at' => 'b');
$g = lumi_goal_from_row($row);
check('row id is int', $g['id'], 3);
check('row start decoded', $g['start'], array('refine' => 3));
check('row without start is null', lumi_goal_from_row(array_merge($row, array('start' => null)))['start'], null);

// --- progress
near('silver progress', lumi_silver_progress(10000, 4000), 0.4);
check('silver needed', lumi_silver_needed(10000, 4000), 6000);
check('silver needed never negative', lumi_silver_needed(10000, 12000), 0);
check('silver progress capped at 1', lumi_silver_progress(10000, 12000), 1.0);
near('gear progress halfway', lumi_gear_progress(1, 5, 3), 0.5);
check('gear progress capped', lumi_gear_progress(5, 9, 12), 1.0);
check('gear progress below start is 0', lumi_gear_progress(5, 9, 4), 0.0);
check('gear target equal to start, reached', lumi_gear_progress(5, 5, 5), 1.0);
check('gear target below start, not reached', lumi_gear_progress(7, 5, 4), 0.0);
check('gear target below start, reached', lumi_gear_progress(7, 5, 6), 1.0);
check('level progress', lumi_level_progress(50, 200), 0.25);
check('level progress capped', lumi_level_progress(250, 200), 1.0);
check('checklist progress', lumi_checklist_progress(array(array('text' => 'a', 'done' => true), array('text' => 'b', 'done' => false),
    array('text' => 'c', 'done' => false), array('text' => 'd', 'done' => false))), 0.25);
check('checklist all done', lumi_checklist_progress(array(array('text' => 'a', 'done' => true), array('text' => 'b', 'done' => true))), 1.0);
$snapK = array('baseLevel' => 120, 'jobLevel' => 60, 'silver' => 4000, 'wornGear' => array(
    array('slot' => 'sword', 'refine' => 3), array('slot' => 'shield')));
check('worn refine', lumi_worn_refine($snapK, 'sword'), 3);
check('worn refine missing is 0', lumi_worn_refine($snapK, 'shield'), 0);
check('worn refine empty slot is 0', lumi_worn_refine($snapK, 'armor'), 0);
check('worn refine no snapshot is 0', lumi_worn_refine(null, 'sword'), 0);

// --- refine attempts and cost
$a = lumi_refine_attempts(0, 2, $rates);
near('attempts best', $a['attempts']['best'], 2);
near('attempts expected 1/p', $a['attempts']['expected'], 3.0);  // 1/1 + 1/0.5
near('attempts worst 90th pct', $a['attempts']['worst'], 5);     // 1 + ceil(ln 0.1 / ln 0.5) = 1 + 4
$a = lumi_refine_attempts(1, 3, $rates);
near('attempts expected two levels', $a['attempts']['expected'], 6.0);  // 2 + 4
near('attempts worst 25% level', $a['attempts']['worst'], 13);          // 4 + ceil(ln 0.1 / ln 0.75) = 4 + 9
// p = 100%: one try, for best, expected and worst
check('p 100 level is one try', lumi_refine_attempts(3, 4, array(4 => 100))['attempts'], array('best' => 1, 'expected' => 1.0, 'worst' => 1));
check('attempts none when already there', lumi_refine_attempts(2, 2, array())['attempts'], array('best' => 0, 'expected' => 0.0, 'worst' => 0));
check('missing rate -> no_rates', lumi_refine_attempts(0, 6, $rates)['reason'], 'no_rates');
check('rate 0 -> no_rates', lumi_refine_attempts(0, 1, array(1 => 0))['reason'], 'no_rates');

$c = lumi_refine_cost(0, 2, $rates, 2000);
near('cost best', $c['silver']['best'], 4000);
near('cost expected', $c['silver']['expected'], 6000);
near('cost worst', $c['silver']['worst'], 10000);
check('cost no_refine_cost', lumi_refine_cost(0, 2, $rates, null), array('silver' => null, 'reason' => 'no_refine_cost'));
check('cost no_rates wins over no refine figure', lumi_refine_cost(0, 6, $rates, null)['reason'], 'no_rates');
check('cost zero when already there', lumi_refine_cost(2, 2, array(), null)['silver'], array('best' => 0.0, 'expected' => 0.0, 'worst' => 0.0));

// --- refine per attempt from saved days
$days = array(
    array('byKind' => array(array('how' => 'refine', 'silver' => -25000, 'count' => 10), array('how' => 'repair', 'silver' => 5000, 'count' => 2))),
    array('byKind' => array(array('how' => 'refine', 'silver' => 15000, 'count' => 5))),
    array('byKind' => array()),
);
check('refine per attempt (magnitudes, rounded)', lumi_refine_per_attempt($days), 2667);
check('refine per attempt none saved', lumi_refine_per_attempt(array(array('byKind' => array(array('how' => 'repair', 'silver' => 100, 'count' => 1))))), null);
check('refine per attempt no days', lumi_refine_per_attempt(array()), null);

// --- median and daily farm
check('median odd', lumi_median(array(3, 1, 2)), 2.0);
check('median even', lumi_median(array(4, 1, 3, 2)), 2.5);
check('median empty', lumi_median(array()), null);
$farmRows = array();
foreach (array(100, 200, 300, 400, 500, 600, 700, 800) as $f) { $farmRows[] = array('farm' => $f); }
check('daily farm uses last 7 rows', lumi_daily_farm($farmRows), array('value' => 500.0, 'reason' => null));
check('daily farm needs 3 values', lumi_daily_farm(array(array('farm' => 100), array('farm' => 200), array('farm' => null))),
    array('value' => null, 'reason' => 'no_farm_history'));
check('daily farm skips nulls', lumi_daily_farm(array(array('farm' => null), array('farm' => 100), array('farm' => null),
    array('farm' => 300), array('farm' => 500))), array('value' => 300.0, 'reason' => null));
check('daily farm median must be above 0', lumi_daily_farm(array(array('farm' => -100), array('farm' => 0), array('farm' => 50))),
    array('value' => null, 'reason' => 'no_farm_history'));
check('daily farm no days', lumi_daily_farm(array()), array('value' => null, 'reason' => 'no_farm_history'));

// --- days and date
near('days 6000 at 1000', lumi_days_for(6000, 1000), 6.0);
near('days round up to 0.1', lumi_days_for(6001, 1000), 6.1);
check('days zero silver', lumi_days_for(0, 1000), 0.0);
check('thai date 3 days on', lumi_thai_date_after($now, 3), '2026-12-08');
check('thai date uses Bangkok day', lumi_thai_date_after(strtotime('2026-12-05T18:00:00Z'), 0), '2026-12-06');

// --- estimate
check('estimate no silver', lumi_goal_estimate(null, 'no_rates', 500.0, null, $now),
    array('silver' => null, 'days' => null, 'eta' => null, 'reason' => 'no_rates'));
$e = lumi_goal_estimate(array('best' => 2000.0, 'expected' => 3000.0, 'worst' => 4000.0), null, null, 'no_farm_history', $now);
check('estimate no farm keeps silver', $e['silver'], array('best' => 2000, 'expected' => 3000, 'worst' => 4000));
check('estimate no farm reason', $e['reason'], 'no_farm_history');
check('estimate no farm no days', $e['days'], null);
$e = lumi_goal_estimate(array('best' => 2000.0, 'expected' => 3000.0, 'worst' => 4000.0), null, 1000.0, null, $now);
near('estimate best days', $e['days']['best'], 2.0);
near('estimate expected days', $e['days']['expected'], 3.0);
near('estimate worst days', $e['days']['worst'], 4.0);
check('estimate eta from expected', $e['eta'], '2026-12-08');
check('estimate reason null when known', $e['reason'], null);

// --- goal views (one context shared by the cases below)
$ctx = array(
    'snapshots' => array('kensei' => $snapK, 'ironfist' => null),
    'silverNow' => 4000,
    'rates' => $rates,
    'perAttempt' => 1000,
    'dailyFarm' => 500.0,
    'farmReason' => null,
    'now' => $now,
);
$base = array('id' => 1, 'start' => null, 'createdAt' => 'a', 'updatedAt' => 'b');

$v = lumi_goal_view(array_merge($base, array('type' => 'silver', 'title' => 'Silver', 'target' => array('amount' => 10000))), $ctx);
near('silver view progress', $v['progress'], 0.4);
check('silver view no reason', $v['progressReason'], null);
near('silver view needed days', $v['estimate']['days']['expected'], 12.0);
check('silver view eta', $v['estimate']['eta'], '2026-12-17');
check('silver view silver triple', $v['estimate']['silver'], array('best' => 6000, 'expected' => 6000, 'worst' => 6000));

$noSilver = $ctx;
$noSilver['silverNow'] = null;
$v = lumi_goal_view(array_merge($base, array('type' => 'silver', 'title' => 'Silver', 'target' => array('amount' => 10000))), $noSilver);
check('silver no snapshot progress null', $v['progress'], null);
check('silver no snapshot reason', $v['progressReason'], 'no_snapshot');
check('silver no snapshot estimate reason', $v['estimate']['reason'], 'no_snapshot');

$v = lumi_goal_view(array_merge($base, array('type' => 'gear', 'title' => 'Sword 5', 'start' => array('refine' => 3),
    'target' => array('job' => 'kensei', 'slot' => 'sword', 'refine' => 5))), $ctx);
check('gear view progress at start', $v['progress'], 0.0);
near('gear view cost best days', $v['estimate']['days']['best'], 4.0);
near('gear view cost expected days', $v['estimate']['days']['expected'], 12.0);
near('gear view cost worst days', $v['estimate']['days']['worst'], 26.0);
check('gear view silver expected', $v['estimate']['silver']['expected'], 6000);
check('gear view eta', $v['estimate']['eta'], '2026-12-17');

$v = lumi_goal_view(array_merge($base, array('type' => 'gear', 'title' => 'Sword 5', 'start' => array('refine' => 1),
    'target' => array('job' => 'kensei', 'slot' => 'sword', 'refine' => 5))), $ctx);
check('gear view halfway from start 1', $v['progress'], 0.5);

$v = lumi_goal_view(array_merge($base, array('type' => 'gear', 'title' => 'Sword 3', 'start' => array('refine' => 1),
    'target' => array('job' => 'kensei', 'slot' => 'sword', 'refine' => 3))), $ctx);
check('gear view reached target', $v['progress'], 1.0);
check('gear view nothing left to pay', $v['estimate']['silver']['expected'], 0);
check('gear view zero days', $v['estimate']['days']['expected'], 0.0);

$v = lumi_goal_view(array_merge($base, array('type' => 'gear', 'title' => 'Ring', 'start' => array('refine' => 0),
    'target' => array('job' => 'ironfist', 'slot' => 'sword', 'refine' => 5))), $ctx);
check('gear view no snapshot progress', $v['progress'], null);
check('gear view no snapshot reason', $v['progressReason'], 'no_snapshot');

$noRates = $ctx;
$noRates['rates'] = array(4 => 50);
$v = lumi_goal_view(array_merge($base, array('type' => 'gear', 'title' => 'Sword 5', 'start' => array('refine' => 3),
    'target' => array('job' => 'kensei', 'slot' => 'sword', 'refine' => 5))), $noRates);
check('gear view missing rate reason', $v['estimate']['reason'], 'no_rates');
check('gear view missing rate silver null', $v['estimate']['silver'], null);

$noCost = $ctx;
$noCost['perAttempt'] = null;
$v = lumi_goal_view(array_merge($base, array('type' => 'gear', 'title' => 'Sword 5', 'start' => array('refine' => 3),
    'target' => array('job' => 'kensei', 'slot' => 'sword', 'refine' => 5))), $noCost);
check('gear view no refine cost reason', $v['estimate']['reason'], 'no_refine_cost');

$noFarm = $ctx;
$noFarm['dailyFarm'] = null;
$noFarm['farmReason'] = 'no_farm_history';
$v = lumi_goal_view(array_merge($base, array('type' => 'gear', 'title' => 'Sword 5', 'start' => array('refine' => 3),
    'target' => array('job' => 'kensei', 'slot' => 'sword', 'refine' => 5))), $noFarm);
check('gear view no farm keeps cost', $v['estimate']['silver']['expected'], 6000);
check('gear view no farm reason', $v['estimate']['reason'], 'no_farm_history');

$v = lumi_goal_view(array_merge($base, array('type' => 'level', 'title' => 'Base 150', 'target' => array('kind' => 'base', 'job' => 'kensei', 'level' => 150))), $ctx);
near('level view base progress', $v['progress'], 0.8);
check('level view no estimate', $v['estimate'], null);
$v = lumi_goal_view(array_merge($base, array('type' => 'level', 'title' => 'Job 60', 'target' => array('kind' => 'job', 'job' => 'kensei', 'level' => 60))), $ctx);
check('level view job progress', $v['progress'], 1.0);
$v = lumi_goal_view(array_merge($base, array('type' => 'level', 'title' => 'Job 60', 'target' => array('kind' => 'job', 'job' => 'ironfist', 'level' => 60))), $ctx);
check('level view no snapshot', array($v['progress'], $v['progressReason']), array(null, 'no_snapshot'));

$v = lumi_goal_view(array_merge($base, array('type' => 'custom', 'title' => 'Prep', 'target' => array('items' => array(
    array('text' => 'Buy scroll', 'done' => true), array('text' => 'Fill bag', 'done' => false))))), $ctx);
check('custom view progress', $v['progress'], 0.5);
check('custom view no estimate', $v['estimate'], null);

echo "$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
