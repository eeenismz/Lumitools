<?php
// Single-user auth: every request must send the X-App-Token header equal to APP_ACCESS_TOKEN.

// Stops with 500 if no usable token is configured, and with 401 if the header is missing or wrong.
function lumi_require_token() {
    $expected = lumi_env('APP_ACCESS_TOKEN', '');
    // Empty, the placeholder from .env.example, or shorter than 24 characters counts as "not configured".
    if ($expected === '' || $expected === 'change-me' || strlen($expected) < 24) {
        lumi_respond(500, array('error' => 'server not configured'));
    }
    $given = isset($_SERVER['HTTP_X_APP_TOKEN']) ? $_SERVER['HTTP_X_APP_TOKEN'] : '';
    // hash_equals compares in constant time, so the token cannot be guessed by timing
    if ($given === '' || !hash_equals($expected, $given)) {
        lumi_respond(401, array('error' => 'unauthorized'));
    }
}
