<?php
const BLOOD_GROUPS = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'];

/** Creates or updates the user's own donor entry (one per user). */
function donor_save(int $userId, array $d): void
{
    $group = (string)($d['blood_group'] ?? '');
    if (!in_array($group, BLOOD_GROUPS, true)) throw new InvalidArgumentException(t('Please choose your blood group.'));
    $area = trim((string)($d['area'] ?? ''));
    if ($area === '' || mb_strlen($area) > 100) throw new InvalidArgumentException(t('Please enter the area.'));
    $phone = trim((string)($d['phone'] ?? ''));
    if (normalize_phone($phone) === null || mb_strlen($phone) > 30) throw new InvalidArgumentException(t('Please enter a valid phone number.'));
    $last = trim((string)($d['last_donated'] ?? ''));
    if ($last !== '') {
        $dt = DateTime::createFromFormat('!Y-m-d', $last);
        if (!$dt || $dt->format('Y-m-d') !== $last || $last > date('Y-m-d')) throw new InvalidArgumentException(t('Last donation date cannot be in the future.'));
    }
    $available = !empty($d['available']) ? 1 : 0;
    db()->prepare('INSERT INTO donors (user_id, blood_group, area, phone, available, last_donated) VALUES (?,?,?,?,?,?)
        ON DUPLICATE KEY UPDATE blood_group = VALUES(blood_group), area = VALUES(area), phone = VALUES(phone),
        available = VALUES(available), last_donated = VALUES(last_donated)')
        ->execute([$userId, $group, $area, $phone, $available, $last === '' ? null : $last]);
}

function donor_get(int $userId): ?array
{
    $q = db()->prepare('SELECT * FROM donors WHERE user_id = ?');
    $q->execute([$userId]);
    return $q->fetch() ?: null;
}

function donor_delete(int $userId): void
{
    db()->prepare('DELETE FROM donors WHERE user_id = ?')->execute([$userId]);
}

/** Available donors; matching area first, then those who donated longest ago (or never). */
function donors_search(?string $group, ?string $area): array
{
    $where = ['d.available = 1', 'd.hidden = 0'];
    $args = [];
    if ($group !== null && in_array($group, BLOOD_GROUPS, true)) {
        $where[] = 'd.blood_group = ?';
        $args[] = $group;
    }
    $area = trim((string)$area);
    $areaOrder = '0';
    if ($area !== '') {
        $areaOrder = 'd.area LIKE ?';
        array_unshift($args, '%' . addcslashes($area, '\\%_') . '%');
    }
    $q = db()->prepare("SELECT d.*, u.name, ($areaOrder) AS area_match FROM donors d JOIN users u ON u.id = d.user_id
        WHERE " . implode(' AND ', $where) . ' ORDER BY area_match DESC, d.last_donated IS NOT NULL, d.last_donated ASC, d.id LIMIT 200');
    $q->execute($args);
    return $q->fetchAll();
}

/** State of the "available" box: what was just submitted, else the saved value, else ticked for a new donor. */
function donor_form_available(array $post, ?array $mine): bool
{
    if ($post) return !empty($post['available']);
    return !$mine || !empty($mine['available']);
}

/** Admin: hide a fake or abusive donor entry (or restore it). The donor's own "available" setting is untouched. */
function donor_set_hidden(int $donorId, bool $hidden): void
{
    db()->prepare('UPDATE donors SET hidden = ? WHERE id = ?')->execute([$hidden ? 1 : 0, $donorId]);
}

/** Admin: every donor, hidden ones included. */
function donors_admin(): array
{
    return db()->query('SELECT d.*, u.name FROM donors d JOIN users u ON u.id = d.user_id ORDER BY u.name, d.id')->fetchAll();
}
