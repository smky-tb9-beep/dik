<?php
require __DIR__ . '/../../../src/app.php';
api_init();

$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));

// GET /api/v1/auth.php -> the signed-in person: profile, donor entry, businesses, open claims, jobs and notices
if ($method === 'GET') {
    $u = api_require_user();
    api_ok([
        'user' => $u,
        'donor' => ($d = donor_get($u['id'])) ? ['reject_reason' => api_reason($d), 'state' => donor_state($d), 'opens' => donor_open_count((int)$d['id'])] + $d : null,
        'listings' => array_map(function (array $b): array { return api_listing_format($b) + ['reject_reason' => api_reason($b)]; }, listings_owned_by($u['id'])),
        'claims' => array_map(function (array $c): array {
            return ['id' => (int)$c['id'], 'business_id' => (int)$c['business_id'], 'business_name' => $c['business_name'], 'status' => $c['status'], 'has_owner' => $c['owner_id'] !== null, 'reject_reason' => api_reason($c)];
        }, claims_open($u['id'])),
        'jobs' => array_map('api_own_job_format', jobs_attach(posts_by_user('jobs', $u['id']))),
        'notices' => array_map('api_own_notice_format', notices_attach(posts_by_user('notices', $u['id']))),
        'blood' => array_map('api_own_blood_format', posts_by_user('blood_requests', $u['id'])),
        'blood_for_me' => array_map('api_blood_format', blood_for_donor($u)),
    ]);
}

api_require_method('POST');
$body = api_json_body();
$action = strtolower(trim((string)($body['action'] ?? $_GET['action'] ?? 'login')));

try {
    switch ($action) {
        case 'login':
            api_rate_limit('login', null, 10, 30);
            $email = strtolower(trim((string)($body['email'] ?? '')));
            $password = (string)($body['password'] ?? '');
            $device = (string)($body['device_name'] ?? 'Mobile');
            if ($email === '' || $password === '') api_error('Email and password are required.', 422);
            $q = db()->prepare('SELECT id, name, email, area, phone, uses, is_admin, rates_helper, listings_helper, password_hash FROM users WHERE email = ?');
            $q->execute([$email]);
            $u = $q->fetch();
            if (!$u || !password_verify($password, $u['password_hash'])) {
                api_error('Invalid email or password.', 401);
            }
            $tok = api_token_issue((int)$u['id'], $device);
            api_ok([
                'token' => $tok['token'],
                'expires_at' => $tok['expires_at'],
                'user' => api_user_format($u),
            ]);
            break;

        case 'register':
            api_rate_limit('register', null, 5, 10);
            $uid = user_register(
                (string)($body['name'] ?? ''),
                (string)($body['email'] ?? ''),
                (string)($body['password'] ?? ''),
                (string)($body['area'] ?? ''),
                array_intersect_key($body, ['phone' => 1, 'uses' => 1]) // app 1.2 and older send neither
            );
            $tok = api_token_issue($uid, (string)($body['device_name'] ?? 'Mobile'));
            $q = db()->prepare('SELECT id, name, email, area, phone, uses, is_admin, rates_helper, listings_helper FROM users WHERE id = ?');
            $q->execute([$uid]);
            $u = $q->fetch();
            api_ok([
                'token' => $tok['token'],
                'expires_at' => $tok['expires_at'],
                'user' => api_user_format($u),
            ], 201);
            break;

        case 'update':
            $u = api_require_user();
            user_update($u['id'], $body);
            api_ok(['user' => api_current_user()]);
            break;

        case 'logout':
            api_token_revoke(api_bearer_token());
            api_ok(['logged_out' => true]);
            break;

        case 'delete':
            $u = api_require_user();
            api_rate_limit('login', $u, 10, 30);
            user_delete($u['id'], (string)($body['password'] ?? ''));
            api_ok(['deleted' => true]);
            break;

        case 'forgot':
            api_rate_limit('forgot', null, 5, 10);
            $email = trim((string)($body['email'] ?? ''));
            if ($email === '') api_error('Email is required.', 422);
            reset_request($email);
            api_ok(['sent' => true]);
            break;

        default:
            api_error('Unknown auth action.', 400);
    }
} catch (InvalidArgumentException $e) {
    api_error($e->getMessage(), 422);
}
