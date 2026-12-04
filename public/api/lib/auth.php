<?php
// Single-user auth: every request must send the X-App-Token header equal to APP_ACCESS_TOKEN.

// Stops with 500 if no token is configured, and with 401 if the header is missing or wrong.
function lumi_require_token() {
    $expected = lumi_env('APP_ACCESS_TOKEN', '');
    if ($expected === '') {
        lumi_respond(500, array('error' => 'server not configured'));
    }
    $given = isset($_SERVER['HTTP_X_APP_TOKEN']) ? $_SERVER['HTTP_X_APP_TOKEN'] : '';
    // hash_equals compares in constant time, so the token cannot be guessed by timing
    if ($given === '' || !hash_equals($expected, $given)) {
        lumi_respond(401, array('error' => 'unauthorized'));
    }
}
