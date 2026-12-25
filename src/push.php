<?php
// Push notification helpers (Firebase Cloud Messaging HTTP v1).
// Gracefully no-ops when FCM_SERVICE_ACCOUNT is not configured (e.g. local XAMPP or unit tests).

/** Counts registered mobile devices, optionally filtered to a subscribed topic (mandi, blood, jobs, notices). */
function push_device_count(?string $topic = null): int
{
    if ($topic === null || $topic === '') {
        return (int)db()->query('SELECT COUNT(*) FROM device_push_tokens')->fetchColumn();
    }
    $q = db()->prepare('SELECT COUNT(*) FROM device_push_tokens WHERE FIND_IN_SET(?, topics) > 0');
    $q->execute([strtolower(trim($topic))]);
    return (int)$q->fetchColumn();
}

/** Returns FCM tokens subscribed to $topic (e.g. 'mandi', 'blood', 'jobs', 'notices'). */
function push_tokens_for_topic(string $topic, ?string $lang = null): array
{
    $where = ['FIND_IN_SET(?, topics) > 0'];
    $args = [strtolower(trim($topic))];
    if ($lang === 'en' || $lang === 'ur') {
        $where[] = 'lang = ?';
        $args[] = $lang;
    }
    $q = db()->prepare('SELECT fcm_token FROM device_push_tokens WHERE ' . implode(' AND ', $where));
    $q->execute($args);
    return $q->fetchAll(PDO::FETCH_COLUMN) ?: [];
}

/**
 * Broadcasts a push notification to an FCM topic (e.g. 'mandi', 'blood', 'jobs', 'notices').
 * Requires constant FCM_SERVICE_ACCOUNT pointing to a Firebase service account JSON file.
 * Returns ['sent' => bool, 'reason' => string].
 */
function push_broadcast_topic(string $topic, string $title, string $body, array $data = []): array
{
    if (!defined('FCM_SERVICE_ACCOUNT') || !is_string(FCM_SERVICE_ACCOUNT) || !is_file(FCM_SERVICE_ACCOUNT)) {
        return ['sent' => false, 'reason' => 'not_configured'];
    }
    $sa = json_decode((string)file_get_contents(FCM_SERVICE_ACCOUNT), true);
    if (!is_array($sa) || empty($sa['project_id']) || empty($sa['client_email']) || empty($sa['private_key'])) {
        return ['sent' => false, 'reason' => 'invalid_service_account'];
    }
    $accessToken = push_google_access_token($sa);
    if ($accessToken === null) {
        return ['sent' => false, 'reason' => 'oauth_failed'];
    }

    $url = 'https://fcm.googleapis.com/v1/projects/' . rawurlencode($sa['project_id']) . '/messages:send';
    $payload = [
        'message' => [
            'topic' => 'dis_' . preg_replace('/[^a-z0-9_]/', '', strtolower($topic)),
            'notification' => ['title' => $title, 'body' => $body],
            'data' => array_map('strval', $data),
        ],
    ];

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $accessToken,
            'Content-Type: application/json',
        ],
        CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 10,
    ]);
    $res = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['sent' => $code === 200, 'reason' => $code === 200 ? 'ok' : "http_$code", 'response' => $res];
}

/** Exchanges a Firebase service account JWT for a short-lived Google OAuth2 access token. */
function push_google_access_token(array $sa): ?string
{
    $now = time();
    $b64 = function (string $s): string {
        return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
    };
    $header = $b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
    $claim = $b64(json_encode([
        'iss' => $sa['client_email'],
        'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
        'aud' => 'https://oauth2.googleapis.com/token',
        'iat' => $now,
        'exp' => $now + 3600,
    ]));
    $sig = '';
    if (!@openssl_sign("$header.$claim", $sig, $sa['private_key'], OPENSSL_ALGO_SHA256)) {
        return null;
    }
    $jwt = "$header.$claim." . $b64($sig);

    $ch = curl_init('https://oauth2.googleapis.com/token');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query([
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => $jwt,
        ]),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 10,
    ]);
    $res = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($code !== 200 || !is_string($res)) return null;
    $j = json_decode($res, true);
    return is_string($j['access_token'] ?? null) ? $j['access_token'] : null;
}
