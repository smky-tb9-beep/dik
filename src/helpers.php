<?php
// Listings helpers: people the admin trusts to phone or visit businesses that have no owner, and enter what they are told.

const CHECK_LATER_DAYS = 7;

/** Turns a helper right (a column of users) on for an existing account. */
function helper_add(string $email, string $right, string $adminText): void
{
    if (!in_array($right, ['rates_helper', 'listings_helper'], true)) throw new InvalidArgumentException(t('Not found.'));
    $q = db()->prepare('SELECT id, is_admin FROM users WHERE email = ?');
    $q->execute([mb_strtolower(trim($email))]);
    $u = $q->fetch();
    if (!$u) throw new FieldException('email', t('No account uses this email. Ask them to sign up first.'));
    if ($u['is_admin']) throw new FieldException('email', $adminText);
    db()->prepare("UPDATE users SET $right = 1 WHERE id = ?")->execute([$u['id']]);
}

function listing_helper_add(string $email): void
{
    helper_add($email, 'listings_helper', t('Admins can already check businesses.'));
}

function listing_helper_remove(int $userId): void
{
    db()->prepare('UPDATE users SET listings_helper = 0 WHERE id = ?')->execute([$userId]);
}

function listing_helpers(): array
{
    return db()->query('SELECT u.id, u.name, u.email, COUNT(b.id) AS checked, MAX(b.checked_at) AS last_at FROM users u
        LEFT JOIN businesses b ON b.checked_by = u.id WHERE u.listings_helper = 1 GROUP BY u.id, u.name, u.email ORDER BY u.name')->fetchAll();
}

function listing_is_helper(?array $user): bool
{
    return $user && (!empty($user['is_admin']) || !empty($user['listings_helper']));
}

/** Published and without an owner; an admin may also check one that has an owner. */
function listing_can_check(?array $user, array $b): bool
{
    return listing_is_helper($user) && $b['status'] === 'approved' && ($b['owner_id'] === null || !empty($user['is_admin']));
}

/** Saves what a helper or admin was told. All or nothing; a helper's phone number waits for the admin. */
function listing_check_save(int $id, array $user, array $post): void
{
    $how = (string)($post['how'] ?? '');
    if (!in_array($how, ['phone', 'visit'], true)) throw new FieldException('how', t('Please choose how you checked.'));
    $post = hours_post($post);
    $db = db();
    $db->beginTransaction();
    try {
        $q = $db->prepare('SELECT * FROM businesses WHERE id = ? FOR UPDATE'); // a claim approved meanwhile waits for this, or is seen here
        $q->execute([$id]);
        $b = $q->fetch();
        if (!$b || !listing_can_check($user, $b)) throw new InvalidArgumentException(t('You can no longer change this business.'));
        if (!hash_equals(details_version($id), (string)($post['version'] ?? ''))) throw new InvalidArgumentException(t('Someone changed this business meanwhile. Open it again and check what is new.'));
        $c = listing_clean($post, array_values(array_intersect(['hours', 'address'], array_keys($post))));
        $phone = trim((string)($post['phone'] ?? ''));
        $phone = $phone === '' || $phone === (string)$b['phone'] ? null : phone_clean($phone);
        if ($phone !== null && normalize_phone($phone) === $b['phone_norm']) $phone = null;
        if ($phone !== null && !empty($user['is_admin'])) $c += ['phone' => $phone, 'phone_norm' => normalize_phone($phone)];
        details_save($id, $b['category'], details_clean($b['category'], $post));
        $c += ['checked_at' => date('Y-m-d H:i:s'), 'checked_how' => $how, 'checked_by' => (int)$user['id'], 'later_until' => null];
        if ($b['source'] === 'osm' || $b['source'] === 'overture') $c['source'] = 'admin'; // imports skip it from now on
        $db->prepare('UPDATE businesses SET ' . implode(', ', array_map(function ($k) { return "$k = ?"; }, array_keys($c))) . ' WHERE id = ?')
            ->execute(array_merge(array_values($c), [$id]));
        if ($phone !== null && empty($user['is_admin'])) {
            $db->prepare("DELETE FROM suggestions WHERE business_id = ? AND user_id = ? AND status = 'pending'")->execute([$id, $user['id']]);
            suggestion_create($id, ['phone' => $phone], (int)$user['id']);
        }
        $db->commit();
    } catch (Throwable $e) {
        $db->rollBack();
        throw $e;
    }
}

/** "No answer, later": to the end of the list for a week. */
function listing_check_later(int $id, array $user): void
{
    $b = listing_get($id);
    if (!$b || !listing_can_check($user, $b)) throw new InvalidArgumentException(t('You can no longer change this business.'));
    db()->prepare('UPDATE businesses SET later_until = CURDATE() + INTERVAL ' . CHECK_LATER_DAYS . ' DAY WHERE id = ?')->execute([$id]);
}

/** WHERE for a tab of the helper's list: never checked, checked over 6 months ago, last checked by me. */
function listing_check_where(string $tab, array $user): string
{
    return "status = 'approved' AND owner_id IS NULL AND " . ([
        'old' => "checked_at < '" . date('Y-m-d', strtotime('-6 months')) . "'",
        'mine' => 'checked_by = ' . (int)$user['id'],
    ][$tab] ?? 'checked_at IS NULL');
}

/** Those with a phone first: they can be done by calling. */
function listings_to_check(array $user, string $tab = 'never', ?string $category = null, ?string $area = null, int $page = 1, int $perPage = 20): array
{
    $where = listing_check_where($tab, $user);
    $args = [];
    foreach (['category' => $category, 'area' => $area] as $k => $v) {
        if ((string)$v === '') continue;
        $where .= " AND $k = ?";
        $args[] = $v;
    }
    $count = db()->prepare("SELECT COUNT(*) FROM businesses WHERE $where");
    $count->execute($args);
    $q = db()->prepare("SELECT * FROM businesses WHERE $where ORDER BY " . ($tab === 'mine' ? 'checked_at DESC' : "COALESCE(later_until > CURDATE(), 0), COALESCE(phone, '') = '', name")
        . ", id LIMIT $perPage OFFSET " . (max(1, $page) - 1) * $perPage);
    $q->execute($args);
    return ['items' => $q->fetchAll(), 'total' => (int)$count->fetchColumn()];
}

function listings_to_check_counts(array $user): array
{
    $out = [];
    foreach (['never', 'old', 'mine'] as $tab) $out[$tab] = (int)db()->query('SELECT COUNT(*) FROM businesses WHERE ' . listing_check_where($tab, $user))->fetchColumn();
    return $out;
}

/** Areas that have something to check, for the list's filter. */
function listing_check_areas(array $user, string $tab): array
{
    return db()->query('SELECT DISTINCT area FROM businesses WHERE ' . listing_check_where($tab, $user) . " AND COALESCE(area, '') <> '' ORDER BY area")->fetchAll(PDO::FETCH_COLUMN);
}
