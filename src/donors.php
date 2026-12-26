<?php
const BLOOD_GROUPS = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'];

const DONOR_REST_DAYS = 84;     // 12 weeks between donations (Punjab Blood Transfusion Authority)
const DONOR_CONFIRM_DAYS = 180; // then we ask "Can you still give blood?"
const DONOR_OPENS_A_DAY = 20;

/** Groups that can usually give red cells to this patient: the same group first, O- last. The hospital always tests and decides. */
function blood_givers(string $patient): array
{
    $signs = substr($patient, -1) === '+' ? ['+', '-'] : ['-'];
    $out = [];
    foreach (['O' => ['O'], 'A' => ['A', 'O'], 'B' => ['B', 'O'], 'AB' => ['AB', 'A', 'B', 'O']][substr($patient, 0, -1)] as $abo) foreach ($signs as $s) $out[] = $abo . $s;
    return $out;
}

/** The latest last donation and the oldest confirmation a listed donor can have. */
function donor_limits(): array
{
    return [date('Y-m-d', strtotime('-' . DONOR_REST_DAYS . ' days')), date('Y-m-d', strtotime('-' . DONOR_CONFIRM_DAYS . ' days'))];
}

/** Why a donor is or is not on the list: on, hidden, pending, rejected, away (not available), rest (gave lately), ask (must confirm). donor_on_list() is the same rule in SQL. */
function donor_state(array $d): string
{
    [$gave, $confirmed] = donor_limits();
    if ($d['hidden']) return 'hidden';
    if ($d['status'] !== 'approved') return $d['status'];
    if (!$d['available']) return 'away';
    if ($d['last_donated'] !== null && $d['last_donated'] > $gave) return 'rest';
    return $d['confirmed_at'] < $confirmed ? 'ask' : 'on';
}

/** SQL condition and its values for donors who are on the list; with a patient's group, only those who can usually give to it. */
function donor_on_list(?string $patient = null): array
{
    $groups = in_array($patient, BLOOD_GROUPS, true) ? blood_givers($patient) : BLOOD_GROUPS;
    return ["d.status = 'approved' AND d.available = 1 AND d.hidden = 0 AND (d.last_donated IS NULL OR d.last_donated <= ?) AND d.confirmed_at >= ? AND d.blood_group IN ("
        . implode(',', array_fill(0, count($groups), '?')) . ')', array_merge(donor_limits(), $groups)];
}

function donor_times(): array
{
    return ['any' => t('Any time'), 'day' => t('Day (8am to 6pm)'), 'evening' => t('Evening (6pm to 11pm)')];
}

/**
 * Creates or updates the user's own donor entry (one per user). New entries, resent ones, and a new blood group, phone or
 * WhatsApp wait for the admin. The two ticks (healthy, agree) are asked once; app 1.2 cannot ask them, so it sends neither key.
 */
function donor_save(int $userId, array $d): void
{
    $group = (string)($d['blood_group'] ?? '');
    if (!in_array($group, BLOOD_GROUPS, true)) throw new FieldException('blood_group', t('Please choose your blood group.'));
    $area = trim((string)($d['area'] ?? ''));
    if ($area === '' || mb_strlen($area) > 100) throw new FieldException('area', t('Please enter the area.'));
    $phone = phone_clean((string)($d['phone'] ?? ''));
    $last = trim((string)($d['last_donated'] ?? ''));
    if ($last !== '') {
        $dt = DateTime::createFromFormat('!Y-m-d', $last);
        if (!$dt || $dt->format('Y-m-d') !== $last || $last > date('Y-m-d')) throw new FieldException('last_donated', t('Last donation date cannot be in the future.'));
    }
    $available = !empty($d['available']) ? 1 : 0;
    $old = donor_get($userId);
    if (!$old) user_require_phone($userId);
    $whatsapp = array_key_exists('whatsapp', $d) ? post_contact(['whatsapp' => $d['whatsapp']])['whatsapp'] : ($old['whatsapp'] ?? null);
    $time = (string)($d['best_time'] ?? $old['best_time'] ?? 'any');
    if (!isset(donor_times()[$time])) $time = 'any';
    $agreed = $old['agreed_at'] ?? null;
    if ($agreed === null && (isset($d['healthy']) || isset($d['agree']))) {
        if (empty($d['healthy'])) throw new FieldException('healthy', t('Only people who can say yes to this can be listed.'));
        if (empty($d['agree'])) throw new FieldException('agree', t('We need your agreement to show your name in the list.'));
        $agreed = date('Y-m-d H:i:s');
    }
    if (!$old && $agreed === null) throw new InvalidArgumentException(t('Please update the app, or open our website, to become a donor.'));
    $keep = $old && $old['status'] === 'approved' && $old['blood_group'] === $group && normalize_phone($old['phone']) === normalize_phone($phone)
        && normalize_phone($old['whatsapp']) === normalize_phone($whatsapp);
    db()->prepare('INSERT INTO donors (user_id, blood_group, area, phone, whatsapp, best_time, available, last_donated, agreed_at, confirmed_at, status) VALUES (?,?,?,?,?,?,?,?,?,?,?)
        ON DUPLICATE KEY UPDATE blood_group = VALUES(blood_group), area = VALUES(area), phone = VALUES(phone), whatsapp = VALUES(whatsapp), best_time = VALUES(best_time),
        available = VALUES(available), last_donated = VALUES(last_donated), agreed_at = VALUES(agreed_at), confirmed_at = VALUES(confirmed_at), status = VALUES(status), reject_reason = NULL')
        ->execute([$userId, $group, $area, $phone, $whatsapp, $time, $available, $last === '' ? null : $last, $agreed, date('Y-m-d H:i:s'), $keep ? 'approved' : 'pending']);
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

/** The answer to "Can you still give blood?". No takes the donor off the list until they say yes. */
function donor_confirm(int $userId, bool $yes): void
{
    db()->prepare('UPDATE donors SET available = ?, confirmed_at = ? WHERE user_id = ?')->execute([(int)$yes, date('Y-m-d H:i:s'), $userId]);
}

/** Gave blood today: off the list for 12 weeks, then back by itself. */
function donor_gave(int $userId): void
{
    db()->prepare('UPDATE donors SET last_donated = ?, confirmed_at = ? WHERE user_id = ?')->execute([date('Y-m-d'), date('Y-m-d H:i:s'), $userId]);
}

/** Donors who can give now. $patient: the patient's group, same group first; then a matching area, then who gave longest ago or never. */
function donors_search(?string $patient, ?string $area, int $page = 1, int $perPage = 20): array
{
    donors_tidy();
    [$where, $args] = donor_on_list($patient);
    $by = '';
    $order = [];
    if (in_array($patient, BLOOD_GROUPS, true)) {
        $order = blood_givers($patient);
        $by = 'FIELD(d.blood_group' . str_repeat(', ?', count($order)) . '), ';
    }
    $area = trim((string)$area);
    if ($area !== '') {
        $by .= 'd.area LIKE ? DESC, ';
        $order[] = '%' . addcslashes($area, '\\%_') . '%';
    }
    $q = db()->prepare("SELECT d.*, u.name FROM donors d JOIN users u ON u.id = d.user_id WHERE $where
        ORDER BY {$by}d.last_donated IS NOT NULL, d.last_donated, d.id LIMIT $perPage OFFSET " . (max(1, $page) - 1) * $perPage);
    $q->execute(array_merge($args, $order));
    return $q->fetchAll();
}

function donors_count(?string $patient = null): int
{
    [$where, $args] = donor_on_list($patient);
    $q = db()->prepare("SELECT COUNT(*) FROM donors d WHERE $where");
    $q->execute($args);
    return (int)$q->fetchColumn();
}

/** What we promise to forget: who opened a number and finished reports after 90 days, closed blood requests after 30. */
function donors_tidy(): void
{
    $db = db();
    $db->prepare('DELETE FROM donor_opens WHERE opened_on < ?')->execute([date('Y-m-d', strtotime('-90 days'))]);
    $db->exec("DELETE FROM donor_reports WHERE status = 'done' AND created_at < NOW() - INTERVAL 90 DAY");
    $db->prepare("DELETE FROM blood_requests WHERE needed_at < ? OR (status IN ('found','removed') AND updated_at < NOW() - INTERVAL 30 DAY)")->execute([date('Y-m-d H:i:s', strtotime('-30 days'))]);
}

/** Gives one donor's number to a member and remembers it. The same donor again that day does not count; admins have no limit. */
function donor_open(int $donorId, array $user): array
{
    $db = db();
    $uid = (int)$user['id'];
    [$where, $args] = donor_on_list();
    $q = $db->prepare("SELECT d.user_id, d.phone, d.whatsapp, d.best_time FROM donors d WHERE d.id = ? AND $where");
    $q->execute(array_merge([$donorId], $args));
    $d = $q->fetch();
    if (!$d) throw new InvalidArgumentException(t('This donor is not on the list right now.'));
    if (empty($user['is_admin']) && (int)$d['user_id'] !== $uid) {
        $db->beginTransaction();
        try {
            $q = $db->prepare('SELECT numbers_stopped FROM users WHERE id = ? FOR UPDATE'); // two taps at once cannot both take the last place
            $q->execute([$uid]);
            if ($q->fetchColumn()) throw new InvalidArgumentException(t('Our team has stopped this account from opening donor numbers.'));
            $q = $db->prepare('SELECT COUNT(*), COALESCE(SUM(donor_id = ?), 0) FROM donor_opens WHERE user_id = ? AND opened_on = ?');
            $q->execute([$donorId, $uid, date('Y-m-d')]);
            [$n, $again] = $q->fetch(PDO::FETCH_NUM);
            if (!$again && $n >= DONOR_OPENS_A_DAY) throw new InvalidArgumentException(t('You have opened {n} numbers today. Please try again tomorrow, or ask for blood.', ['n' => DONOR_OPENS_A_DAY]));
            if (!$again) $db->prepare('INSERT INTO donor_opens (donor_id, user_id, opened_on) VALUES (?,?,?)')->execute([$donorId, $uid, date('Y-m-d')]);
            $db->commit();
        } catch (Throwable $e) {
            $db->rollBack();
            throw $e;
        }
    }
    unset($d['user_id']);
    return $d;
}

/** Ids of donors whose number this person has opened: today, or ever (we remember 90 days). */
function donor_opened(int $userId, bool $today = true): array
{
    $q = db()->prepare('SELECT DISTINCT o.donor_id FROM donor_opens o JOIN users u ON u.id = o.user_id AND u.numbers_stopped = 0 WHERE o.user_id = ? AND o.opened_on >= ?');
    $q->execute([$userId, $today ? date('Y-m-d') : '2000-01-01']);
    return array_map('intval', $q->fetchAll(PDO::FETCH_COLUMN));
}

/** How many people opened this donor's number in the last 30 days. */
function donor_open_count(int $donorId): int
{
    $q = db()->prepare('SELECT COUNT(DISTINCT user_id) FROM donor_opens WHERE donor_id = ? AND opened_on > ?');
    $q->execute([$donorId, date('Y-m-d', strtotime('-30 days'))]);
    return (int)$q->fetchColumn();
}

/** What can be reported: about a donor, or about a caller. */
function report_reasons(string $kind): array
{
    return $kind === 'donor' ? ['number' => t('The number does not work'), 'not_donor' => t('This person is not a donor'), 'money' => t('Asked for money'), 'other' => t('Something else')]
        : ['money' => t('Asked for money'), 'rude' => t('Was rude'), 'no_need' => t('There was no real need'), 'other' => t('Something else')];
}

/** One open report per person about the same donor or the same caller. */
function report_save(string $kind, int $donorId, int $userId, ?string $phone, array $d): void
{
    $reason = (string)($d['reason'] ?? '');
    if (!isset(report_reasons($kind)[$reason])) throw new FieldException('reason', t('Choose what happened.'));
    $note = post_text($d, 'note', 300);
    $q = db()->prepare("SELECT 1 FROM donor_reports WHERE status = 'pending' AND kind = ? AND donor_id = ? AND user_id = ? AND phone <=> ?");
    $q->execute([$kind, $donorId, $userId, $phone]);
    if ($q->fetch()) throw new InvalidArgumentException(t('You have already reported this. Our team will look at it.'));
    db()->prepare('INSERT INTO donor_reports (kind, donor_id, user_id, phone, reason, note) VALUES (?,?,?,?,?,?)')->execute([$kind, $donorId, $userId, $phone, $reason, $note]);
}

/** A problem with a donor; only from someone who opened that donor's number. */
function donor_report(int $donorId, int $userId, array $d): void
{
    if (!in_array($donorId, donor_opened($userId, false), true)) throw new InvalidArgumentException(t('You can report a donor only after opening the number.'));
    report_save('donor', $donorId, $userId, null, $d);
}

/** A donor reports someone who called them. */
function caller_report(int $userId, array $d): void
{
    $donor = donor_get($userId);
    if (!$donor) throw new InvalidArgumentException(t('Not found.'));
    report_save('caller', (int)$donor['id'], $userId, phone_clean((string)($d['phone'] ?? '')), $d);
}

/** Members with this number who opened this donor's number: the people a caller report can be about. */
function report_accounts(int $donorId, ?string $phone): array
{
    $q = db()->prepare('SELECT DISTINCT u.id, u.name, u.email, u.phone FROM donor_opens o JOIN users u ON u.id = o.user_id WHERE o.donor_id = ? AND u.is_admin = 0');
    $q->execute([$donorId]);
    return array_values(array_filter($q->fetchAll(), function ($u) use ($phone) { return $phone !== null && normalize_phone($u['phone']) === normalize_phone($phone); }));
}

/** Open reports for the admin, oldest first; several people about one donor are one item. */
function reports_pending(): array
{
    $out = [];
    foreach (db()->query("SELECT r.*, d.blood_group, d.phone AS donor_phone, o.name AS donor_name, u.name AS user_name, u.email AS user_email, u.phone AS user_phone, u.uses AS user_uses
        FROM donor_reports r JOIN donors d ON d.id = r.donor_id JOIN users o ON o.id = d.user_id JOIN users u ON u.id = r.user_id WHERE r.status = 'pending' ORDER BY r.created_at, r.id") as $r) {
        $key = $r['kind'] === 'donor' ? 'd' . $r['donor_id'] : 'c' . $r['id'];
        $out[$key] = $out[$key] ?? $r + ['said' => []];
        $out[$key]['said'][] = [$r['reason'], $r['note']];
    }
    return array_values($out);
}

/** The admin's answer. $act on a donor report hides the donor; on a caller report it stops the matching accounts. */
function report_decide(int $id, bool $act): void
{
    $q = db()->prepare("SELECT * FROM donor_reports WHERE id = ? AND status = 'pending'");
    $q->execute([$id]);
    $r = $q->fetch();
    if (!$r) throw new InvalidArgumentException(t('Not found.'));
    if ($act && $r['kind'] === 'donor') donor_set_hidden((int)$r['donor_id'], true);
    if ($act && $r['kind'] === 'caller') {
        $who = report_accounts((int)$r['donor_id'], $r['phone']);
        if (!$who) throw new InvalidArgumentException(t('No account with this number opened the donor\'s number.'));
        foreach ($who as $u) user_stop((int)$u['id'], true);
    }
    if ($r['kind'] === 'donor') db()->prepare("UPDATE donor_reports SET status = 'done' WHERE kind = 'donor' AND donor_id = ?")->execute([$r['donor_id']]);
    else db()->prepare("UPDATE donor_reports SET status = 'done' WHERE id = ?")->execute([$id]);
}

/** Stops an account from opening donor numbers and asking for blood, or allows it again. */
function user_stop(int $userId, bool $stop): void
{
    db()->prepare('UPDATE users SET numbers_stopped = ? WHERE id = ? AND is_admin = 0')->execute([(int)$stop, $userId]);
}

function users_stopped(): array
{
    return db()->query('SELECT id, name, email, phone FROM users WHERE numbers_stopped = 1 ORDER BY name, id')->fetchAll();
}

/** State of the "available" box: what was just submitted, else the saved value, else ticked for a new donor. */
function donor_form_available(array $post, ?array $mine): bool
{
    if ($post) return !empty($post['available']);
    return !$mine || !empty($mine['available']);
}

function donor_set_status(int $donorId, string $status, ?string $reason = null): void
{
    review_set('donors', $donorId, $status, $reason);
}

/** Admin: hide a fake or abusive donor entry (or restore it). The donor's own "available" setting is untouched. */
function donor_set_hidden(int $donorId, bool $hidden): void
{
    db()->prepare('UPDATE donors SET hidden = ? WHERE id = ?')->execute([$hidden ? 1 : 0, $donorId]);
}

/** Admin: every donor, hidden ones included. */
function donors_admin(): array
{
    return db()->query("SELECT d.*, u.name FROM donors d JOIN users u ON u.id = d.user_id ORDER BY d.status = 'pending' DESC, u.name, d.id")->fetchAll();
}
