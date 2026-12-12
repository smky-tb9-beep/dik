<?php
function user_register(string $name, string $email, string $password, string $area): int
{
    $name = trim($name);
    $area = trim($area);
    $email = strtolower(trim($email));
    if ($name === '' || mb_strlen($name) > 100) throw new InvalidArgumentException(t('Please enter your name.'));
    if ($area === '' || mb_strlen($area) > 100) throw new InvalidArgumentException(t('Please enter your area.'));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) throw new InvalidArgumentException(t('Please enter a valid email.'));
    if (strlen($password) < 8) throw new InvalidArgumentException(t('Password must be at least 8 characters.'));
    try {
        db()->prepare('INSERT INTO users (name, email, password_hash, area) VALUES (?,?,?,?)')
            ->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT), $area]);
    } catch (PDOException $e) {
        if ($e->errorInfo[1] === 1062) throw new InvalidArgumentException(t('This email is already registered. Please log in.'));
        throw $e;
    }
    return (int)db()->lastInsertId();
}

function user_login(string $email, string $password): bool
{
    $q = db()->prepare('SELECT id, password_hash FROM users WHERE email = ?');
    $q->execute([strtolower(trim($email))]);
    $u = $q->fetch();
    if (!$u || !password_verify($password, $u['password_hash'])) return false;
    if (session_status() === PHP_SESSION_ACTIVE) session_regenerate_id(true);
    $_SESSION['uid'] = (int)$u['id'];
    return true;
}

function user_logout(): void
{
    $_SESSION = [];
    if (session_status() === PHP_SESSION_ACTIVE) session_regenerate_id(true);
}

function current_user(): ?array
{
    if (empty($_SESSION['uid'])) return null;
    $q = db()->prepare('SELECT id, name, email, area, is_admin FROM users WHERE id = ?');
    $q->execute([$_SESSION['uid']]);
    return $q->fetch() ?: null;
}

function require_login(): array
{
    $u = current_user();
    if (!$u) redirect('login.php?next=' . urlencode(basename($_SERVER['SCRIPT_NAME']) . (empty($_SERVER['QUERY_STRING']) ? '' : '?' . $_SERVER['QUERY_STRING'])));
    return $u;
}

function require_admin(): array
{
    $u = current_user();
    if (!$u || !$u['is_admin']) {
        http_response_code(403);
        exit(t('Forbidden'));
    }
    return $u;
}

/** Only same-folder page links, so ?next= cannot send people to another site. */
function safe_next(?string $next): string
{
    return preg_match('/^[a-z_]+\.php(\?[^\s]*)?$/', (string)$next) ? $next : 'index.php';
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function csrf_check(): void
{
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$_POST && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        http_response_code(413); // over post_max_size: PHP dropped the whole form
        exit(t('The upload was too large. Please go back and choose a photo under 5 MB.'));
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !hash_equals(csrf_token(), (string)($_POST['csrf'] ?? ''))) {
        http_response_code(400);
        exit(t('Bad request. Please go back, reload the page and try again.'));
    }
}
