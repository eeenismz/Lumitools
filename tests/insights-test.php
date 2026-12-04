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

echo "$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
