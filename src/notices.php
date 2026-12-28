<?php
/** A real Y-m-d date from today up to $maxDays ahead (Asia/Karachi). Shared by notices and jobs. */
function expiry_ok(string $date, int $maxDays = 60): bool
{
    $d = DateTime::createFromFormat('!Y-m-d', $date);
    return $d && $d->format('Y-m-d') === $date && $date >= date('Y-m-d') && $date <= date('Y-m-d', strtotime("+$maxDays days"));
}

/** Types of notice. */
function notice_types(): array
{
    return ['cut' => t('Power, gas or water'), 'road' => t('Road or traffic'), 'office' => t('Government or office'), 'event' => t('Event'),
        'lost' => t('Lost and found'), 'death' => t('Death or funeral'), 'other' => t('Other')];
}

/** Types that spread fast and hurt when wrong: they need proof, and only they can be marked Official. */
const NOTICE_PROVEN = ['cut', 'road', 'office'];

/** Text of a field, or null when empty. */
function post_text(array $d, string $key, int $max): ?string
{
    $v = trim((string)($d[$key] ?? ''));
    if (mb_strlen($v) > $max) throw new FieldException($key, t('Please keep this under {n} characters.', ['n' => $max]));
    return $v === '' ? null : $v;
}

/** Phone and WhatsApp that everyone will see: checked and written the same way, null when empty. */
function post_contact(array $d): array
{
    $f = [];
    foreach (['phone', 'whatsapp'] as $k) {
        $f[$k] = post_text($d, $k, 30);
        if ($f[$k] !== null && ($k === 'phone' ? phone_format($f[$k]) : whatsapp_url($f[$k])) === null) {
            throw new FieldException($k, $k === 'phone' ? t('Please enter a valid phone number, like 0300-1234567 or 0966-123456.') : t('WhatsApp needs a mobile number, like 0300-1234567.'));
        }
        if ($f[$k] !== null) $f[$k] = phone_format($f[$k]);
    }
    return $f;
}

/** A date and time from a form or the app as 'Y-m-d H:i:00', or null when empty. */
function notice_time(array $d, string $key): ?string
{
    $raw = substr(str_replace('T', ' ', trim((string)($d[$key] ?? ''))), 0, 16);
    if ($raw === '') return null;
    $at = DateTime::createFromFormat('!Y-m-d H:i', $raw);
    if (!$at || $at->format('Y-m-d H:i') !== $raw) throw new FieldException($key, t('Please choose a date and time.'));
    return $raw . ':00';
}

/** Checks a notice. Fields that do not belong to its type are ignored. $hasPhoto: a picture is kept or added. */
function notice_clean(array $d, bool $hasPhoto = false): array
{
    $type = (string)($d['type'] ?? '');
    if (!isset(notice_types()[$type])) throw new FieldException('type', t('Choose the type of notice.'));
    $f = ['type' => $type, 'title' => trim((string)($d['title'] ?? '')), 'body' => trim((string)($d['body'] ?? '')), 'lost' => null, 'place' => null, 'starts_at' => null, 'ends_at' => null, 'source' => null];
    if ($type === 'lost') {
        $f['lost'] = (string)($d['lost'] ?? '');
        if (!in_array($f['lost'], ['lost', 'found'], true)) throw new FieldException('lost', t('Choose lost or found.'));
    }
    if (mb_strlen($f['title']) < 5 || mb_strlen($f['title']) > 150) throw new FieldException('title', t('Title must be 5–150 characters.'));
    if (mb_strlen($f['body']) < 10 || mb_strlen($f['body']) > 2000) throw new FieldException('body', t('Notice text must be 10–2000 characters.'));
    $f['area'] = post_text($d, 'area', 100);
    if (mb_strlen((string)$f['area']) < 2) throw new FieldException('area', t('Please enter the area.'));
    if (in_array($type, ['event', 'death'], true)) {
        $f['place'] = post_text($d, 'place', 150);
        if ($f['place'] === null) throw new FieldException('place', t('Please enter the place.'));
    }

    if (!in_array($type, ['lost', 'other'], true)) $f['starts_at'] = notice_time($d, 'starts_at');
    if (in_array($type, ['cut', 'road', 'event'], true)) $f['ends_at'] = notice_time($d, 'ends_at');
    if ($f['starts_at'] === null && in_array($type, ['cut', 'road', 'event', 'death'], true)) throw new FieldException('starts_at', t('Please choose a date and time.'));
    if ($f['ends_at'] === null && in_array($type, ['cut', 'road'], true)) throw new FieldException('ends_at', t('Please choose a date and time.'));
    if ($f['ends_at'] !== null) {
        if ($f['ends_at'] <= $f['starts_at']) throw new FieldException('ends_at', t('The end must be after the start.'));
        if ($f['ends_at'] <= date('Y-m-d H:i:s')) throw new FieldException('ends_at', t('This time has already passed.'));
        [$from, $f['expires_at']] = ['ends_at', substr($f['ends_at'], 0, 10)];
    } elseif (in_array($type, ['event', 'death'], true)) [$from, $f['expires_at']] = ['starts_at', substr($f['starts_at'], 0, 10)];
    else [$from, $f['expires_at']] = ['expires_at', (string)($d['expires_at'] ?? '')];
    if (!expiry_ok($f['expires_at'])) throw new FieldException($from, t('Choose an end date between today and 60 days from now.'));

    if (in_array($type, NOTICE_PROVEN, true)) {
        $f['source'] = post_text($d, 'source', 150);
        if ($f['source'] === null && !$hasPhoto) throw new FieldException('source', t('Write where this news is from, or add a picture of the letter.'));
    }
    $f += post_contact($d);
    if ($type === 'lost' && $f['phone'] === null && $f['whatsapp'] === null) throw new FieldException('phone', t('Add a phone or WhatsApp number, so people can reach you.'));
    return $f;
}

/** Saves a notice with its pictures: all of it or nothing. $id null = a new one; $copyOf = the ended notice a new one is made from. */
function notice_save(?int $id, int $posterId, array $d, array $files = [], ?int $copyOf = null): int
{
    $from = $id ?? $copyOf;
    $old = $from === null ? null : notice_get($from);
    if ($from !== null && (!$old || (int)$old['user_id'] !== $posterId)) throw new InvalidArgumentException(t('Not found.'));
    $had = $old['photos'] ?? [];
    if (!isset($d['type'])) { // app 1.2 sends title, text and date only
        if ($id && $old['type'] !== 'other') throw new InvalidArgumentException(t('Update the app, or open our website, to change this notice.'));
        $d = array_intersect_key($d, ['title' => 1, 'body' => 1, 'expires_at' => 1]) + ['type' => 'other', 'phone' => $old['phone'] ?? '', 'whatsapp' => $old['whatsapp'] ?? ''];
        [$keep, $new] = [$had, []];
        $f = ['area' => $old['area'] ?? null] + notice_clean(['area' => 'D.I. Khan'] + $d);
    } else {
        [$keep, $new] = photos_plan($had, $d, $files);
        $f = notice_clean($d, (bool)($keep || $new));
    }
    $made = [];
    $db = db();
    try {
        $photos = photos_store($keep, $new, $id === null, $made);
        $db->beginTransaction();
        if ($id === null) {
            $f['user_id'] = $posterId;
            $db->prepare('INSERT INTO notices (' . implode(',', array_keys($f)) . ') VALUES (' . implode(',', array_fill(0, count($f), '?')) . ')')->execute(array_values($f));
            $id = (int)$db->lastInsertId();
        } else {
            $db->prepare('UPDATE notices SET ' . implode(' = ?, ', array_keys($f)) . ' = ? WHERE id = ?')->execute(array_merge(array_values($f), [$id]));
            $db->prepare('DELETE FROM notice_photos WHERE notice_id = ?')->execute([$id]);
        }
        $q = $db->prepare('INSERT INTO notice_photos (notice_id, file) VALUES (?,?)');
        foreach ($photos as $p) $q->execute([$id, $p]);
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        photos_drop($made);
        throw $e;
    }
    if ($copyOf === null) photos_drop(array_diff($had, $keep));
    return $id;
}

function notice_create(int $userId, array $d, array $files = [], ?int $copyOf = null): int
{
    user_require_phone($userId);
    return notice_save(null, $userId, $d, $files, $copyOf);
}

/** The admin's edit: anything, in any state. */
function notice_update(int $id, array $d, array $files = []): void
{
    $n = notice_get($id);
    if (!$n) throw new InvalidArgumentException(t('Not found.'));
    notice_save($id, (int)$n['user_id'], $d, $files);
    notice_mark($id, (bool)$n['official'], (bool)$n['important']);
}

/** The admin's two ticks. Official is dropped when the type cannot carry it. */
function notice_mark(int $id, bool $official, bool $important): void
{
    db()->prepare("UPDATE notices SET official = IF(type IN ('" . implode("','", NOTICE_PROVEN) . "'), ?, 0), important = ? WHERE id = ?")->execute([(int)$official, (int)$important, $id]);
}

/** Adds the pictures and the poster's name. */
function notices_attach(array $rows): array
{
    if (!$rows) return [];
    $ids = implode(',', array_map('intval', array_column($rows, 'id')));
    $photos = [];
    foreach (db()->query("SELECT notice_id, file FROM notice_photos WHERE notice_id IN ($ids) ORDER BY id") as $p) $photos[$p['notice_id']][] = $p['file'];
    $names = db()->query("SELECT n.id, u.name FROM notices n JOIN users u ON u.id = n.user_id WHERE n.id IN ($ids)")->fetchAll(PDO::FETCH_KEY_PAIR);
    foreach ($rows as &$n) $n = ['photos' => $photos[$n['id']] ?? [], 'poster' => $names[$n['id']] ?? ''] + $n;
    return $rows;
}

/** One notice in any state; the caller decides who may see it. */
function notice_get(int $id): ?array
{
    $q = db()->prepare('SELECT * FROM notices WHERE id = ?');
    $q->execute([$id]);
    return notices_attach($q->fetchAll())[0] ?? null;
}

/** Its time has passed, to the minute when it has an end time. */
function notice_ended(array $n): bool
{
    return $n['expires_at'] < date('Y-m-d') || ($n['ends_at'] !== null && $n['ends_at'] <= date('Y-m-d H:i:s'));
}

function notice_live(array $n): bool
{
    return $n['status'] === 'approved' && !notice_ended($n);
}

/** Same rule as notice_live() for SQL: [condition, its values]. Times come from PHP (Asia/Karachi), not the DB server's clock. */
function notice_live_sql(): array
{
    return ["n.status = 'approved' AND n.expires_at >= ? AND (n.ends_at IS NULL OR n.ends_at > ?)", [date('Y-m-d'), date('Y-m-d H:i:s')]];
}

/**
 * Live notices: important first, then paid, then newest. $f: q, type, area, tab (soon | official | lost | important); unknown
 * values are ignored. Returns items, total, and counts for the tabs (which ignore the chosen tab).
 */
function notices_search(array $f = [], int $page = 1, int $perPage = 20): array
{
    [$where, $args] = notice_live_sql();
    $like = function (string $w): string { return '%' . addcslashes($w, '\\%_') . '%'; };
    foreach (array_slice(preg_split('/\s+/u', trim((string)($f['q'] ?? '')), -1, PREG_SPLIT_NO_EMPTY), 0, 6) as $w) {
        $where .= ' AND (n.title LIKE ? OR n.body LIKE ? OR n.area LIKE ? OR n.place LIKE ?)';
        array_push($args, ...array_fill(0, 4, $like($w)));
    }
    if (($f['area'] ?? '') !== '') { // one notice can name several areas
        $where .= ' AND n.area LIKE ?';
        $args[] = $like((string)$f['area']);
    }
    $tabs = ['soon' => 'n.starts_at < ? AND COALESCE(n.ends_at, n.starts_at) >= ?', 'official' => 'n.official = 1', 'lost' => "n.type = 'lost'", 'important' => 'n.important = 1'];
    $soon = [date('Y-m-d', strtotime('+2 days')), date('Y-m-d')];
    if (!empty($f['official'])) $where .= " AND {$tabs['official']}";
    if (!empty($f['soon'])) {
        $where .= " AND {$tabs['soon']}";
        array_push($args, ...$soon);
    }
    $q = db()->prepare("SELECT n.type, COUNT(*) FROM notices n WHERE $where GROUP BY n.type ORDER BY n.type");
    $q->execute($args);
    $types = array_map('intval', $q->fetchAll(PDO::FETCH_KEY_PAIR)); // of every type, whichever one is chosen
    if (isset(notice_types()[$f['type'] ?? ''])) {
        $where .= ' AND n.type = ?';
        $args[] = $f['type'];
    }
    $sums = '';
    foreach ($tabs as $k => $sql) $sums .= ", COALESCE(SUM($sql), 0) AS $k";
    $q = db()->prepare("SELECT COUNT(*) AS `all`$sums FROM notices n WHERE $where");
    $q->execute(array_merge($soon, $args));
    $counts = array_map('intval', $q->fetch());
    $tab = (string)($f['tab'] ?? '');
    if (!isset($tabs[$tab])) $tab = 'all';
    else {
        $where .= " AND {$tabs[$tab]}";
        if ($tab === 'soon') array_push($args, ...$soon);
    }
    $perPage = max(1, $perPage);
    $q = db()->prepare("SELECT n.*, COALESCE(n.promoted_until >= ?, 0) AS sponsored FROM notices n WHERE $where ORDER BY n.important DESC, sponsored DESC, n.created_at DESC, n.id DESC LIMIT $perPage OFFSET " . (max(1, $page) - 1) * $perPage);
    $q->execute(array_merge([date('Y-m-d')], $args));
    return ['items' => notices_attach($q->fetchAll()), 'total' => $counts[$tab], 'counts' => $counts, 'types' => $types];
}

function notices_active(int $limit = 20): array
{
    return notices_search([], 1, $limit)['items'];
}

/** Areas of live notices, for the filter: "Saddar, Cantt" counts for both. */
function notice_areas(): array
{
    [$where, $args] = notice_live_sql();
    $q = db()->prepare("SELECT DISTINCT n.area FROM notices n WHERE n.area IS NOT NULL AND $where");
    $q->execute($args);
    $out = [];
    foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $a) foreach (preg_split('/\s*[,،]\s*/u', $a, -1, PREG_SPLIT_NO_EMPTY) as $one) $out[mb_strtolower($one)] = $one;
    sort($out);
    return $out;
}

/** "Tomorrow, 9:00 am to 2:00 pm"; without a time of its own, "Until 9 Jan 2027". */
function notice_when(array $n): string
{
    if ($n['starts_at'] === null) return t('Until {date}', ['date' => fmt_date($n['expires_at'])]);
    $day = function (string $at): string {
        $d = substr($at, 0, 10);
        return $d === date('Y-m-d') ? t('Today') : ($d === date('Y-m-d', strtotime('+1 day')) ? t('Tomorrow') : fmt_date($d));
    };
    $comma = lang() === 'ur' ? '، ' : ', ';
    $time = function (string $at): string { return "\u{2066}" . hours_time((int)substr($at, 11, 2) * 60 + (int)substr($at, 14, 2)) . "\u{2069}"; }; // keeps "9am" in order inside Urdu
    $from = $day($n['starts_at']) . $comma . $time($n['starts_at']);
    if ($n['ends_at'] === null) return $from;
    $same = substr($n['starts_at'], 0, 10) === substr($n['ends_at'], 0, 10);
    return t('{from} to {to}', ['from' => $from, 'to' => ($same ? '' : $day($n['ends_at']) . $comma) . $time($n['ends_at'])]);
}

/** Starts within a day, or has started and not ended: the admin should decide on it first. */
function notice_urgent(array $n): bool
{
    return $n['starts_at'] !== null && $n['starts_at'] <= date('Y-m-d H:i:s', strtotime('+1 day')) && !notice_ended($n);
}

/** What the admin should look at before approving. */
function notice_warnings(array $n): array
{
    $out = [];
    if (notice_ended($n)) $out[] = t('Its time has already passed.');
    if (preg_match('/(?<!\p{L})(?:sale|discounts?|offers?|special price|free delivery|\d+ ?% off|سیل|ڈسکاؤنٹ|رعایت|رعایتی|آفر|فری ڈیلیوری)(?!\p{L})/iu', $n['title'] . ' ' . $n['body'])) {
        $out[] = t('This looks like a shop offer, not a notice.');
    }
    return $out;
}

/** Live pictures are public; the rest are for the poster and admins. */
function notice_photo_allowed(string $file, ?array $user): bool
{
    $q = db()->prepare('SELECT n.* FROM notice_photos p JOIN notices n ON n.id = p.notice_id WHERE p.file = ?');
    $q->execute([$file]);
    $n = $q->fetch();
    return $n && (notice_live($n) || ($user && ($user['is_admin'] || (int)$user['id'] === (int)$n['user_id'])));
}

function notice_set_status(int $id, string $status, ?string $reason = null): void
{
    review_set('notices', $id, $status, $reason);
}

/** The poster corrects a waiting or rejected notice; it goes (back) to the queue and the admin checks its source again. */
function notice_resend(int $id, int $userId, array $d, array $files = []): void
{
    post_resend('notices', $id, $userId);
    notice_save($id, $userId, $d, $files);
    notice_mark($id, false, false);
    post_requeue('notices', $id);
}

function notice_remove(int $id, array $user): void
{
    post_remove('notices', $id, $user);
}

function notice_own_live(int $id, int $userId): array
{
    $n = notice_get($id);
    if (!$n || (int)$n['user_id'] !== $userId || !notice_live($n)) throw new InvalidArgumentException(t('Only your own live notice can be changed this way.'));
    return $n;
}

/** The lost thing is back with its owner. */
function notice_solve(int $id, int $userId): void
{
    if (notice_own_live($id, $userId)['type'] !== 'lost') throw new InvalidArgumentException(t('Not found.'));
    db()->prepare("UPDATE notices SET status = 'solved' WHERE id = ?")->execute([$id]);
}

/** What "Extend" changes: the end time, the "show until" date, or null when this notice has no end of its own (one day only). */
function notice_extends(array $n): ?string
{
    if ($n['ends_at'] !== null) return 'ends_at';
    return in_array($n['type'], ['office', 'lost', 'other'], true) ? 'expires_at' : null;
}

/** A later end needs no review: nothing else changes. $d holds ends_at or expires_at. */
function notice_extend(int $id, int $userId, array $d): void
{
    $n = notice_own_live($id, $userId);
    $key = notice_extends($n);
    if ($key === null) throw new InvalidArgumentException(t('Not found.'));
    $end = $key === 'ends_at' ? notice_time($d, $key) : (string)($d[$key] ?? '');
    $day = substr((string)$end, 0, 10);
    if (!expiry_ok($day)) throw new FieldException($key, t('Choose an end date between today and 60 days from now.'));
    if ($end <= $n[$key]) throw new FieldException($key, t('Choose a time after the present end.'));
    db()->prepare('UPDATE notices SET expires_at = ?, ends_at = ? WHERE id = ?')->execute([$day, $key === 'ends_at' ? $end : null, $id]);
}

/** Solved, ended and taken-down notices can be posted again. */
function notice_closed(array $n): bool
{
    return in_array($n['status'], ['solved', 'removed'], true) || ($n['status'] === 'approved' && notice_ended($n));
}

/** Live notices for a question to Lehar: [notices, whether they match what was asked; null when nothing special was asked, the same list in the app or null]. */
function notices_for_question(string $q, int $limit = 5): array
{
    static $words = [
        'cut' => ['power cut', 'power', 'bijli', 'light', 'electricity', 'load shedding', 'loadshedding', 'outage', 'gas', 'water', 'pani', 'بجلی', 'لوڈشیڈنگ', 'گیس', 'پانی'],
        'road' => ['road', 'roads', 'traffic', 'sarak', 'rasta', 'سڑک', 'راستہ', 'ٹریفک'],
        'lost' => ['lost', 'found', 'gum', 'gumshuda', 'گمشدہ', 'گم'], 'death' => ['funeral', 'janaza', 'death', 'جنازہ', 'انتقال', 'وفات'],
        'event' => ['event', 'events', 'program', 'mela', 'jalsa', 'تقریب', 'تقریبات', 'پروگرام', 'میلہ', 'جلسہ'],
    ];
    static $supply = [['gas', 'گیس'], ['water', 'pani', 'پانی'], ['bijli', 'light', 'power', 'electricity', 'load shedding', 'loadshedding', 'بجلی', 'لوڈشیڈنگ']];
    $norm = assistant_normalize($q);
    $f = [];
    foreach ($words as $type => $syn) if (assistant_find($norm, $syn) !== null) { $f['type'] = $type; break; }
    $area = assistant_detect_area($q);
    if (!$f && $area === null) return [notices_active($limit), null, []];
    $hits = notices_search($f, 1, 50)['items'];
    $found = count($hits);
    if (($f['type'] ?? '') === 'cut') foreach ($supply as $syn) { // a water cut does not answer a question about gas; one that names no supply may
        if (assistant_find($norm, $syn) === null) continue;
        $hits = array_filter($hits, function ($n) use ($syn, $supply) {
            $text = assistant_normalize($n['title'] . ' ' . $n['body']);
            return assistant_find($text, $syn) !== null || assistant_find($text, array_merge(...$supply)) === null;
        });
        break;
    }
    if ($area !== null) {
        $names = [mb_strtolower($area), assistant_detect_area($q, 'ur')];
        $hits = array_filter($hits, function ($n) use ($names) {
            $a = mb_strtolower($n['area'] . ' ' . $n['title'] . ' ' . $n['body']);
            return mb_strpos($a, $names[0]) !== false || mb_strpos($a, $names[1]) !== false || preg_match('/^(all )?d\.?\s?i\.?\s?khan$/iu', (string)$n['area']);
        });
    }
    // the app's list knows the type, but not the kind of supply or a loosely written area
    return $hits ? [array_slice($hits, 0, $limit), true, $area === null && count($hits) === $found ? ['sub' => $f['type'] ?? ''] : null] : [notices_active($limit), false, []];
}

/** Every job or notice for the admin, newest first. $table must be 'jobs' or 'notices'; anything else gives []. */
function admin_posts(string $table): array
{
    if (!in_array($table, ['jobs', 'notices'], true)) return [];
    $rows = db()->query("SELECT p.*, u.name AS user_name FROM $table p JOIN users u ON u.id = p.user_id ORDER BY p.created_at DESC, p.id DESC")->fetchAll();
    return $table === 'jobs' ? jobs_attach($rows) : notices_attach($rows);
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
