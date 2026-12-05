<?php
// Single-user auth: every request must send the X-App-Token header equal to APP_ACCESS_TOKEN.

// Stops with 500 if no usable token is configured, and with 401 if the header is missing or wrong.
// $envKey picks the setting to compare with: APP_ACCESS_TOKEN (the app) or CRON_TOKEN (the daily cron job).
// $header is the $_SERVER key of the request header that carries it.
function lumi_require_token($envKey = 'APP_ACCESS_TOKEN', $header = 'HTTP_X_APP_TOKEN') {
    $expected = lumi_env($envKey, '');
    // Empty, the placeholder from .env.example, or shorter than 24 characters counts as "not configured".
    // The cron token must differ from the app token, or the cron URL's header would unlock the whole app
    // Each job token (CRON_TOKEN, DIGEST_TOKEN) must also differ from the other, so one leaked header can't do both jobs
    $sameAsApp = $envKey !== 'APP_ACCESS_TOKEN' && $expected === lumi_env('APP_ACCESS_TOKEN', '');
    foreach (array('CRON_TOKEN', 'DIGEST_TOKEN') as $other) {
        if ($envKey !== 'APP_ACCESS_TOKEN' && $other !== $envKey && $expected === lumi_env($other, '')) {
            $sameAsApp = true;
        }
    }
    if ($expected === '' || $expected === 'change-me' || strlen($expected) < 24 || $sameAsApp) {
        lumi_respond(500, array('error' => 'server not configured'));
    }
    $given = isset($_SERVER[$header]) ? $_SERVER[$header] : '';
    // hash_equals compares in constant time, so the token cannot be guessed by timing
    if ($given === '' || !hash_equals($expected, $given)) {
        lumi_respond(401, array('error' => 'unauthorized'));
    }
}
