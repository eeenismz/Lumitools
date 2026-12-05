<?php
// CLI test for the Discord Digest matching, validation and item view. Run: php tests/digest-test.php
// Fictional data only (made-up items and made-up build names).
require __DIR__ . '/../public/api/lib/digest.php';

$fail = 0;
$pass = 0;
function check($label, $actual, $expected) {
    global $fail, $pass;
    if ($actual === $expected) { $pass++; return; }
    $fail++;
    echo "FAIL $label: expected " . var_export($expected, true) . ', got ' . var_export($actual, true) . "\n";
}
// The validation error for a POST body (one item list), or null when it is valid
function err($items) {
    global $now;
    $r = lumi_digest_check(array('items' => $items), $now);
    return isset($r['error']) ? $r['error'] : null;
}
// A valid item with the given fields replaced
function item($over = array()) {
    return array_merge(array(
        'id' => 'mock-kensei-001',
        'channel' => 'kensei',
        'author' => 'Mock Scout',
        'postedAt' => '2026-12-04T09:15:00Z',
        'summary' => array('Oboro Ranbu now hits twice.'),
        'link' => 'https://discord.com/channels/111/222/333',
        'tags' => array('skill'),
    ), $over);
}

$now = strtotime('2026-12-05T00:00:00Z');

// Fictional build templates, shaped like the seeded ones (the stored JSON, decoded as arrays)
$kTpl = array(
    'job' => 'kensei',
    'skills' => array(array('name' => 'Oboro Ranbu', 'level' => 10), array('name' => 'Mock Blade Dance', 'level' => 10)),
    'carriedPassives' => array('Fatal Sense', 'Close-Combat Mastery'),
    'weaponTypes' => array('Katana'),
    'setRequirement' => array('set' => 'Mock Set', 'pieces' => 6, 'slots' => array('armor')),
    'statWeights' => array('str' => 3, 'agi' => 2),
    'avoidStats' => array(),
    'targetStats' => array('dex' => 66),
);
$iTpl = array(
    'job' => 'ironfist',
    'skills' => array(array('name' => 'Hanuman Leap', 'level' => 10)),
    'carriedPassives' => array('Vigor', 'Meditation'),
    'weaponTypes' => array('Cestus'),
    'setRequirement' => array('set' => 'Mock Set', 'pieces' => 6, 'slots' => array('armor')),
    'statWeights' => array('vit' => 3),
    'avoidStats' => array('agi'),
    'targetStats' => array(),
);

// --- matching: guards (invalid UTF-8 name, combining marks count as word characters)
check('match: invalid UTF-8 template name matches nothing',
    @lumi_digest_match(item(array('summary' => array('x is up.'))), array('job' => 'kensei', 'weaponTypes' => array("\xff"))), array());
check('match: Thai tone mark is part of the word',
    lumi_digest_match(item(array('summary' => array('ไก่ ตัวใหม่'))), array('job' => 'kensei', 'weaponTypes' => array('ไก'))), array());
check('match: accent mark is part of the word',
    lumi_digest_match(item(array('summary' => array("Vigo\u{0301}r up"))), array('job' => 'kensei', 'carriedPassives' => array('Vigo'))), array());

// --- matching: names and spelling
check('skill matches, case ignored, template spelling kept',
    lumi_digest_match(item(array('summary' => array('oboro RANBU now hits twice.'))), $kTpl), array('Oboro Ranbu'));
check('carried passive matches',
    lumi_digest_match(item(array('summary' => array('Fatal Sense procs more often.'))), $kTpl), array('Fatal Sense'));
check('hyphenated name matches',
    lumi_digest_match(item(array('summary' => array('Close-Combat Mastery buffed.'))), $kTpl), array('Close-Combat Mastery'));
check('multi-word name with extra spaces',
    lumi_digest_match(item(array('summary' => array('Fatal    Sense now stacks.'))), $kTpl), array('Fatal Sense'));
check('set name matches',
    lumi_digest_match(item(array('summary' => array('Mock Set gets a new piece.'))), $kTpl), array('Mock Set'));
check('weapon type matches',
    lumi_digest_match(item(array('summary' => array('Katana damage is up.'))), $kTpl), array('Katana'));
check('no match gives empty list',
    lumi_digest_match(item(array('summary' => array('Nothing about builds here.'))), $kTpl), array());

// --- matching: whole words only
check('partial word does not match (Vigorous vs Vigor)',
    lumi_digest_match(item(array('channel' => 'ironfist', 'summary' => array('Vigorous stance is back.'))), $iTpl), array());
check('whole word matches (Vigor)',
    lumi_digest_match(item(array('channel' => 'ironfist', 'summary' => array('Vigor is back.'))), $iTpl), array('Vigor'));
check('word glued to a digit does not match',
    lumi_digest_match(item(array('channel' => 'ironfist', 'summary' => array('Vigor2 is back.'))), $iTpl), array());
check('Thai word inside a longer Thai word does not match',
    lumi_digest_match(item(array('summary' => array('ดาบใหม่มาแล้ว'))), array('job' => 'kensei', 'weaponTypes' => array('ดาบ'))), array());
check('Thai word as its own word matches',
    lumi_digest_match(item(array('summary' => array('ฝึก ดาบ วันนี้'))), array('job' => 'kensei', 'weaponTypes' => array('ดาบ'))), array('ดาบ'));
check('name split across summary lines still matches (joined text)',
    lumi_digest_match(item(array('summary' => array('Fatal', 'Sense is new.'))), $kTpl), array('Fatal Sense'));

// --- matching: dedupe and order
check('repeated name listed once',
    lumi_digest_match(item(array('summary' => array('Katana, katana, KATANA.'))), $kTpl), array('Katana'));
check('order follows the template (skills, passives, weapon, set)',
    lumi_digest_match(item(array('summary' => array('Katana, Mock Set, Fatal Sense and Oboro Ranbu.'))), $kTpl),
    array('Oboro Ranbu', 'Fatal Sense', 'Katana', 'Mock Set'));

// --- matching: stat keys only with the stat tag
check('stat key ignored without stat tag',
    lumi_digest_match(item(array('summary' => array('str is better now.'), 'tags' => array('patch'))), $kTpl), array());
check('stat key matches with stat tag',
    lumi_digest_match(item(array('summary' => array('str is better now.'), 'tags' => array('stat'))), $kTpl), array('str'));
check('stat key from targetStats counts with stat tag',
    lumi_digest_match(item(array('summary' => array('dex cap raised.'), 'tags' => array('stat'))), $kTpl), array('dex'));
check('avoidStats list entry counts with stat tag',
    lumi_digest_match(item(array('channel' => 'ironfist', 'summary' => array('agi penalty reduced.'), 'tags' => array('stat'))), $iTpl),
    array('agi'));
check('stat word inside a longer word does not match',
    lumi_digest_match(item(array('summary' => array('strength rises.'), 'tags' => array('stat'))), $kTpl), array());

// --- matching: other job's template is ignored
check('kensei item against ironfist template matches nothing',
    lumi_digest_match(item(array('summary' => array('Hanuman Leap and Vigor.'))), $iTpl), array());
check('ironfist item against kensei template matches nothing',
    lumi_digest_match(item(array('channel' => 'ironfist', 'summary' => array('Oboro Ranbu and Katana.'))), $kTpl), array());
check('no template gives empty list', lumi_digest_match(item(), null), array());
check('kensei item matches its own template only',
    lumi_digest_match(item(array('summary' => array('Vigor and Hanuman Leap.'))), $kTpl), array());

// --- matching: regex special characters, Unicode case and bad bytes in template names (QA)
$specTpl = function ($name) { return array('job' => 'kensei', 'weaponTypes' => array($name)); };
check('regex specials in a name are literal (a.b*)',
    lumi_digest_match(item(array('summary' => array('a.b* is up.'))), $specTpl('a.b*')), array('a.b*'));
check('regex specials do not act as a pattern (a.b* vs axbbb)',
    lumi_digest_match(item(array('summary' => array('axbbb is up.'))), $specTpl('a.b*')), array());
check('plus signs in a name are literal (c++)',
    lumi_digest_match(item(array('summary' => array('c++ is up.'))), $specTpl('c++')), array('c++'));
check('slash and brackets in a name do not break the pattern',
    lumi_digest_match(item(array('summary' => array('the [a/b] set.'))), $specTpl('[a/b]')), array('[a/b]'));
check('Unicode case is ignored (E acute)',
    lumi_digest_match(item(array('summary' => array("\u{00C9}CLAIR is up."))), $specTpl("\u{00E9}clair")), array("\u{00E9}clair"));
check('non-string template names are skipped',
    lumi_digest_match(item(array('summary' => array('x is up.'))), array('job' => 'kensei', 'weaponTypes' => array(5, null, array('x')))), array());
check('hostile summary text is matched as plain text only',
    lumi_digest_match(item(array('summary' => array('<img src=x onerror=alert(1)> Katana'))), $kTpl), array('Katana'));

// --- validation: valid body
$ok = lumi_digest_check(array('items' => array(item(), item(array('id' => 'mock-ironfist-002', 'channel' => 'ironfist',
    'postedAt' => '2026-12-05T06:00:00.250Z', 'summary' => array('One', 'Two', 'Three'), 'tags' => array('gear', 'gear', 'patch'))))), $now);
check('valid body has no error', isset($ok['error']), false);
check('valid body keeps item count', count($ok['items']), 2);
check('postedAt is stored in the canonical form (fraction dropped)', $ok['items'][1]['postedAt'], '2026-12-05T06:00:00Z');
check('duplicate tags are removed', $ok['items'][1]['tags'], array('gear', 'patch'));
check('item rebuilt from known fields only', array_keys($ok['items'][0]),
    array('id', 'channel', 'author', 'postedAt', 'summary', 'link', 'tags'));
check('empty tags list is valid', err(array(item(array('tags' => array())))), null);
check('50 items is the maximum', err(array_fill(0, 50, item())), null);

// --- validation: item count
check('no items', lumi_digest_check(array('items' => array()), $now)['error'], 'items must be a list of 1 to 50 items');
check('51 items', err(array_fill(0, 51, item())), 'items must be a list of 1 to 50 items');
check('items not a list', lumi_digest_check(array('items' => array('a' => item())), $now)['error'], 'items must be a list of 1 to 50 items');
check('body without items', lumi_digest_check(array('x' => 1), $now)['error'], 'items must be a list of 1 to 50 items');

// --- validation: every item is checked, and the message names the index and field
check('bad second item is reported, not the first valid one',
    err(array(item(), item(array('id' => 'bad id')))), 'items[1].id must be 1 to 64 letters, digits, _ or -');
check('id with a space refused', err(array(item(array('id' => 'a b')))), 'items[0].id must be 1 to 64 letters, digits, _ or -');
check('id 65 characters refused', err(array(item(array('id' => str_repeat('a', 65))))), 'items[0].id must be 1 to 64 letters, digits, _ or -');
check('id 64 characters ok', err(array(item(array('id' => str_repeat('a', 64))))), null);
check('channel refused', err(array(item(), item(array('channel' => 'general')))), 'items[1].channel must be kensei or ironfist');
check('author 41 characters refused', err(array(item(array('author' => str_repeat('a', 41))))),
    'items[0].author must be 1 to 40 characters with no control characters');
check('author 40 characters ok', err(array(item(array('author' => str_repeat('a', 40))))), null);
check('author with a tab refused', err(array(item(array('author' => "Mock\tScout")))),
    'items[0].author must be 1 to 40 characters with no control characters');
check('author empty refused', err(array(item(array('author' => '')))), 'items[0].author must be 1 to 40 characters with no control characters');
check('postedAt without Z refused', err(array(item(array('postedAt' => '2026-12-04T09:15:00')))),
    'items[0].postedAt must be a UTC time like 2026-12-05T08:30:00Z');
check('postedAt with offset refused', err(array(item(array('postedAt' => '2026-12-04T16:15:00+07:00')))),
    'items[0].postedAt must be a UTC time like 2026-12-05T08:30:00Z');
check('postedAt impossible date refused', err(array(item(array('postedAt' => '2026-02-30T09:15:00Z')))),
    'items[0].postedAt must be a UTC time like 2026-12-05T08:30:00Z');
check('postedAt hour 24 refused', err(array(item(array('postedAt' => '2026-12-04T24:00:00Z')))),
    'items[0].postedAt must be a UTC time like 2026-12-05T08:30:00Z');
check('postedAt more than 1 day ahead refused', err(array(item(array('postedAt' => '2026-12-06T00:00:01Z')))),
    'items[0].postedAt is more than 1 day in the future');
check('postedAt exactly 1 day ahead ok', err(array(item(array('postedAt' => '2026-12-06T00:00:00Z')))), null);
check('summary empty list refused', err(array(item(array('summary' => array())))),
    'items[0].summary must be a list of 1 to 3 lines');
check('summary 4 lines refused', err(array(item(array('summary' => array('a', 'b', 'c', 'd'))))),
    'items[0].summary must be a list of 1 to 3 lines');
check('summary as a string refused', err(array(item(array('summary' => 'one line')))),
    'items[0].summary must be a list of 1 to 3 lines');
check('summary line 280 characters ok', err(array(item(array('summary' => array(str_repeat('a', 280)))))), null);
check('summary line 281 characters refused', err(array(item(array('summary' => array(str_repeat('a', 281)))))),
    'items[0].summary lines must be 1 to 280 characters with no control characters');
check('summary line with a newline refused', err(array(item(array('summary' => array("one\ntwo"))))),
    'items[0].summary lines must be 1 to 280 characters with no control characters');
check('summary empty line refused', err(array(item(array('summary' => array(''))))),
    'items[0].summary lines must be 1 to 280 characters with no control characters');
check('link from another site refused', err(array(item(array('link' => 'https://example.com/channels/1/2/3')))),
    'items[0].link must start with https://discord.com/channels/ or https://lumivaraonline.com/ (max 300 characters, no spaces)');
check('plain http link refused', err(array(item(array('link' => 'http://discord.com/channels/1/2/3')))),
    'items[0].link must start with https://discord.com/channels/ or https://lumivaraonline.com/ (max 300 characters, no spaces)');
check('link with a space refused', err(array(item(array('link' => 'https://discord.com/channels/1/2/3 x')))),
    'items[0].link must start with https://discord.com/channels/ or https://lumivaraonline.com/ (max 300 characters, no spaces)');
check('lumivaraonline link ok', err(array(item(array('link' => 'https://lumivaraonline.com/explorer')))), null);
check('link 301 characters refused', err(array(item(array('link' => 'https://discord.com/channels/' . str_repeat('1', 300))))),
    'items[0].link must start with https://discord.com/channels/ or https://lumivaraonline.com/ (max 300 characters, no spaces)');
check('tag outside the list refused', err(array(item(array('tags' => array('lore'))))),
    'items[0].tags must be skill, passive, stat, gear or patch');
check('tags as an object refused', err(array(item(array('tags' => array('a' => 'skill'))))), 'items[0].tags must be a list');
check('item not an object refused', err(array('nope')), 'items[0].item must be an object');

// --- parse time
check('UTC time kept', lumi_digest_parse_time('2026-12-05T08:30:00Z'), '2026-12-05T08:30:00Z');
check('fraction dropped', lumi_digest_parse_time('2026-12-05T08:30:00.5Z'), '2026-12-05T08:30:00Z');
check('leap day ok', lumi_digest_parse_time('2028-02-29T23:59:59Z'), '2028-02-29T23:59:59Z');
check('no leap day in 2026', lumi_digest_parse_time('2026-02-29T00:00:00Z'), null);
check('not a string', lumi_digest_parse_time(20261205), null);

// --- the item as GET returns it
$view = lumi_digest_view(array('id' => 'mock-kensei-001', 'channel' => 'kensei', 'author' => 'Mock Scout',
    'posted_at' => '2026-12-04T09:15:00Z', 'summary' => '["Oboro Ranbu now hits twice."]', 'link' => 'https://discord.com/channels/1/2/3',
    'tags' => '["skill"]', 'affects_build' => 1, 'matched' => '["Oboro Ranbu"]', 'received_at' => '2026-12-04T09:20:00Z'));
check('view decodes summary', $view['summary'], array('Oboro Ranbu now hits twice.'));
check('view affectsBuild is a boolean', $view['affectsBuild'], true);
check('view matched decoded', $view['matched'], array('Oboro Ranbu'));
check('view postedAt renamed', $view['postedAt'], '2026-12-04T09:15:00Z');
$view0 = lumi_digest_view(array('id' => 'x', 'channel' => 'ironfist', 'author' => 'a', 'posted_at' => 'p', 'summary' => '["s"]',
    'link' => 'l', 'tags' => '[]', 'affects_build' => 0, 'matched' => '[]', 'received_at' => 'r'));
check('view affectsBuild false', $view0['affectsBuild'], false);
check('view empty matched is a list', $view0['matched'], array());

echo "$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
