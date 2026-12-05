<?php
// CLI test for the gear-info and Silver shaping functions. Run: php tests/insights-test.php
// Fictional data only.
require __DIR__ . '/../public/api/lib/insights.php';

$fail = 0;
$pass = 0;
function check($label, $actual, $expected) {
    global $fail, $pass;
    if ($actual === $expected) { $pass++; return; }
    $fail++;
    echo "FAIL $label: expected " . var_export($expected, true) . ', got ' . var_export($actual, true) . "\n";
}

// --- gear info
$find = array(
    'holding' => array(
        'bag' => array('items' => array(), 'gear' => array(array('name' => 'V Mock Cap', 'serial' => 'AAAA-0003-0001', 'worn' => true))),
        'storage' => array('items' => array(), 'gear' => array()),
    ),
    'leftTheBag' => array(array('at' => '2026-12-01T00:00:00Z', 'how' => 'sold', 'nested' => array(1, 2))),
    'summary' => 'Still held: 1 matching line(s).',
);
$trace = array('receipts' => array(
    array('at' => '2026-11-20T02:15:52Z', 'meaning' => 'gear market', 'from' => 'SellerA', 'to' => 'MockHero', 'amount' => 2220, 'fee' => 333),
));
$g = lumi_gear_info($find, $trace);
check('worn piece -> where worn', $g['where'], 'worn');
check('history price from amount', $g['history'][0]['silver'], 2220);
check('history how', $g['history'][0]['how'], 'gear market');
check('left drops nested fields', $g['left'][0], array('at' => '2026-12-01T00:00:00Z', 'how' => 'sold'));
$find['holding']['bag']['gear'] = array();
$find['holding']['storage']['gear'] = array(array('serial' => 'AAAA-0003-0001'));
check('storage piece', lumi_gear_info($find, array())['where'], 'storage');
$find['holding']['storage']['gear'] = array();
check('not held -> null', lumi_gear_info($find, array())['where'], null);

// --- silver window
$w = array(
    'since' => '2026-12-03T12:00:00Z',
    'silverNow' => 100000,
    'paidToGame' => array('total' => 30000, 'byKind' => array(
        array('how' => 'repair', 'silver' => 5000, 'count' => 2),
        array('how' => 'refine', 'silver' => 25000, 'count' => 10),
    )),
    'betweenPlayers' => array('sent' => 1000, 'received' => 4000, 'receipts' => array(
        array('at' => 'x', 'meaning' => 'item market', 'direction' => 'out', 'silver' => -63, 'to' => 'BuyerB', 'from' => 'MockHero', 'item' => 'Mock Scroll', 'quantity' => 3),
    )),
);
$s = lumi_silver_window($w, 24, array('at' => '2026-12-03T12:30:00Z', 'silver' => 90000));
check('biggest kind first', $s['byKind'][0]['how'], 'refine');
check('refine per attempt', $s['refinePerAttempt'], 2500);
check('net', $s['net'], 10000);
// farm = 10000 + 30000 + 1000 - 4000
check('farm', $s['farm'], 37000);
check('receipt who = receiver when we paid', $s['receipts'][0]['who'], 'BuyerB');
$late = lumi_silver_window($w, 24, array('at' => '2026-12-03T15:00:00Z', 'silver' => 90000));
check('start point too late -> no net', $late['net'], null);
check('no start point -> no farm', lumi_silver_window($w, 24)['farm'], null);
check('no refine -> null per attempt', lumi_silver_window(array('paidToGame' => array('byKind' => array())), 72)['refinePerAttempt'], null);

// --- silver days
$rows = array(
    array('day' => '2026-12-01', 'silver_end' => 50000, 'paid' => 10000, 'by_kind' => '[]', 'sent' => 0, 'received' => 2000),
    array('day' => '2026-12-02', 'silver_end' => 60000, 'paid' => 20000, 'by_kind' => '[]', 'sent' => 500, 'received' => 1000),
    array('day' => '2026-12-04', 'silver_end' => 61000, 'paid' => 0, 'by_kind' => '[]', 'sent' => 0, 'received' => 0),
);
$d = lumi_silver_days($rows);
check('first day has no farm', $d[0]['farm'], null);
// 60000 - 50000 + 20000 + 500 - 1000
check('second day farm', $d[1]['farm'], 29500);
check('gap day -> no farm', $d[2]['farm'], null);

// --- silver hourly (now = 2026-12-05 10:30 Thailand time)
$now = strtotime('2026-12-05T03:30:00Z');
$points = array(
    array('at' => '2026-12-04T16:59:00Z', 'silver' => 999), // 23:59 the day before: ignored
    array('at' => '2026-12-04T17:00:00Z', 'silver' => 90),  // 00:00 exactly: hour 0
    array('at' => '2026-12-04T17:50:00Z', 'silver' => 120), // later in hour 0: wins
    array('at' => '2026-12-04T19:05:00Z', 'silver' => 200), // 02:05
    array('at' => '2026-12-05T03:20:00Z', 'silver' => 300), // 10:20, current hour
    array('at' => '2026-12-05T04:10:00Z', 'silver' => 400), // 11:10, after now: ignored
);
$h = lumi_silver_hourly($points, $now);
check('hourly 24 entries', count($h), 24);
check('hourly hour numbering', $h[23]['hour'], 23);
check('hourly last point in hour wins', $h[0]['silver'], 120);
check('hourly gap is null', $h[1]['silver'], null);
check('hourly later hour', $h[2]['silver'], 200);
check('hourly current hour', $h[10]['silver'], 300);
check('hourly future hours null', $h[11]['silver'], null);
check('hourly no points -> all null', lumi_silver_hourly(array(), $now)[10]['silver'], null);

// --- silver leaks (fictional kinds and amounts)
$days = array(
    array('day' => '2026-12-01', 'byKind' => array(array('how' => 'repair', 'silver' => 4000, 'count' => 2), array('how' => 'refine', 'silver' => 2000, 'count' => 4))),
    array('day' => '2026-12-02', 'byKind' => array(array('how' => 'repair', 'silver' => 6000, 'count' => 3), array('how' => 'npc_buy', 'silver' => 15000, 'count' => 5))),
    array('day' => '2026-12-03', 'byKind' => array(array('how' => 'repair', 'silver' => 5000, 'count' => 2), array('how' => 'refine', 'silver' => 1000, 'count' => 2))),
);
$byKind24h = array(
    array('how' => 'repair', 'silver' => 24800, 'count' => 9),  // avg 5000: 4.96 -> 5.0x, flagged
    array('how' => 'refine', 'silver' => 3000, 'count' => 3),   // avg 1000 but under 5000: not flagged
    array('how' => 'mail', 'silver' => 6000, 'count' => 2),     // never seen before: flagged, ratio null
    array('how' => 'npc_buy', 'silver' => 10000, 'count' => 2), // avg 5000: exactly 2x, not flagged
    array('how' => 'shop', 'silver' => 4000, 'count' => 4),     // no history but under 5000: not flagged
);
$leaks = lumi_silver_leaks($byKind24h, $days);
check('leaks flagged count', count($leaks), 2);
check('leaks no usual spend first', $leaks[0], array('how' => 'mail', 'silver' => 6000, 'average' => 0, 'ratio' => null));
check('leaks repair ratio', $leaks[1], array('how' => 'repair', 'silver' => 24800, 'average' => 5000, 'ratio' => 5.0));
check('leaks need 3 days', lumi_silver_leaks($byKind24h, array_slice($days, 0, 2)), array());
$long = array(array('day' => 'old', 'byKind' => array(array('how' => 'repair', 'silver' => 70000, 'count' => 9))));
for ($i = 0; $i < 7; $i++) {
    $long[] = array('day' => 'd' . $i, 'byKind' => array(array('how' => 'repair', 'silver' => 5000, 'count' => 1)));
}
check('leaks use last 7 days only', lumi_silver_leaks(array(array('how' => 'repair', 'silver' => 24800, 'count' => 9)), $long)[0]['average'], 5000);
// refine: 15000 vs average 1000 = 15.0x, so it sorts above repair (5.0x), below the null-ratio mail
$sorted = lumi_silver_leaks(array(
    array('how' => 'repair', 'silver' => 24800, 'count' => 9),
    array('how' => 'refine', 'silver' => 15000, 'count' => 10),
    array('how' => 'mail', 'silver' => 6000, 'count' => 2),
), $days);
check('leaks sorted by ratio desc', array_column($sorted, 'how'), array('mail', 'refine', 'repair'));

// --- QA edge cases: hourly and leaks
$h2 = lumi_silver_hourly(array(array('at' => '2026-12-04T17:00:00Z', 'silver' => 5), array('at' => 'garbage', 'silver' => 9), array('silver' => 9)), strtotime('2026-12-04T17:00:00Z'));
check('hourly just after Thai midnight: hour 0 only', array($h2[0]['silver'], $h2[1]['silver']), array(5, null));
$h3 = lumi_silver_hourly(array(array('at' => '2026-12-05T16:59:59Z', 'silver' => 7)), strtotime('2026-12-05T16:59:59Z'));
check('hourly 23:59:59 Thai lands in hour 23', $h3[23]['silver'], 7);
$h4 = lumi_silver_hourly(array(array('at' => '2026-12-05T17:00:00Z', 'silver' => 7)), strtotime('2026-12-05T16:59:59Z'));
check('hourly next Thai day point ignored', $h4[23]['silver'], null);
$h5 = lumi_silver_hourly(array(array('at' => '2026-12-04T17:10:00Z', 'silver' => 1), array('at' => '2026-12-04T17:10:00Z', 'silver' => 2)), strtotime('2026-12-04T18:00:00Z'));
check('hourly same timestamp: later row wins', $h5[0]['silver'], 2);
$d3 = array_slice($days, 0, 3);
check('leaks exactly 5000 and over 2x avg flagged', count(lumi_silver_leaks(array(array('how' => 'mail', 'silver' => 5000, 'count' => 1)), $d3)), 1);
check('leaks 4999 not flagged', lumi_silver_leaks(array(array('how' => 'mail', 'silver' => 4999, 'count' => 1)), $d3), array());
check('leaks empty 24h list', lumi_silver_leaks(array(), $d3), array());
check('leaks non-array days', lumi_silver_leaks(array(array('how' => 'mail', 'silver' => 9000)), null), array());
check('leaks negative silver uses magnitude', lumi_silver_leaks(array(array('how' => 'mail', 'silver' => -6000, 'count' => 1)), $d3)[0]['silver'], 6000);

echo "$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
