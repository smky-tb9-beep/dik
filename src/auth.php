<?php
/** What a person can tick at sign-up. A tick proves nothing: an approved business or donor entry does. */
const USER_USES = ['business', 'donor', 'hire', 'look'];

/** The ticks from a form (use_business=1 …) or the app ("uses": ["business"]), ready to save. "look" gives way to any other tick. */
function user_uses(array $d): string
{
    $picked = array_values(array_filter(USER_USES, function ($k) use ($d) {
        return isset($d['uses']) && is_array($d['uses']) ? in_array($k, $d['uses'], true) : !empty($d["use_$k"]);
    }));
    if (!$picked) throw new FieldException('uses', t('Please choose what you will use Apna Dera for.'));
    return implode(',', count($picked) > 1 ? array_diff($picked, ['look']) : $picked);
}

/** Name, area, phone and ticks on My account. No review needed: none of them gives a role. */
function user_update(int $userId, array $d): void
{
    $name = trim((string)($d['name'] ?? ''));
    $area = trim((string)($d['area'] ?? ''));
    if ($name === '' || mb_strlen($name) > 100) throw new FieldException('name', t('Please enter your name.'));
    if ($area === '' || mb_strlen($area) > 100) throw new FieldException('area', t('Please enter your area.'));
    db()->prepare('UPDATE users SET name = ?, area = ?, phone = ?, uses = ? WHERE id = ?')
        ->execute([$name, $area, phone_clean((string)($d['phone'] ?? '')), user_uses($d), $userId]);
}

/** Everything sent for review needs a number the admin can call. Accounts made before 2026-12-26 may have none. */
function user_require_phone(int $userId): void
{
    $q = db()->prepare('SELECT phone FROM users WHERE id = ?');
    $q->execute([$userId]);
    $phone = $q->fetchColumn(); // false: no such account, which the insert itself refuses
    if ($phone === null || $phone === '') throw new InvalidArgumentException(t('Please add your phone number in My account first (on the website or in the latest app).'));
}

/** $extra: phone and ticks. The website always sends both; app 1.2 and older send neither. */
function user_register(string $name, string $email, string $password, string $area, array $extra = []): int
{
    $name = trim($name);
    $area = trim($area);
    $email = strtolower(trim($email));
    if ($name === '' || mb_strlen($name) > 100) throw new FieldException('name', t('Please enter your name.'));
    if ($area === '' || mb_strlen($area) > 100) throw new FieldException('area', t('Please enter your area.'));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) throw new FieldException('email', t('Please enter a valid email.'));
    if (strlen($password) < 8) throw new FieldException('password', t('Password must be at least 8 characters.'));
    $phone = $extra ? phone_clean((string)($extra['phone'] ?? '')) : null;
    $uses = $extra ? user_uses($extra) : '';
    try {
        db()->prepare('INSERT INTO users (name, email, password_hash, area, phone, uses) VALUES (?,?,?,?,?,?)')
            ->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT), $area, $phone, $uses]);
    } catch (PDOException $e) {
        if ($e->errorInfo[1] === 1062) throw new FieldException('email', t('This email is already registered. Please log in.'));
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
    $_SESSION['pwv'] = password_version($u['password_hash']);
    return true;
}

function user_logout(): void
{
    $_SESSION = [];
    if (session_status() === PHP_SESSION_ACTIVE) session_regenerate_id(true);
}

/**
 * Deletes the account and everything the person gave us, after checking their password: donor details, jobs, notices,
 * claims, listings they submitted (with the proof photos), logins. Listings that came from open data or the admin and
 * were only claimed go back to having no owner.
 */
function user_delete(int $userId, string $password): void
{
    $db = db();
    $db->beginTransaction();
    try {
        $q = $db->prepare('SELECT password_hash, is_admin FROM users WHERE id = ? FOR UPDATE');
        $q->execute([$userId]);
        $u = $q->fetch();
        if (!$u || !password_verify($password, $u['password_hash'])) throw new InvalidArgumentException(t('Wrong password.'));
        if ($u['is_admin']) throw new InvalidArgumentException(t('Admin accounts cannot be deleted here.'));
        $q = $db->prepare("SELECT proof_photo FROM businesses WHERE owner_id = ? AND source = 'owner' AND proof_photo IS NOT NULL");
        $q->execute([$userId]);
        $photos = $q->fetchAll(PDO::FETCH_COLUMN);
        $q = $db->prepare("SELECT p.file FROM business_photos p JOIN businesses b ON b.id = p.business_id WHERE b.owner_id = ? AND b.source = 'owner'");
        $q->execute([$userId]);
        $public = $q->fetchAll(PDO::FETCH_COLUMN);
        $q = $db->prepare('SELECT p.file FROM job_photos p JOIN jobs j ON j.id = p.job_id WHERE j.user_id = ?');
        $q->execute([$userId]);
        $public = array_merge($public, $q->fetchAll(PDO::FETCH_COLUMN));
        $q = $db->prepare('SELECT p.file FROM notice_photos p JOIN notices n ON n.id = p.notice_id WHERE n.user_id = ?');
        $q->execute([$userId]);
        $public = array_merge($public, $q->fetchAll(PDO::FETCH_COLUMN));
        $mine = "SELECT id FROM businesses WHERE owner_id = ? AND source = 'owner'";
        foreach ([
            "DELETE FROM claims WHERE business_id IN ($mine)",
            "DELETE FROM suggestions WHERE business_id IN ($mine)",
            "DELETE FROM businesses WHERE owner_id = ? AND source = 'owner'",
            'UPDATE businesses SET owner_id = NULL WHERE owner_id = ?',
            'DELETE FROM claims WHERE user_id = ?',
            'DELETE FROM donors WHERE user_id = ?',
            'DELETE FROM jobs WHERE user_id = ?', // their posts and pictures go with them (ON DELETE CASCADE)
            'DELETE FROM notices WHERE user_id = ?',
            'DELETE FROM password_resets WHERE user_id = ?',
            'DELETE FROM device_push_tokens WHERE user_id = ?',
            'DELETE FROM users WHERE id = ?', // api_tokens go with it (ON DELETE CASCADE)
        ] as $sql) $db->prepare($sql)->execute([$userId]);
        $db->commit();
    } catch (Throwable $e) {
        $db->rollBack();
        throw $e;
    }
    foreach ($photos as $p) {
        if (proof_name_ok($p) && is_file(PROOF_DIR . "/$p") && !unlink(PROOF_DIR . "/$p")) error_log("user_delete: could not remove proof photo $p");
    }
    foreach ($public as $p) if (proof_name_ok($p) && is_file(PHOTO_DIR . "/$p") && !unlink(PHOTO_DIR . "/$p")) error_log("user_delete: could not remove photo $p");
}

/** Short fingerprint of the password hash: changing the password ends every session opened with the old one. */
function password_version(string $hash): string
{
    return substr(hash('sha256', $hash), 0, 16);
}

function current_user(): ?array
{
    if (empty($_SESSION['uid'])) return null;
    $q = db()->prepare('SELECT id, name, email, area, phone, uses, is_admin, rates_helper, listings_helper, password_hash FROM users WHERE id = ?');
    $q->execute([$_SESSION['uid']]);
    $u = $q->fetch();
    if (!$u || !hash_equals(password_version($u['password_hash']), (string)($_SESSION['pwv'] ?? ''))) {
        unset($_SESSION['uid'], $_SESSION['pwv']);
        return null;
    }
    unset($u['password_hash']);
    return $u;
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

/** Emails a one-hour reset link. Silent for unknown emails (no account enumeration); max 3 per user per hour. */
function reset_request(string $email): void
{
    $q = db()->prepare('SELECT id, name, email FROM users WHERE email = ?');
    $q->execute([strtolower(trim($email))]);
    $u = $q->fetch();
    if (!$u) return;
    $recent = db()->prepare('SELECT COUNT(*) FROM password_resets WHERE user_id = ? AND created_at > NOW() - INTERVAL 1 HOUR');
    $recent->execute([$u['id']]);
    if ((int)$recent->fetchColumn() >= 3) return;
    $token = bin2hex(random_bytes(32));
    db()->prepare('INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES (?, ?, NOW() + INTERVAL 1 HOUR)')
        ->execute([$u['id'], hash('sha256', $token)]);
    $link = APP_URL . '/reset.php?token=' . $token;
    send_mail($u['email'], t('Reset your password'), t('Hello {name},

Open this link to choose a new password. It works once and expires in 1 hour:
{link}

If you did not ask for this, you can ignore this email.', ['name' => $u['name'], 'link' => $link]));
}

/** Sets a new password if the token is valid, unused and unexpired; voids the user's other open tokens. */
function reset_complete(string $token, string $newPassword): bool
{
    if (strlen($newPassword) < 8) throw new FieldException('password', t('Password must be at least 8 characters.'));
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) return false;
    $db = db();
    $db->beginTransaction();
    try {
        $q = $db->prepare('SELECT id, user_id FROM password_resets WHERE token_hash = ? AND used_at IS NULL AND expires_at > NOW() FOR UPDATE');
        $q->execute([hash('sha256', $token)]);
        $r = $q->fetch();
        if (!$r) {
            $db->rollBack();
            return false;
        }
        $db->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($newPassword, PASSWORD_DEFAULT), $r['user_id']]);
        $db->prepare('UPDATE password_resets SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL')->execute([$r['user_id']]);
        $db->commit();
        return true;
    } catch (Throwable $e) {
        $db->rollBack();
        throw $e;
    }
}
