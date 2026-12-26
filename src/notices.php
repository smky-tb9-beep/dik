<?php
/** A real Y-m-d date from today up to $maxDays ahead (Asia/Karachi). Shared by notices and jobs. */
function expiry_ok(string $date, int $maxDays = 60): bool
{
    $d = DateTime::createFromFormat('!Y-m-d', $date);
    return $d && $d->format('Y-m-d') === $date && $date >= date('Y-m-d') && $date <= date('Y-m-d', strtotime("+$maxDays days"));
}

/** Validates a notice (create and admin edit share these rules). */
function notice_clean(string $title, string $body, string $expiresAt): array
{
    $title = trim($title);
    $body = trim($body);
    if (mb_strlen($title) < 5 || mb_strlen($title) > 150) throw new InvalidArgumentException(t('Title must be 5–150 characters.'));
    if (mb_strlen($body) < 10 || mb_strlen($body) > 2000) throw new InvalidArgumentException(t('Notice text must be 10–2000 characters.'));
    if (!expiry_ok($expiresAt)) {
        throw new InvalidArgumentException(t('Choose an end date between today and 60 days from now.'));
    }
    return ['title' => $title, 'body' => $body, 'expires_at' => $expiresAt];
}

function notice_create(int $userId, string $title, string $body, string $expiresAt): int
{
    $n = notice_clean($title, $body, $expiresAt);
    db()->prepare('INSERT INTO notices (user_id, title, body, expires_at) VALUES (?,?,?,?)')->execute([$userId, $n['title'], $n['body'], $n['expires_at']]);
    return (int)db()->lastInsertId();
}

function notice_update(int $id, string $title, string $body, string $expiresAt): void
{
    $n = notice_clean($title, $body, $expiresAt);
    $q = db()->prepare('SELECT 1 FROM notices WHERE id = ?');
    $q->execute([$id]);
    if (!$q->fetch()) throw new InvalidArgumentException(t('Not found.'));
    db()->prepare('UPDATE notices SET title = ?, body = ?, expires_at = ? WHERE id = ?')->execute([$n['title'], $n['body'], $n['expires_at'], $id]);
}

/** Every job or notice for the admin, newest first. $table must be 'jobs' or 'notices'; anything else gives []. */
function admin_posts(string $table): array
{
    if (!in_array($table, ['jobs', 'notices'], true)) return [];
    return db()->query("SELECT p.*, u.name AS user_name FROM $table p JOIN users u ON u.id = p.user_id ORDER BY p.created_at DESC, p.id DESC")->fetchAll();
}

function notices_active(int $limit = 20): array
{
    // today's date comes from PHP (Asia/Karachi), not the DB server's clock
    $q = db()->prepare("SELECT n.*, u.name AS poster, COALESCE(n.promoted_until >= ?, 0) AS sponsored FROM notices n JOIN users u ON u.id = n.user_id
        WHERE n.status = 'approved' AND n.expires_at >= ? ORDER BY sponsored DESC, n.created_at DESC, n.id DESC LIMIT " . max(1, $limit));
    $q->execute([date('Y-m-d'), date('Y-m-d')]);
    return $q->fetchAll();
}

function notice_set_status(int $id, string $status): void
{
    if (!in_array($status, ['approved', 'rejected'], true)) throw new InvalidArgumentException(t('Bad status.'));
    db()->prepare('UPDATE notices SET status = ? WHERE id = ?')->execute([$status, $id]);
}

function notice_remove(int $id, array $user): void
{
    post_remove('notices', $id, $user);
}

/** Shared by jobs and notices ($table is a fixed name from code, never user input). */
function post_remove(string $table, int $id, array $user): void
{
    $q = db()->prepare("SELECT user_id FROM $table WHERE id = ?");
    $q->execute([$id]);
    $owner = $q->fetchColumn();
    if ($owner === false || ((int)$owner !== (int)$user['id'] && empty($user['is_admin']))) {
        throw new InvalidArgumentException(t('You can only remove your own post.'));
    }
    db()->prepare("UPDATE $table SET status = 'rejected' WHERE id = ?")->execute([$id]);
}
