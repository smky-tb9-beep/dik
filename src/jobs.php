<?php
function job_create(int $userId, array $d): int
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
    $exp = (string)($d['expires_at'] ?? '');
    if (!expiry_ok($exp)) throw new InvalidArgumentException(t('Choose an end date between today and 60 days from now.'));
    db()->prepare('INSERT INTO jobs (user_id, title, employer, area, description, contact, expires_at) VALUES (?,?,?,?,?,?,?)')
        ->execute([$userId, $f['title'], $f['employer'], $f['area'], $f['description'], $f['contact'], $exp]);
    return (int)db()->lastInsertId();
}

function jobs_active(int $limit = 50): array
{
    $q = db()->prepare("SELECT * FROM jobs WHERE status = 'approved' AND expires_at >= ? ORDER BY created_at DESC, id DESC LIMIT " . max(1, $limit));
    $q->execute([date('Y-m-d')]);
    return $q->fetchAll();
}

function job_set_status(int $id, string $status): void
{
    if (!in_array($status, ['approved', 'rejected'], true)) throw new InvalidArgumentException(t('Bad status.'));
    db()->prepare('UPDATE jobs SET status = ? WHERE id = ?')->execute([$status, $id]);
}

/** The poster or an admin can take a live job down early. */
function job_remove(int $id, array $user): void
{
    post_remove('jobs', $id, $user);
}
