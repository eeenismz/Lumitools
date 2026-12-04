<?php
// Minimal client for the Lumivara Explorer's public MCP server (the "Connect AI" page on the explorer).
// The server is stateless JSON-RPC over HTTP POST: no session and no auth, one request per tool call.

define('LUMI_MCP_URL', 'https://lumivaraonline.com/api/explorer/mcp');

// Calls one MCP tool and returns its result decoded from JSON. Throws RuntimeException on any failure.
function lumi_mcp_call($tool, $args) {
    if (!function_exists('curl_init')) {
        throw new RuntimeException('php curl extension missing');
    }
    $payload = json_encode(array(
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'tools/call',
        'params' => array('name' => $tool, 'arguments' => $args),
    ));

    $ch = curl_init(LUMI_MCP_URL);
    curl_setopt_array($ch, array(
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $payload,
        CURLOPT_HTTPHEADER => array(
            'Content-Type: application/json',
            'Accept: application/json, text/event-stream',
        ),
        CURLOPT_USERAGENT => 'lumitools/1.0',
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 10,
    ));
    $body = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);

    if ($body === false) {
        throw new RuntimeException('explorer unreachable: ' . $err);
    }
    if ($code !== 200) {
        throw new RuntimeException('explorer HTTP ' . $code);
    }
    $rpc = json_decode($body, true);
    if (!is_array($rpc) || isset($rpc['error']) || !isset($rpc['result']['content'][0]['text'])) {
        throw new RuntimeException('explorer sent an unexpected reply');
    }
    $text = $rpc['result']['content'][0]['text'];
    // A tool-level error (e.g. unknown character) comes back as isError with a plain-text message
    if (!empty($rpc['result']['isError'])) {
        throw new RuntimeException('explorer tool error: ' . substr($text, 0, 200));
    }
    $data = json_decode($text, true);
    if (!is_array($data)) {
        throw new RuntimeException('explorer tool returned non-JSON text');
    }
    return $data;
}
