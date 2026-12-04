<?php
// Reads KEY=VALUE settings from the first env file that exists. Values are never echoed.
// Search order: LUMITOOLS_ENV_FILE, the server file outside the web root, then the project-root .env (local dev).

// Returns one setting from the env file, or $default if it is missing.
function lumi_env($key, $default = '') {
    static $values = null;
    if ($values === null) {
        $values = lumi_load_env_file();
    }
    return isset($values[$key]) ? $values[$key] : $default;
}

// Finds the first env file that exists and parses it into an array.
function lumi_load_env_file() {
    $candidates = array();
    $fromEnv = getenv('LUMITOOLS_ENV_FILE');
    if ($fromEnv !== false && $fromEnv !== '') {
        $candidates[] = $fromEnv;
    }
    $candidates[] = '/var/www/private/lumitools.env';
    // __DIR__ is public/api/lib, so 3 levels up is the project root
    $candidates[] = dirname(__DIR__, 3) . '/.env';

    $values = array();
    foreach ($candidates as $file) {
        if (!is_file($file)) {
            continue;
        }
        if (!is_readable($file)) {
            // The file exists but PHP cannot read it: log it so a permissions mistake is visible (path only, no values)
            error_log('lumitools: env file exists but is not readable: ' . $file);
            continue;
        }
        $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        foreach ($lines as $line) {
            $line = trim($line);
            // skip comments and anything that is not KEY=VALUE
            if ($line === '' || $line[0] === '#' || strpos($line, '=') === false) {
                continue;
            }
            // split on the first "=" only, so values may contain "="
            list($key, $value) = explode('=', $line, 2);
            $key = trim($key);
            $value = trim($value);
            // strip one pair of matching quotes around the value
            if (strlen($value) >= 2 && ($value[0] === '"' || $value[0] === "'") && substr($value, -1) === $value[0]) {
                $value = substr($value, 1, -1);
            }
            $values[$key] = $value;
        }
        // only the first env file that exists is used
        break;
    }
    return $values;
}
