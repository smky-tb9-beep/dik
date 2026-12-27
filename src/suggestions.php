<?php
// Visitor corrections to a listing. Nothing on the listing changes until the admin applies one.

/** $userId: the helper who sent it; visitors send without a name. */
function suggestion_create(int $businessId, array $d, ?int $userId = null): int
{
    $q = db()->prepare("SELECT 1 FROM businesses WHERE id = ? AND status = 'approved'");
    $q->execute([$businessId]);
    if (!$q->fetch()) throw new InvalidArgumentException(t('Not found.'));
    $f = [];
    foreach (['phone' => 30, 'hours' => 255, 'address' => 255, 'note' => 500] as $k => $max) {
        $v = trim((string)($d[$k] ?? ''));
        $f[$k] = $v === '' ? null : mb_substr($v, 0, $max);
    }
    $closed = !empty($d['closed']) ? 1 : 0;
    if (!$closed && !array_filter($f)) throw new InvalidArgumentException(t('Please fill in at least one field.'));
    if ($f['phone'] !== null) $f['phone'] = phone_clean($f['phone']);
    if ($f['hours'] !== null) $f['hours'] = hours_clean($f['hours']);
    db()->prepare('INSERT INTO suggestions (business_id, phone, hours, address, closed, note, user_id) VALUES (?,?,?,?,?,?,?)')
        ->execute([$businessId, $f['phone'], $f['hours'], $f['address'], $closed, $f['note'], $userId]);
    return (int)db()->lastInsertId();
}

/** Pending corrections, oldest first, with the listing's current values (current_*) for side-by-side review. */
function suggestions_pending(): array
{
    return db()->query("SELECT s.*, b.name AS business_name, b.phone AS current_phone, b.hours AS current_hours,
        b.address AS current_address, b.status AS current_status, u.name AS helper_name FROM suggestions s JOIN businesses b ON b.id = s.business_id LEFT JOIN users u ON u.id = s.user_id
        WHERE s.status = 'pending' ORDER BY s.created_at, s.id")->fetchAll();
}

/** Copies only the filled fields (same validation as an admin edit); "closed" hides the listing. */
function suggestion_apply(int $id): void
{
    $q = db()->prepare("SELECT * FROM suggestions WHERE id = ? AND status = 'pending'");
    $q->execute([$id]);
    $s = $q->fetch();
    if (!$s) throw new InvalidArgumentException(t('Not found.'));
    $fields = array_filter(['phone' => $s['phone'], 'hours' => $s['hours'], 'address' => $s['address']], function ($v) { return $v !== null; });
    if ($fields) listing_admin_update((int)$s['business_id'], $fields);
    if ($s['closed']) listing_set_status((int)$s['business_id'], 'rejected');
    db()->prepare("UPDATE suggestions SET status = 'applied' WHERE id = ?")->execute([$id]);
}

function suggestion_dismiss(int $id): void
{
    db()->prepare("UPDATE suggestions SET status = 'dismissed' WHERE id = ? AND status = 'pending'")->execute([$id]);
}
