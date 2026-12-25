<?php
require __DIR__ . '/../../../src/app.php';
api_init();

$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));

// GET /api/v1/auth.php -> current authenticated user profile + donor + owned listings
if ($method === 'GET') {
    $u = api_require_user();
    api_ok([
        'user' => $u,
        'donor' => donor_get($u['id']),
        'listings' => array_map('api_listing_format', listings_owned_by($u['id'])),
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
            $q = db()->prepare('SELECT id, name, email, area, is_admin, password_hash FROM users WHERE email = ?');
            $q->execute([$email]);
            $u = $q->fetch();
            if (!$u || !password_verify($password, $u['password_hash'])) {
                api_error('Invalid email or password.', 401);
            }
            $tok = api_token_issue((int)$u['id'], $device);
            api_ok([
                'token' => $tok['token'],
                'expires_at' => $tok['expires_at'],
                'user' => [
                    'id' => (int)$u['id'],
                    'name' => $u['name'],
                    'email' => $u['email'],
                    'area' => $u['area'],
                    'is_admin' => (bool)$u['is_admin'],
                ],
            ]);
            break;

        case 'register':
            api_rate_limit('register', null, 5, 10);
            $uid = user_register(
                (string)($body['name'] ?? ''),
                (string)($body['email'] ?? ''),
                (string)($body['password'] ?? ''),
                (string)($body['area'] ?? '')
            );
            $tok = api_token_issue($uid, (string)($body['device_name'] ?? 'Mobile'));
            $q = db()->prepare('SELECT id, name, email, area, is_admin FROM users WHERE id = ?');
            $q->execute([$uid]);
            $u = $q->fetch();
            api_ok([
                'token' => $tok['token'],
                'expires_at' => $tok['expires_at'],
                'user' => [
                    'id' => (int)$u['id'],
                    'name' => $u['name'],
                    'email' => $u['email'],
                    'area' => $u['area'],
                    'is_admin' => (bool)$u['is_admin'],
                ],
            ], 201);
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
