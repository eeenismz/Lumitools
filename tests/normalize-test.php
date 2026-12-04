<?php
// CLI test for the explorer -> CharacterSnapshot mapping. Run: php tests/normalize-test.php
// Uses the fictional fixture in tests/fixtures/ only.
require __DIR__ . '/../public/api/lib/normalize.php';

$fail = 0;
$pass = 0;
function check($label, $actual, $expected) {
    global $fail, $pass;
    if ($actual === $expected) { $pass++; return; }
    $fail++;
    echo "FAIL $label: expected " . var_export($expected, true) . ', got ' . var_export($actual, true) . "\n";
}

// Tier from the Roman numeral
check('tier V with refine prefix', lumi_gear_tier('+5 V Cestus'), 5);
check('tier IV', lumi_gear_tier('IV Explorer Glasses'), 4);
check('tier VIII', lumi_gear_tier('VIII Mock Blade'), 8);
check('no numeral', lumi_gear_tier('Hide Bracer'), null);
check('word starting with V is not a tier', lumi_gear_tier('Victory Boots'), null);
check('numeral alone', lumi_gear_tier('V'), null);

$raw = json_decode(file_get_contents(__DIR__ . '/fixtures/explorer-character.json'), true);
$s = lumi_normalize_character($raw, '2026-12-04T00:00:00Z');

check('name', $s['name'], 'MockHero');
check('job from classId', $s['job'], 'ironfist');
check('baseLevel from level', $s['baseLevel'], 92);
check('jobLevel', $s['jobLevel'], 40);
check('online', $s['online'], true);
check('area is null', $s['area'], null);
check('silver', $s['silver'], 98500);
check('takenAt', $s['takenAt'], '2026-12-04T00:00:00Z');
check('worn count', count($s['wornGear']), 2);
check('inventory count', count($s['inventoryGear']), 2);
check('worn location', $s['wornGear'][0]['location'], 'worn');
check('refine kept', $s['wornGear'][0]['refine'], 5);
check('refine missing -> 0', $s['wornGear'][1]['refine'], 0);
check('bag piece location', $s['inventoryGear'][0]['location'], 'bag');
check('bag piece not worn', $s['inventoryGear'][0]['worn'], false);
check('storage piece location', $s['inventoryGear'][1]['location'], 'storage');
check('items mapped', $s['items'][1], array('id' => 'mock_ore', 'name' => 'Mock Ore', 'qty' => 22, 'location' => 'storage'));
// Empty bonuses must stay a JSON object, not a list
check('empty bonuses encode as {}', json_encode($s['wornGear'][1]['bonuses']), '{}');
check('bonuses kept', json_encode($s['wornGear'][0]['bonuses']), '{"atk":35,"str":20}');

// Two worn rings that both report accessory1 end up in accessory1 and accessory2
$rings = lumi_normalize_character(array('classId' => 'kensei', 'bag' => array('gear' => array(
    array('name' => 'V Mock Ring', 'serial' => 'AAAA-0002-0001', 'slot' => 'accessory1', 'worn' => true),
    array('name' => 'V Mock Ring', 'serial' => 'AAAA-0002-0002', 'slot' => 'accessory1', 'worn' => true),
))), 't');
check('first ring stays accessory1', $rings['wornGear'][0]['slot'], 'accessory1');
check('second ring moves to accessory2', $rings['wornGear'][1]['slot'], 'accessory2');

// Missing sections must not crash
$empty = lumi_normalize_character(array('name' => 'X', 'classId' => 'kensei'), 't');
check('empty character worn', $empty['wornGear'], array());

echo "$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
