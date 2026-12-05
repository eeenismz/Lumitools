<?php
// Discord Digest: validation, build matching and the app's view of a stored item (no database, no network), so
// tests/digest-test.php can check them with fictional data. index.php stores the items. The items are written by an
// external scheduled job that reads the channels in the owner's own browser; the app never talks to Discord.

define('LUMI_DIGEST_CHANNELS', array('kensei', 'ironfist'));
define('LUMI_DIGEST_TAGS', array('skill', 'passive', 'stat', 'gear', 'patch'));
// A link must start with one of these. Only the Discord one is ever shown as an "Open in Discord" link.
define('LUMI_DIGEST_LINK_PREFIXES', array('https://discord.com/channels/', 'https://lumivaraonline.com/'));

// A string of $min..$max characters (/u counts characters, not bytes, so Thai text gets the full length) with no
// control or invisible characters. /D stops "$" before a trailing newline.
function lumi_digest_text_ok($text, $min, $max) {
    return is_string($text)
        && preg_match('/^.{' . $min . ',' . $max . '}$/suD', $text) === 1
        && preg_match('/\p{C}/u', $text) !== 1;
}

// A value as a list: a JSON array, or an empty list for anything else (missing or wrong type).
function lumi_digest_list($value) {
    return is_array($value) ? $value : array();
}

// Parses a UTC ISO 8601 time such as 2026-12-05T08:30:00Z (fractions allowed) into the stored form
// 'Y-m-d\TH:i:s\Z'. Returns null when the shape is wrong or the date does not exist (for example 30 February).
// Stored times are text in this one format, so they sort correctly as strings.
function lumi_digest_parse_time($text) {
    if (!is_string($text) || preg_match('/^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2}):(\d{2})(\.\d{1,6})?Z$/D', $text, $m) !== 1) {
        return null;
    }
    $y = (int) $m[1];
    $mo = (int) $m[2];
    $d = (int) $m[3];
    $h = (int) $m[4];
    $mi = (int) $m[5];
    $s = (int) $m[6];
    // checkdate catches impossible dates; the time fields must be on the clock
    if (!checkdate($mo, $d, $y) || $h > 23 || $mi > 59 || $s > 59) {
        return null;
    }
    return gmdate('Y-m-d\TH:i:s\Z', gmmktime($h, $mi, $s, $mo, $d, $y));
}

// A link the app may store: one of the allowed prefixes, 1 to 300 characters, no control characters and no spaces.
function lumi_digest_link_ok($link) {
    if (!is_string($link)) {
        return false;
    }
    $prefixOk = false;
    foreach (LUMI_DIGEST_LINK_PREFIXES as $prefix) {
        if (strpos($link, $prefix) === 0) {
            $prefixOk = true;
        }
    }
    return $prefixOk && lumi_digest_text_ok($link, 1, 300) && preg_match('/\s/u', $link) !== 1;
}

// Checks one item of the POST body. Returns array('error' => ...) naming the item index and field, or
// array('item' => ...) with the item rebuilt from the known fields only. $now is a timestamp.
function lumi_digest_check_item($item, $index, $now) {
    $p = 'items[' . $index . '].';
    if (!is_array($item)) {
        return array('error' => $p . 'item must be an object');
    }
    $id = isset($item['id']) ? $item['id'] : null;
    if (!is_string($id) || preg_match('/^[A-Za-z0-9_-]{1,64}$/D', $id) !== 1) {
        return array('error' => $p . 'id must be 1 to 64 letters, digits, _ or -');
    }
    $channel = isset($item['channel']) ? $item['channel'] : '';
    if (!in_array($channel, LUMI_DIGEST_CHANNELS, true)) {
        return array('error' => $p . 'channel must be kensei or ironfist');
    }
    $author = isset($item['author']) ? $item['author'] : null;
    if (!lumi_digest_text_ok($author, 1, 40)) {
        return array('error' => $p . 'author must be 1 to 40 characters with no control characters');
    }
    $posted = lumi_digest_parse_time(isset($item['postedAt']) ? $item['postedAt'] : null);
    if ($posted === null) {
        return array('error' => $p . 'postedAt must be a UTC time like 2026-12-05T08:30:00Z');
    }
    // A small allowance for clock differences; anything further ahead is a mistake
    if (strtotime($posted) > $now + 86400) {
        return array('error' => $p . 'postedAt is more than 1 day in the future');
    }
    $summary = isset($item['summary']) ? $item['summary'] : null;
    $lines = lumi_digest_list($summary);
    if (!is_array($summary) || array_values($summary) !== $summary || count($lines) < 1 || count($lines) > 3) {
        return array('error' => $p . 'summary must be a list of 1 to 3 lines');
    }
    foreach ($lines as $line) {
        if (!lumi_digest_text_ok($line, 1, 280)) {
            return array('error' => $p . 'summary lines must be 1 to 280 characters with no control characters');
        }
    }
    $link = isset($item['link']) ? $item['link'] : null;
    if (!lumi_digest_link_ok($link)) {
        return array('error' => $p . 'link must start with https://discord.com/channels/ or https://lumivaraonline.com/ (max 300 characters, no spaces)');
    }
    $tags = isset($item['tags']) ? $item['tags'] : null;
    if (!is_array($tags) || array_values($tags) !== $tags) {
        return array('error' => $p . 'tags must be a list');
    }
    foreach ($tags as $tag) {
        if (!in_array($tag, LUMI_DIGEST_TAGS, true)) {
            return array('error' => $p . 'tags must be skill, passive, stat, gear or patch');
        }
    }
    return array('item' => array(
        'id' => $id,
        'channel' => $channel,
        'author' => $author,
        'postedAt' => $posted,
        'summary' => array_values($lines),
        'link' => $link,
        'tags' => array_values(array_unique($tags)),
    ));
}

// Checks a whole POST body ({items: [...]}, 1 to 50 items). Every item is checked before anything is saved.
// Returns array('error' => ...) for the first bad item, or array('items' => ...) with the cleaned items.
function lumi_digest_check($body, $now) {
    $items = is_array($body) && isset($body['items']) ? $body['items'] : null;
    if (!is_array($items) || array_values($items) !== $items || count($items) < 1 || count($items) > 50) {
        return array('error' => 'items must be a list of 1 to 50 items');
    }
    $clean = array();
    foreach ($items as $i => $item) {
        $r = lumi_digest_check_item($item, $i, $now);
        if (isset($r['error'])) {
            return array('error' => $r['error']);
        }
        $clean[] = $r['item'];
    }
    return array('items' => $clean);
}

// Names from a job template that count as build matches for one item, in this order: skill names, carried passives,
// weapon types, the set name, and (only when the item has the 'stat' tag) the stat keys.
// Returns an empty list when the template is not for the item's own channel, so another job's names never match.
function lumi_digest_names($item, $template) {
    $names = array();
    foreach (lumi_digest_list(isset($template['skills']) ? $template['skills'] : null) as $skill) {
        if (is_array($skill) && isset($skill['name'])) {
            $names[] = $skill['name'];
        }
    }
    foreach (array('carriedPassives', 'weaponTypes') as $key) {
        foreach (lumi_digest_list(isset($template[$key]) ? $template[$key] : null) as $name) {
            $names[] = $name;
        }
    }
    if (isset($template['setRequirement']) && is_array($template['setRequirement'])) {
        $names[] = isset($template['setRequirement']['set']) ? $template['setRequirement']['set'] : null;
    }
    if (in_array('stat', lumi_digest_list(isset($item['tags']) ? $item['tags'] : null), true)) {
        // statWeights and targetStats are keyed by stat, avoidStats is a plain list of stats
        foreach (array('statWeights', 'avoidStats', 'targetStats') as $key) {
            foreach (lumi_digest_list(isset($template[$key]) ? $template[$key] : null) as $k => $v) {
                $names[] = is_int($k) ? $v : $k;
            }
        }
    }
    return $names;
}

// The build names an item matches, in template spelling, deduplicated (case-insensitively).
// A name matches as whole words or phrases in the joined summary text. Letters and digits (any script) count as
// word characters, so "Vigor" does not match inside "Vigorous", and the match ignores case.
// $item: checked item (channel, summary, tags). $template: the decoded templates row for that job, or null.
function lumi_digest_match($item, $template) {
    if (!is_array($template) || !isset($item['channel'], $template['job']) || $template['job'] !== $item['channel']) {
        return array();
    }
    $text = implode(' ', lumi_digest_list(isset($item['summary']) ? $item['summary'] : null));
    $matched = array();
    $seen = array();
    foreach (lumi_digest_names($item, $template) as $name) {
        if (!is_string($name) || trim($name) === '') {
            continue;
        }
        $name = trim($name);
        // strtolower only (ASCII): mbstring may not be on the server, and /i below already folds Unicode case
        $key = strtolower($name);
        if (isset($seen[$key])) {
            continue;
        }
        // Any run of whitespace in the name matches any run of whitespace in the text
        $words = preg_split('/\s+/u', $name);
        // false = the name is not valid UTF-8: skip it, or the empty pattern would match every item
        if ($words === false || $name === '') {
            continue;
        }
        $parts = array();
        foreach ($words as $word) {
            $parts[] = preg_quote($word, '/');
        }
        // \p{M} (combining marks: Thai tone/vowel marks, accents) counts as part of a word, so "ไก" does not match "ไก่"
        $pattern = '/(?<![\p{L}\p{N}\p{M}])' . implode('\s+', $parts) . '(?![\p{L}\p{N}\p{M}])/iu';
        if (preg_match($pattern, $text) === 1) {
            $seen[$key] = true;
            $matched[] = $name;
        }
    }
    return $matched;
}

// The item as the app receives it from GET: JSON columns decoded, affectsBuild as a boolean.
function lumi_digest_view($row) {
    $summary = json_decode($row['summary'], true);
    $tags = json_decode($row['tags'], true);
    $matched = json_decode($row['matched'], true);
    return array(
        'id' => $row['id'],
        'channel' => $row['channel'],
        'author' => $row['author'],
        'postedAt' => $row['posted_at'],
        'summary' => is_array($summary) ? $summary : array(),
        'link' => $row['link'],
        'tags' => is_array($tags) ? $tags : array(),
        'affectsBuild' => (int) $row['affects_build'] === 1,
        'matched' => is_array($matched) ? $matched : array(),
    );
}
