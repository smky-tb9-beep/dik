<?php
/** Validates a job (create and admin edit share these rules). */
function job_clean(array $d): array
{
    $f = [];
    $rules = ['title' => [5, 150, t('Job title must be 5–150 characters.')], 'employer' => [2, 150, t('Please enter the employer or shop name.')],
        'area' => [2, 100, t('Please enter the area.')], 'description' => [20, 3000, t('Please describe the job (at least 20 characters).')],
        'contact' => [5, 150, t('Please enter a phone number or other way to apply.')]];
    foreach ($rules as $k => [$min, $max, $msg]) {
        $f[$k] = trim((string)($d[$k] ?? ''));
        $len = mb_strlen($f[$k]);
        if ($len < $min || $len > $max) throw new InvalidArgumentException($msg);
    }
    $f['expires_at'] = (string)($d['expires_at'] ?? '');
    if (!expiry_ok($f['expires_at'])) throw new InvalidArgumentException(t('Choose an end date between today and 60 days from now.'));
    return $f;
}

function job_create(int $userId, array $d): int
{
    $f = job_clean($d);
    user_require_phone($userId);
    db()->prepare('INSERT INTO jobs (user_id, title, employer, area, description, contact, expires_at) VALUES (?,?,?,?,?,?,?)')
        ->execute([$userId, $f['title'], $f['employer'], $f['area'], $f['description'], $f['contact'], $f['expires_at']]);
    return (int)db()->lastInsertId();
}

function job_update(int $id, array $d): void
{
    $f = job_clean($d);
    $q = db()->prepare('SELECT 1 FROM jobs WHERE id = ?');
    $q->execute([$id]);
    if (!$q->fetch()) throw new InvalidArgumentException(t('Not found.'));
    db()->prepare('UPDATE jobs SET title = ?, employer = ?, area = ?, description = ?, contact = ?, expires_at = ? WHERE id = ?')
        ->execute([$f['title'], $f['employer'], $f['area'], $f['description'], $f['contact'], $f['expires_at'], $id]);
}

function jobs_active(int $limit = 50): array
{
    $q = db()->prepare("SELECT *, COALESCE(promoted_until >= ?, 0) AS sponsored FROM jobs WHERE status = 'approved' AND expires_at >= ? ORDER BY sponsored DESC, created_at DESC, id DESC LIMIT " . max(1, $limit));
    $q->execute([date('Y-m-d'), date('Y-m-d')]);
    return $q->fetchAll();
}

function job_set_status(int $id, string $status, ?string $reason = null): void
{
    review_set('jobs', $id, $status, $reason);
}

/** The poster corrects a waiting or rejected job; it goes (back) to the queue. */
function job_resend(int $id, int $userId, array $d): void
{
    post_resend('jobs', $id, $userId);
    job_update($id, $d);
    post_requeue('jobs', $id);
}

/** The poster or an admin can take a live job down early. */
function job_remove(int $id, array $user): void
{
    post_remove('jobs', $id, $user);
}
