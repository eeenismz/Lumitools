<?php
// Turns the explorer's get_character result into the CharacterSnapshot shape the app uses
// (the same shape as the mock files in public/api/mock/).

// Gear tier from the Roman numeral at the start of the name: "IV Explorer Glasses" -> 4, "+5 V Cestus" -> 5.
// Returns null when the name has no numeral (the explorer has no tier field).
function lumi_gear_tier($name) {
    $tiers = array('I' => 1, 'II' => 2, 'III' => 3, 'IV' => 4, 'V' => 5, 'VI' => 6, 'VII' => 7, 'VIII' => 8, 'IX' => 9, 'X' => 10);
    // optional "+N " refine prefix, then the numeral as its own word
    if (preg_match('/^(?:\+\d+\s+)?(X|IX|VIII|VII|VI|V|IV|III|II|I)\s/', (string) $name, $m) === 1) {
        return $tiers[$m[1]];
    }
    return null;
}

// One explorer gear piece -> app gear piece. $location is "bag" or "storage".
function lumi_gear_piece($g, $location) {
    $worn = !empty($g['worn']);
    return array(
        'serial' => isset($g['serial']) ? (string) $g['serial'] : '',
        'name' => isset($g['name']) ? (string) $g['name'] : '',
        'tier' => lumi_gear_tier(isset($g['name']) ? $g['name'] : ''),
        'slot' => isset($g['slot']) ? (string) $g['slot'] : '',
        // the explorer leaves refine out when it is 0
        'refine' => isset($g['refine']) ? (int) $g['refine'] : 0,
        'worn' => $worn,
        'location' => $worn ? 'worn' : $location,
        // (object) keeps an empty bonus list as {} in JSON, not []
        'bonuses' => (object) (isset($g['bonuses']) && is_array($g['bonuses']) ? $g['bonuses'] : array()),
    );
}

// get_character result -> CharacterSnapshot array. $takenAt is an ISO UTC time string.
function lumi_normalize_character($c, $takenAt) {
    $worn = array();
    $inventory = array();
    $items = array();
    foreach (array('bag', 'storage') as $place) {
        $gear = isset($c[$place]['gear']) && is_array($c[$place]['gear']) ? $c[$place]['gear'] : array();
        foreach ($gear as $g) {
            $piece = lumi_gear_piece($g, $place);
            if ($piece['worn']) {
                // The explorer gives the item's slot type, so two worn rings can both say accessory1.
                // The app shows one piece per slot: move the second one to the free accessory slot.
                $taken = array_column($worn, 'slot');
                $other = array('accessory1' => 'accessory2', 'accessory2' => 'accessory1');
                if (isset($other[$piece['slot']]) && in_array($piece['slot'], $taken, true)
                    && !in_array($other[$piece['slot']], $taken, true)) {
                    $piece['slot'] = $other[$piece['slot']];
                }
                $worn[] = $piece;
            } else {
                $inventory[] = $piece;
            }
        }
        $list = isset($c[$place]['items']) && is_array($c[$place]['items']) ? $c[$place]['items'] : array();
        foreach ($list as $it) {
            $items[] = array(
                'id' => isset($it['item']) ? (string) $it['item'] : '',
                'name' => isset($it['name']) ? (string) $it['name'] : '',
                'qty' => isset($it['quantity']) ? (int) $it['quantity'] : 0,
                'location' => $place,
            );
        }
    }
    return array(
        'name' => isset($c['name']) ? (string) $c['name'] : '',
        'job' => isset($c['classId']) ? (string) $c['classId'] : '',
        'baseLevel' => isset($c['level']) ? (int) $c['level'] : 0,
        'jobLevel' => isset($c['jobLevel']) ? (int) $c['jobLevel'] : 0,
        'online' => !empty($c['online']),
        // the explorer does not report the map the character is on
        'area' => null,
        'silver' => isset($c['silver']) ? (int) $c['silver'] : 0,
        'gold' => isset($c['gold']) ? (int) $c['gold'] : 0,
        'wornGear' => $worn,
        'inventoryGear' => $inventory,
        'items' => $items,
        'takenAt' => $takenAt,
    );
}
