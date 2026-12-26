<?php
// "Blood needed" requests: shown after the admin approves them, soonest needed first, and closed by themselves at their time.

const BLOOD_MAX_DAYS = 7;
const BLOOD_MAX_OPEN = 2;

/** When blood is needed: later than now and at most 7 days ahead. */
function blood_time(array $d): string
{
    $at = notice_time($d, 'needed_at');
    if ($at === null) throw new FieldException('needed_at', t('Please choose a date and time.'));
    if ($at <= date('Y-m-d H:i:s')) throw new FieldException('needed_at', t('This time has already passed.'));
    if ($at > date('Y-m-d H:i:s', strtotime('+' . BLOOD_MAX_DAYS . ' days'))) throw new FieldException('needed_at', t('Choose a time in the next {n} days.', ['n' => BLOOD_MAX_DAYS]));
    return $at;
}

function blood_clean(array $d): array
{
    $f = ['blood_group' => (string)($d['blood_group'] ?? ''), 'bags' => (int)($d['bags'] ?? 0)];
    if (!in_array($f['blood_group'], BLOOD_GROUPS, true)) throw new FieldException('blood_group', t('Choose the blood group on the hospital slip.'));
    if ($f['bags'] < 1 || $f['bags'] > 10) throw new FieldException('bags', t('Write 1 to 10 bags.'));
    $f['needed_at'] = blood_time($d);
    foreach (['hospital' => [150, t('Please enter the hospital.')], 'area' => [100, t('Please enter the area.')], 'contact_name' => [100, t('Please enter a name.')]] as $k => [$max, $missing]) {
        $f[$k] = post_text($d, $k, $max);
        if (mb_strlen((string)$f[$k]) < 2) throw new FieldException($k, $missing);
    }
    $f += post_contact($d);
    if ($f['phone'] === null) throw new FieldException('phone', t('Add a phone number, so donors can call.'));
    $f['note'] = post_text($d, 'note', 300);
    return $f;
}

/** Stopped accounts cannot ask, and one person has at most 2 requests waiting or live. $except: the one being sent again. */
function blood_may_ask(int $userId, int $except = 0): void
{
    $q = db()->prepare("SELECT numbers_stopped, (SELECT COUNT(*) FROM blood_requests WHERE user_id = u.id AND id <> ? AND status IN ('pending','approved') AND needed_at > ?) AS open FROM users u WHERE id = ?");
    $q->execute([$except, date('Y-m-d H:i:s'), $userId]);
    $u = $q->fetch();
    if (!$u || $u['numbers_stopped']) throw new InvalidArgumentException(t('Our team has stopped this account from asking for blood.'));
    if ($u['open'] >= BLOOD_MAX_OPEN) throw new InvalidArgumentException(t('You already have {n} open requests. Close one first.', ['n' => BLOOD_MAX_OPEN]));
}

function blood_create(int $userId, array $d): int
{
    user_require_phone($userId);
    $f = blood_clean($d) + ['user_id' => $userId];
    $db = db();
    $db->beginTransaction();
    try {
        $db->prepare('SELECT id FROM users WHERE id = ? FOR UPDATE')->execute([$userId]); // a double tap cannot pass the limit
        blood_may_ask($userId);
        $db->prepare('INSERT INTO blood_requests (' . implode(',', array_keys($f)) . ') VALUES (' . implode(',', array_fill(0, count($f), '?')) . ')')->execute(array_values($f));
        $id = (int)$db->lastInsertId();
        $db->commit();
    } catch (Throwable $e) {
        $db->rollBack();
        throw $e;
    }
    return $id;
}

/** The admin's edit: anything, in any state. */
function blood_update(int $id, array $d): void
{
    $f = blood_clean($d);
    db()->prepare('UPDATE blood_requests SET ' . implode(' = ?, ', array_keys($f)) . ' = ? WHERE id = ?')->execute(array_merge(array_values($f), [$id]));
}

/** The person corrects a waiting or rejected request; it goes (back) to the queue. */
function blood_resend(int $id, int $userId, array $d): void
{
    post_resend('blood_requests', $id, $userId);
    blood_may_ask($userId, $id);
    blood_update($id, $d);
    post_requeue('blood_requests', $id);
}

/** Adds the poster's name. One request in any state; the caller decides who may see it. */
function blood_get(int $id): ?array
{
    $q = db()->prepare('SELECT r.*, u.name AS poster FROM blood_requests r JOIN users u ON u.id = r.user_id WHERE r.id = ?');
    $q->execute([$id]);
    return $q->fetch() ?: null;
}

function blood_ended(array $r): bool
{
    return $r['needed_at'] <= date('Y-m-d H:i:s');
}

function blood_live(array $r): bool
{
    return $r['status'] === 'approved' && !blood_ended($r);
}

/** Can be asked again: found, taken down, or its time has passed. */
function blood_closed(array $r): bool
{
    return in_array($r['status'], ['found', 'removed'], true) || ($r['status'] !== 'rejected' && blood_ended($r));
}

/** Live requests, soonest needed first. $giver: only those a donor of this group can usually help. */
function blood_active(int $limit = 50, ?string $giver = null): array
{
    $groups = array_values(array_filter(BLOOD_GROUPS, function ($g) use ($giver) { return $giver === null || in_array($giver, blood_givers($g), true); }));
    $q = db()->prepare("SELECT * FROM blood_requests WHERE status = 'approved' AND needed_at > ? AND blood_group IN (" . implode(',', array_fill(0, count($groups), '?')) . ") ORDER BY needed_at, id LIMIT $limit");
    $q->execute(array_merge([date('Y-m-d H:i:s')], $groups));
    return $q->fetchAll();
}

/** Requests this person can help with: only for a donor who is on the list now, never their own. */
function blood_for_donor(?array $user): array
{
    $d = $user ? donor_get((int)$user['id']) : null;
    if (!$d || donor_state($d) !== 'on') return [];
    return array_values(array_filter(blood_active(50, $d['blood_group']), function ($r) use ($user) { return (int)$r['user_id'] !== (int)$user['id']; }));
}

function blood_set_status(int $id, string $status, ?string $reason = null): void
{
    $r = blood_get($id);
    if ($status === 'approved' && $r && blood_ended($r)) throw new InvalidArgumentException(t('Its time has already passed.'));
    review_set('blood_requests', $id, $status, $reason);
}

function blood_own_live(int $id, int $userId): array
{
    $r = blood_get($id);
    if (!$r || (int)$r['user_id'] !== $userId || !blood_live($r)) throw new InvalidArgumentException(t('Only your own live request can be changed this way.'));
    return $r;
}

function blood_found(int $id, int $userId): void
{
    blood_own_live($id, $userId);
    db()->prepare("UPDATE blood_requests SET status = 'found' WHERE id = ?")->execute([$id]);
}

/** A later time needs no review: nothing else changes. */
function blood_extend(int $id, int $userId, array $d): void
{
    $r = blood_own_live($id, $userId);
    $at = blood_time($d);
    if ($at <= $r['needed_at']) throw new FieldException('needed_at', t('Choose a time after the present end.'));
    db()->prepare('UPDATE blood_requests SET needed_at = ? WHERE id = ?')->execute([$at, $id]);
}

/** "2 bags needed at DHQ Hospital"; the marks keep a name in the other language in its place. */
function blood_title(array $r): string
{
    return t((int)$r['bags'] === 1 ? '1 bag needed at {hospital}' : '{n} bags needed at {hospital}', ['n' => $r['bags'], 'hospital' => "\u{2068}" . $r['hospital'] . "\u{2069}"]);
}

/** "Needed today" */
function blood_soon(array $r): string
{
    $n = (int)round((strtotime(substr($r['needed_at'], 0, 10)) - strtotime(date('Y-m-d'))) / 86400);
    return $n <= 0 ? t('Needed today') : ($n === 1 ? t('Needed tomorrow') : t('Needed in {n} days', ['n' => $n]));
}

/** "Today, 6pm" */
function blood_when(array $r): string
{
    return notice_when(['starts_at' => $r['needed_at'], 'ends_at' => null]);
}

/** What the admin should look at before approving. */
function blood_warnings(array $r): array
{
    return preg_match('/(?<!\p{L})(?:money|paisa|paise|paisay|pese|rs|pkr|rupees?|rupay|rupaye|pay|payment|paid|price|cost|sell|buy|easypaisa|jazzcash|پیسہ|پیسے|پیسوں|روپے|روپیہ|رقم|قیمت|ادائیگی|معاوضہ|ایزی پیسہ|جاز کیش)(?!\p{L})/iu', (string)$r['note'])
        ? [t('The note talks about money. Blood cannot be sold or bought.')] : [];
}

/** Every request for the admin, newest first. */
function blood_admin(): array
{
    return db()->query('SELECT r.*, u.name AS user_name FROM blood_requests r JOIN users u ON u.id = r.user_id ORDER BY r.created_at DESC, r.id DESC')->fetchAll();
}
