<?php
/** A real Y-m-d date from today up to $maxDays ahead (Asia/Karachi). Shared by notices and jobs. */
function expiry_ok(string $date, int $maxDays = 60): bool
{
    $d = DateTime::createFromFormat('!Y-m-d', $date);
    return $d && $d->format('Y-m-d') === $date && $date >= date('Y-m-d') && $date <= date('Y-m-d', strtotime("+$maxDays days"));
}

function notice_create(int $userId, string $title, string $body, string $expiresAt): int
{
    $title = trim($title);
    $body = trim($body);
    if (mb_strlen($title) < 5 || mb_strlen($title) > 150) throw new InvalidArgumentException(t('Title must be 5–150 characters.'));
    if (mb_strlen($body) < 10 || mb_strlen($body) > 2000) throw new InvalidArgumentException(t('Notice text must be 10–2000 characters.'));
    if (!expiry_ok($expiresAt)) {
        throw new InvalidArgumentException(t('Choose an end date between today and 60 days from now.'));
    }
    db()->prepare('INSERT INTO notices (user_id, title, body, expires_at) VALUES (?,?,?,?)')->execute([$userId, $title, $body, $expiresAt]);
    return (int)db()->lastInsertId();
}

function notices_active(int $limit = 20): array
{
    // today's date comes from PHP (Asia/Karachi), not the DB server's clock
    $q = db()->prepare("SELECT n.*, u.name AS poster FROM notices n JOIN users u ON u.id = n.user_id
        WHERE n.status = 'approved' AND n.expires_at >= ? ORDER BY n.created_at DESC, n.id DESC LIMIT " . max(1, $limit));
    $q->execute([date('Y-m-d')]);
    return $q->fetchAll();
}

function notice_set_status(int $id, string $status): void
{
    if (!in_array($status, ['approved', 'rejected'], true)) throw new InvalidArgumentException(t('Bad status.'));
    db()->prepare('UPDATE notices SET status = ? WHERE id = ?')->execute([$status, $id]);
}
