<?php
require __DIR__ . '/../../../src/app.php';
api_init();
api_require_method('POST');

$action = strtolower(trim((string)($_GET['action'] ?? $_POST['action'] ?? 'transcribe')));

if ($action === 'speak') {
    api_rate_limit('speak', api_current_user(), 40, 120);
    $body = api_json_body();
    $text = trim((string)($body['text'] ?? ''));
    if ($text === '') api_error('Text is required.', 422);
    $mp3 = voice_speak($text);
    if ($mp3 === null) api_error('Voice synthesis is currently unavailable.', 503);
    header('Content-Type: audio/mpeg');
    header('Content-Length: ' . strlen($mp3));
    echo $mp3;
    exit;
}

if ($action === 'transcribe') {
    api_rate_limit('listen', api_current_user(), 20, 60);
    if (empty($_FILES['audio']['tmp_name']) || !is_uploaded_file($_FILES['audio']['tmp_name'])) {
        api_error('Audio clip is required.', 422);
    }
    if ((int)($_FILES['audio']['size'] ?? 0) > 2 * 1024 * 1024) {
        api_error('Audio clip must be under 2 MB.', 413);
    }
    $bytes = file_get_contents($_FILES['audio']['tmp_name']);
    $text = is_string($bytes) && $bytes !== '' ? voice_transcribe($bytes) : null;
    if ($text === null) api_error('Could not transcribe audio right now.', 503);
    api_ok(['text' => $text]);
}

api_error('Unknown voice action.', 400);
