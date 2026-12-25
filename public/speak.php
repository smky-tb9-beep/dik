<?php
// Neural TTS endpoint: POST text (+csrf) -> audio/mpeg (Urdu ur-PK-UzmaNeural or English en-US-AriaNeural).
require __DIR__ . '/../src/app.php';
header('X-Content-Type-Options: nosniff');
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !hash_equals(csrf_token(), (string)($_POST['csrf'] ?? ''))) {
    http_response_code(400);
    exit;
}
if (!rate_ok('speak', session_id(), $_SERVER['REMOTE_ADDR'] ?? '', 40, 120)) {
    http_response_code(429);
    exit;
}
$mp3 = voice_speak((string)($_POST['text'] ?? ''));
if ($mp3 === null) {
    http_response_code(503);
    exit;
}
header('Content-Type: audio/mpeg');
header('Content-Length: ' . strlen($mp3));
echo $mp3;
