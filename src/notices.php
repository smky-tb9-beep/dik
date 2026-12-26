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
    if (mb_strlen($title) < 5 || mb_strlen($title) > 150) throw new FieldException('title', t('Title must be 5–150 characters.'));
    if (mb_strlen($body) < 10 || mb_strlen($body) > 2000) throw new FieldException('body', t('Notice text must be 10–2000 characters.'));
    if (!expiry_ok($expiresAt)) {
        throw new FieldException('expires_at', t('Choose an end date between today and 60 days from now.'));
    }
    return ['title' => $title, 'body' => $body, 'expires_at' => $expiresAt];
}

function notice_create(int $userId, string $title, string $body, string $expiresAt): int
{
    $n = notice_clean($title, $body, $expiresAt);
    user_require_phone($userId);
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
    $rows = db()->query("SELECT p.*, u.name AS user_name FROM $table p JOIN users u ON u.id = p.user_id ORDER BY p.created_at DESC, p.id DESC")->fetchAll();
    return $table === 'jobs' ? jobs_attach($rows) : $rows;
}

function notices_active(int $limit = 20): array
{
    // today's date comes from PHP (Asia/Karachi), not the DB server's clock
    $q = db()->prepare("SELECT n.*, u.name AS poster, COALESCE(n.promoted_until >= ?, 0) AS sponsored FROM notices n JOIN users u ON u.id = n.user_id
        WHERE n.status = 'approved' AND n.expires_at >= ? ORDER BY sponsored DESC, n.created_at DESC, n.id DESC LIMIT " . max(1, $limit));
    $q->execute([date('Y-m-d'), date('Y-m-d')]);
    return $q->fetchAll();
}

function notice_set_status(int $id, string $status, ?string $reason = null): void
{
    review_set('notices', $id, $status, $reason);
}

/** The poster corrects a waiting or rejected notice; it goes (back) to the queue. */
function notice_resend(int $id, int $userId, string $title, string $body, string $expiresAt): void
{
    post_resend('notices', $id, $userId);
    notice_update($id, $title, $body, $expiresAt);
    post_requeue('notices', $id);
}

function notice_remove(int $id, array $user): void
{
    post_remove('notices', $id, $user);
}

/** A person's own jobs or notices, newest first ($table is a fixed name from code, never user input). */
function posts_by_user(string $table, int $userId): array
{
    $q = db()->prepare("SELECT * FROM $table WHERE user_id = ? ORDER BY created_at DESC, id DESC");
    $q->execute([$userId]);
    return $q->fetchAll();
}

/** Stops unless the post is the person's own and still waiting or rejected: a live post could be changed after approval. */
function post_resend(string $table, int $id, int $userId): void
{
    $q = db()->prepare("SELECT 1 FROM $table WHERE id = ? AND user_id = ? AND status IN ('pending','rejected')");
    $q->execute([$id, $userId]);
    if (!$q->fetch()) throw new InvalidArgumentException(t('Only your own post that is waiting or not accepted can be changed.'));
}

function post_requeue(string $table, int $id): void
{
    db()->prepare("UPDATE $table SET created_at = IF(status = 'rejected', NOW(), created_at), status = 'pending', reject_reason = NULL WHERE id = ?")->execute([$id]);
}

/** Shared by jobs and notices ($table is a fixed name from code, never user input). An admin's take-down counts as rejected. */
function post_remove(string $table, int $id, array $user): void
{
    $q = db()->prepare("SELECT user_id FROM $table WHERE id = ?");
    $q->execute([$id]);
    $owner = $q->fetchColumn();
    if ($owner === false || ((int)$owner !== (int)$user['id'] && empty($user['is_admin']))) {
        throw new InvalidArgumentException(t('You can only remove your own post.'));
    }
    db()->prepare("UPDATE $table SET status = ? WHERE id = ?")->execute([(int)$owner === (int)$user['id'] ? 'removed' : 'rejected', $id]);
}
