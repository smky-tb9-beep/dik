<?php
// Jobs. One row in jobs is one advertisement; job_posts holds the posts in it, job_photos its pictures.

const JOB_MAX_POSTS = 20;
const JOB_MAX_PHOTOS = 3;

function job_kinds(): array
{
    return ['shop' => t('My shop'), 'private' => t('Another business or family'), 'government' => t('Government office')];
}

function job_types(): array
{
    return ['sales' => t('Shop and sales'), 'driver' => t('Driver'), 'teacher' => t('Teacher'), 'medical' => t('Medical'), 'office' => t('Office and computer'),
        'security' => t('Security guard'), 'cook' => t('Cook and hotel'), 'skilled' => t('Skilled trade'), 'labour' => t('Labour'), 'home' => t('Home help'), 'other' => t('Other')];
}

function job_times(): array
{
    return ['full' => t('Full-time'), 'part' => t('Part-time'), 'daily' => t('Daily wage'), 'intern' => t('Internship')];
}

function job_open_to(): array
{
    return ['any' => t('Anyone'), 'men' => t('Men'), 'women' => t('Women')];
}

function job_education(): array
{
    return ['any' => t('Any education'), 'middle' => t('Middle'), 'matric' => t('Matric'), 'inter' => t('Inter'), 'diploma' => t('Diploma'), 'bachelor' => t('Bachelor'), 'master' => t('Master')];
}

/** "Nurse, driver and guard"; more than three names end in "and 2 more". */
function job_title(array $names): string
{
    $n = count($names);
    if ($n < 2) return (string)reset($names);
    if (lang() === 'ur') $names = array_map(function ($s) { return "\u{2068}$s\u{2069}"; }, $names); // keeps English names in order inside an Urdu line
    $first = array_slice($names, 0, $n > 3 ? 3 : $n - 1);
    return t('{list} and {last}', ['list' => implode(t(', '), $first), 'last' => $n > 3 ? t('{n} more', ['n' => $n - 3]) : end($names)]);
}

/** The person's approved shops, the only ones a job can be linked to. */
function job_shops(int $userId): array
{
    return array_values(array_filter(listings_owned_by($userId), function ($b) { return $b['status'] === 'approved'; }));
}

/** Posts as sent: a list (the app; as JSON text next to pictures) or the fields p1_name, p1_type… p20_pay (the website). */
function job_posts_input(array $d): array
{
    $in = $d['posts'] ?? null;
    if (is_string($in)) $in = json_decode($in, true);
    if (is_array($in)) {
        if (count($in) > JOB_MAX_POSTS) throw new FieldException('posts', t('One advertisement can have at most {n} posts.', ['n' => JOB_MAX_POSTS]));
        $out = [];
        foreach (array_values($in) as $i => $p) $out[$i + 1] = array_map(function ($v) { return is_scalar($v) ? (string)$v : ''; }, is_array($p) ? $p : []);
        return $out;
    }
    $out = [];
    for ($n = 1; $n <= JOB_MAX_POSTS; $n++) {
        if (!isset($d["p{$n}_name"])) continue;
        foreach (['name', 'type', 'seats', 'education', 'needs', 'pay'] as $k) if (isset($d["p{$n}_$k"])) $out[$n][$k] = (string)$d["p{$n}_$k"];
    }
    return $out;
}

function job_posts_clean(array $in): array
{
    if (!$in) throw new FieldException('posts', t('Add at least one post.'));
    $out = [];
    foreach ($in as $n => $p) {
        $p = array_map('trim', $p) + ['name' => '', 'type' => '', 'seats' => '1', 'education' => 'any', 'needs' => '', 'pay' => ''];
        if (mb_strlen($p['name']) < 2 || mb_strlen($p['name']) > 150) throw new FieldException("p{$n}_name", t('Write the name of the post, such as driver.'));
        if (!isset(job_types()[$p['type']])) throw new FieldException("p{$n}_type", t('Choose the type of work.'));
        if (!preg_match('/^[1-9]\d{0,3}$/', $p['seats'])) throw new FieldException("p{$n}_seats", t('Write how many people you need, from 1 to 9999.'));
        if (!isset(job_education()[$p['education']])) throw new FieldException("p{$n}_education", t('Choose from the list.'));
        if (mb_strlen($p['needs']) > 200) throw new FieldException("p{$n}_needs", t('Please keep this under {n} characters.', ['n' => 200]));
        if (mb_strlen($p['pay']) > 60) throw new FieldException("p{$n}_pay", t('Please keep this under {n} characters.', ['n' => 60]));
        $out[] = ['name' => $p['name'], 'type' => $p['type'], 'seats' => (int)$p['seats'], 'education' => $p['education'], 'needs' => $p['needs'] ?: null, 'pay' => $p['pay'] !== '' ? $p['pay'] : null];
    }
    return $out;
}

/** http and https only: anything else, such as javascript:, could run code when tapped. */
function job_website(string $raw): ?string
{
    if ($raw === '') return null;
    if (!preg_match('~^[a-z][a-z0-9+.\-]*:~i', $raw)) $raw = "https://$raw";
    $host = (string)parse_url($raw, PHP_URL_HOST);
    if (!preg_match('~^https?://~i', $raw) || mb_strlen($raw) > 255 || !filter_var($raw, FILTER_VALIDATE_URL) || strpos($host, '.') === false) {
        throw new FieldException('website', t('Please write a full website link, such as https://example.com'));
    }
    return $raw;
}

function job_expiry(string $date): string
{
    if (!expiry_ok($date)) throw new FieldException('expires_at', t('Choose an end date between today and 60 days from now.'));
    return $date;
}

/** Text of a field, or null when empty. */
function job_text(array $d, string $key, int $max): ?string
{
    $v = trim((string)($d[$key] ?? ''));
    if (mb_strlen($v) > $max) throw new FieldException($key, t('Please keep this under {n} characters.', ['n' => $max]));
    return $v === '' ? null : $v;
}

/** Checks an advertisement: [columns of jobs, posts]. Used when posting, sending again and in the admin's edit. */
function job_clean(array $d, int $posterId, bool $hasPhoto): array
{
    $kind = (string)($d['kind'] ?? '');
    if (!isset(job_kinds()[$kind])) throw new FieldException('kind', t('Choose who is hiring.'));
    $f = ['kind' => $kind, 'business_id' => null];
    if ($kind === 'shop') {
        $shops = array_column(job_shops($posterId), 'name', 'id');
        $f['business_id'] = (int)($d['business_id'] ?? 0);
        if (!isset($shops[$f['business_id']])) throw new FieldException('business_id', t('Choose one of your approved shops.'));
        $f['employer'] = mb_substr($shops[$f['business_id']], 0, 150);
    } else {
        $f['employer'] = (string)job_text($d, 'employer', 150);
        if (mb_strlen($f['employer']) < 2) throw new FieldException('employer', t('Please enter the employer, shop or office name.'));
    }
    $f['area'] = (string)job_text($d, 'area', 100);
    if (mb_strlen($f['area']) < 2) throw new FieldException('area', t('Please enter the area.'));
    $f['source'] = job_text($d, 'source', 150);
    $posts = job_posts_clean(job_posts_input($d));
    $f['title'] = mb_substr(job_title(array_column($posts, 'name')), 0, 150);
    $f['job_time'] = (string)($d['job_time'] ?? 'full');
    if (!isset(job_times()[$f['job_time']])) throw new FieldException('job_time', t('Choose from the list.'));
    $f['open_to'] = (string)($d['open_to'] ?? 'any');
    if (!isset(job_open_to()[$f['open_to']])) throw new FieldException('open_to', t('Choose from the list.'));
    $f['description'] = (string)job_text($d, 'description', 3000);
    if (mb_strlen($f['description']) < ($hasPhoto ? 0 : 20)) throw new FieldException('description', t('Please describe the job (at least 20 characters), or add a picture of the advertisement.'));

    foreach (['phone', 'whatsapp'] as $k) {
        $f[$k] = job_text($d, $k, 30);
        if ($f[$k] !== null && ($k === 'phone' ? phone_format($f[$k]) : whatsapp_url($f[$k])) === null) {
            throw new FieldException($k, $k === 'phone' ? t('Please enter a valid phone number, like 0300-1234567 or 0966-123456.') : t('WhatsApp needs a mobile number, like 0300-1234567.'));
        }
        if ($f[$k] !== null) $f[$k] = phone_format($f[$k]);
    }
    $f['address'] = job_text($d, 'address', 200);
    $f['website'] = job_website(trim((string)($d['website'] ?? '')));
    $contact = $f['phone'] ?? $f['whatsapp'] ?? $f['address'] ?? $f['website'];
    if ($contact === null) throw new FieldException('phone', t('Fill in at least one way to apply.'));
    $f['contact'] = mb_substr($contact, 0, 150); // what app 1.2 shows
    if ($kind === 'government' && $f['website'] === null && !$hasPhoto) throw new FieldException('website', t('For a government job, add the official website or a picture of the advertisement.'));
    $f['expires_at'] = job_expiry((string)($d['expires_at'] ?? ''));
    return [$f, $posts];
}

/** App 1.2 sends title, employer, area, description, contact and date. $old: the job it corrects, whose newer details are kept. */
function job_clean_old_app(array $d, ?array $old): array
{
    if ($old && count($old['posts']) > 1) throw new InvalidArgumentException(t('This job has several posts. Update the app, or open our website, to change it.'));
    $f = [];
    $rules = ['title' => [5, 150, t('Job title must be 5–150 characters.')], 'employer' => [2, 150, t('Please enter the employer or shop name.')],
        'area' => [2, 100, t('Please enter the area.')], 'description' => [20, 3000, t('Please describe the job (at least 20 characters).')],
        'contact' => [5, 150, t('Please enter a phone number or other way to apply.')]];
    foreach ($rules as $k => [$min, $max, $msg]) {
        $f[$k] = trim((string)($d[$k] ?? ''));
        $len = mb_strlen($f[$k]);
        if ($len < $min || $len > $max) throw new FieldException($k, $msg);
    }
    $f['expires_at'] = job_expiry((string)($d['expires_at'] ?? ''));
    if (!$old || $old['contact'] !== $f['contact']) $f += ['phone' => job_plain_phone($f['contact']), 'whatsapp' => null, 'address' => null, 'website' => null];
    if ($old && $old['kind'] === 'shop' && $old['employer'] !== $f['employer']) $f += ['kind' => 'private', 'business_id' => null];
    $post = $old ? array_diff_key($old['posts'][0], ['id' => 0, 'job_id' => 0]) : ['type' => 'other', 'seats' => 1, 'education' => 'any', 'needs' => null, 'pay' => null];
    return [$f, [['name' => $f['title']] + $post]];
}

/** The files of <input name="photos[]" multiple>, one array each; empty inputs are left out. */
function job_files(array $in): array
{
    $out = [];
    foreach ((array)($in['error'] ?? []) as $i => $err) {
        if ($err !== UPLOAD_ERR_NO_FILE) $out[] = ['error' => $err, 'tmp_name' => ((array)$in['tmp_name'])[$i], 'size' => ((array)$in['size'])[$i]];
    }
    return $out;
}

function job_drop_files(array $files): void
{
    foreach ($files as $f) if (proof_name_ok($f) && is_file(PHOTO_DIR . "/$f") && !unlink(PHOTO_DIR . "/$f")) error_log("jobs: could not remove picture $f");
}

/**
 * Saves an advertisement with its posts and pictures: all of it or nothing. $id null = a new one; $copyOf = the closed job a
 * new one is made from. Pictures named in $d ("drop_<name>" on the website, "drop" as a comma list from the app) are left out.
 */
function job_save(?int $id, int $posterId, array $d, array $files = [], ?int $copyOf = null): int
{
    $from = $id ?? $copyOf;
    $old = $from === null ? null : job_get($from);
    if ($from !== null && (!$old || (int)$old['user_id'] !== $posterId)) throw new InvalidArgumentException(t('Not found.'));
    $had = $old['photos'] ?? [];
    $drop = explode(',', (string)($d['drop'] ?? ''));
    $keep = array_values(array_filter($had, function ($f) use ($d, $drop) { return empty($d['drop_' . substr($f, 0, 32)]) && !in_array($f, $drop, true); }));
    $new = job_files($files);
    if (count($keep) + count($new) > JOB_MAX_PHOTOS) throw new FieldException('photos', t('Add at most {n} pictures.', ['n' => JOB_MAX_PHOTOS]));
    $oldApp = !isset($d['kind']) && !isset($d['posts']) && !isset($d['p1_name']);
    [$f, $posts] = $oldApp ? job_clean_old_app($d, $id ? $old : null) : job_clean($d, $posterId, (bool)($keep || $new));

    $made = [];
    $db = db();
    try {
        $photos = $keep;
        if ($id === null) { // a repeated job gets its own copies, so removing one never empties the other
            $photos = [];
            foreach ($keep as $k) {
                $copy = bin2hex(random_bytes(16)) . strrchr($k, '.');
                if (!is_file(PHOTO_DIR . "/$k") || !copy(PHOTO_DIR . "/$k", PHOTO_DIR . "/$copy")) continue;
                $photos[] = $made[] = $copy;
            }
        }
        foreach ($new as $file) {
            try {
                $photos[] = $made[] = $name = store_proof_photo($file, PHOTO_DIR);
                photo_strip(PHOTO_DIR . "/$name");
            } catch (InvalidArgumentException $e) {
                throw new FieldException('photos', $e->getMessage());
            }
        }
        $db->beginTransaction();
        if ($id === null) {
            $f['user_id'] = $posterId;
            $db->prepare('INSERT INTO jobs (' . implode(',', array_keys($f)) . ') VALUES (' . implode(',', array_fill(0, count($f), '?')) . ')')->execute(array_values($f));
            $id = (int)$db->lastInsertId();
        } else {
            $db->prepare('UPDATE jobs SET ' . implode(' = ?, ', array_keys($f)) . ' = ? WHERE id = ?')->execute(array_merge(array_values($f), [$id]));
            $db->prepare('DELETE FROM job_posts WHERE job_id = ?')->execute([$id]);
            $db->prepare('DELETE FROM job_photos WHERE job_id = ?')->execute([$id]);
        }
        $q = $db->prepare('INSERT INTO job_posts (job_id, name, type, seats, education, needs, pay) VALUES (?,?,?,?,?,?,?)');
        foreach ($posts as $p) $q->execute([$id, $p['name'], $p['type'], $p['seats'], $p['education'], $p['needs'], $p['pay']]);
        $q = $db->prepare('INSERT INTO job_photos (job_id, file) VALUES (?,?)');
        foreach ($photos as $p) $q->execute([$id, $p]);
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        job_drop_files($made);
        throw $e;
    }
    if ($copyOf === null) job_drop_files(array_diff($had, $keep));
    return $id;
}

function job_create(int $userId, array $d, array $files = [], ?int $copyOf = null): int
{
    user_require_phone($userId);
    return job_save(null, $userId, $d, $files, $copyOf);
}

/** The admin's edit. */
function job_update(int $id, array $d, array $files = []): void
{
    $q = db()->prepare('SELECT user_id FROM jobs WHERE id = ?');
    $q->execute([$id]);
    $poster = $q->fetchColumn();
    if ($poster === false) throw new InvalidArgumentException(t('Not found.'));
    job_save($id, (int)$poster, $d, $files);
}

/** Adds to each row: posts, photos, a title in the reader's language, and shop_id while the poster still owns that live shop. */
function jobs_attach(array $rows): array
{
    if (!$rows) return [];
    $ids = implode(',', array_map('intval', array_column($rows, 'id')));
    $posts = $photos = [];
    foreach (db()->query("SELECT * FROM job_posts WHERE job_id IN ($ids) ORDER BY id") as $p) $posts[$p['job_id']][] = $p;
    foreach (db()->query("SELECT job_id, file FROM job_photos WHERE job_id IN ($ids) ORDER BY id") as $p) $photos[$p['job_id']][] = $p['file'];
    $shops = db()->query("SELECT j.id, b.id FROM jobs j JOIN businesses b ON b.id = j.business_id AND b.owner_id = j.user_id AND b.status = 'approved' WHERE j.kind = 'shop' AND j.id IN ($ids)")->fetchAll(PDO::FETCH_KEY_PAIR);
    foreach ($rows as &$j) {
        $j['posts'] = $posts[$j['id']] ?? [['name' => $j['title'], 'type' => 'other', 'seats' => 1, 'education' => 'any', 'needs' => null, 'pay' => null]];
        $j['photos'] = $photos[$j['id']] ?? [];
        $j['shop_id'] = isset($shops[$j['id']]) ? (int)$shops[$j['id']] : null;
        $j['title'] = job_title(array_column($j['posts'], 'name'));
    }
    return $rows;
}

/** One job in any state; the caller decides who may see it. */
function job_get(int $id): ?array
{
    $q = db()->prepare('SELECT * FROM jobs WHERE id = ?');
    $q->execute([$id]);
    return jobs_attach($q->fetchAll())[0] ?? null;
}

/** "3 days left" in the last week, else "Until 9 Jan 2027": [text, whether it is soon]. */
function job_left(array $j): array
{
    $n = (int)round((strtotime($j['expires_at']) - strtotime(date('Y-m-d'))) / 86400);
    if ($n > 7) return [t('Until {date}', ['date' => fmt_date($j['expires_at'])]), false];
    return [$n < 1 ? t('Last day today') : ($n === 1 ? t('1 day left') : t('{n} days left', ['n' => $n])), true];
}

function job_live(array $j): bool
{
    return $j['status'] === 'approved' && $j['expires_at'] >= date('Y-m-d');
}

/**
 * Live jobs, sponsored first, then newest. $f: q, type, area, time, tab (government | private | closing); unknown values are ignored.
 * Returns items, total, and counts for the tabs (which ignore the chosen tab).
 */
function jobs_search(array $f = [], int $page = 1, int $perPage = 20): array
{
    $today = date('Y-m-d');
    $soon = date('Y-m-d', strtotime('+7 days'));
    $where = "j.status = 'approved' AND j.expires_at >= ?";
    $args = [$today];
    foreach (array_slice(preg_split('/\s+/u', trim((string)($f['q'] ?? '')), -1, PREG_SPLIT_NO_EMPTY), 0, 6) as $w) {
        $where .= ' AND (j.employer LIKE ? OR j.area LIKE ? OR j.description LIKE ? OR EXISTS (SELECT 1 FROM job_posts p WHERE p.job_id = j.id AND (p.name LIKE ? OR p.needs LIKE ?)))';
        array_push($args, ...array_fill(0, 5, '%' . addcslashes($w, '\\%_') . '%'));
    }
    if (isset(job_types()[$f['type'] ?? ''])) {
        $where .= ' AND EXISTS (SELECT 1 FROM job_posts p WHERE p.job_id = j.id AND p.type = ?)';
        $args[] = $f['type'];
    }
    if (($f['area'] ?? '') !== '') {
        $where .= ' AND j.area = ?';
        $args[] = $f['area'];
    }
    if (isset(job_times()[$f['time'] ?? ''])) {
        $where .= ' AND j.job_time = ?';
        $args[] = $f['time'];
    }
    $q = db()->prepare("SELECT COUNT(*) AS `all`, COALESCE(SUM(j.kind = 'government'), 0) AS government, COALESCE(SUM(j.kind <> 'government'), 0) AS private, COALESCE(SUM(j.expires_at <= ?), 0) AS closing FROM jobs j WHERE $where");
    $q->execute(array_merge([$soon], $args));
    $counts = array_map('intval', $q->fetch());
    $tab = (string)($f['tab'] ?? '');
    if ($tab === 'government') $where .= " AND j.kind = 'government'";
    elseif ($tab === 'private') $where .= " AND j.kind <> 'government'";
    elseif ($tab === 'closing') { $where .= ' AND j.expires_at <= ?'; $args[] = $soon; }
    else $tab = 'all';
    $perPage = max(1, $perPage);
    $q = db()->prepare("SELECT j.*, COALESCE(j.promoted_until >= ?, 0) AS sponsored FROM jobs j WHERE $where ORDER BY sponsored DESC, j.created_at DESC, j.id DESC LIMIT $perPage OFFSET " . (max(1, $page) - 1) * $perPage);
    $q->execute(array_merge([$today], $args));
    return ['items' => jobs_attach($q->fetchAll()), 'total' => $counts[$tab], 'counts' => $counts];
}

function jobs_active(int $limit = 50): array
{
    return jobs_search([], 1, $limit)['items'];
}

/** Areas of live jobs, for the filter. */
function job_areas(): array
{
    $q = db()->prepare("SELECT DISTINCT area FROM jobs WHERE status = 'approved' AND expires_at >= ? ORDER BY area");
    $q->execute([date('Y-m-d')]);
    return $q->fetchAll(PDO::FETCH_COLUMN);
}

/** The number when a contact text is nothing but a phone number, else null ("call Ali 0300…" stays text). */
function job_plain_phone(string $contact): ?string
{
    return preg_match('/^[\d\s+()\-]+$/', $contact) ? phone_format($contact) : null;
}

/** How to apply: only the ways that were filled in. 'text' is what older jobs have instead. */
function job_apply(array $j): array
{
    $a = array_filter(array_intersect_key($j, ['phone' => 1, 'whatsapp' => 1, 'address' => 1, 'website' => 1]), function ($v) { return $v !== null; });
    return $a ?: (($p = job_plain_phone($j['contact'])) ? ['phone' => $p] : ['text' => $j['contact']]);
}

/** What the admin should look at before approving. $sentByAdmin: a government job from our own team needs no warning. */
function job_warnings(array $j, bool $sentByAdmin): array
{
    $out = [];
    if ($j['kind'] === 'government' && !$sentByAdmin) $out[] = t('Government advertisement sent by a member. Check it against the picture or the official website.');
    $text = implode(' ', array_merge([$j['description'], $j['employer'], (string)$j['source']], array_column($j['posts'], 'name'), array_column($j['posts'], 'needs'), array_column($j['posts'], 'pay')));
    if (preg_match('/(?<!\p{L})(?:fees?|deposit|advance|registration (?:charges|money)|security money|jazz ?cash|easy ?paisa|فیس|ایڈوانس|ڈپازٹ|پیشگی|رجسٹریشن|جاز ?کیش|ایزی ?پیسہ)(?!\p{L})/iu', $text)) {
        $out[] = t('The text mentions money the person may have to pay.');
    }
    return $out;
}

/** Live pictures are public; the rest are for the poster and admins. */
function job_photo_allowed(string $file, ?array $user): bool
{
    $q = db()->prepare('SELECT j.user_id, j.status, j.expires_at FROM job_photos p JOIN jobs j ON j.id = p.job_id WHERE p.file = ?');
    $q->execute([$file]);
    $j = $q->fetch();
    return $j && (job_live($j) || ($user && ($user['is_admin'] || (int)$user['id'] === (int)$j['user_id'])));
}

function job_set_status(int $id, string $status, ?string $reason = null): void
{
    review_set('jobs', $id, $status, $reason);
}

/** The poster corrects a waiting or rejected job; it goes (back) to the queue. */
function job_resend(int $id, int $userId, array $d, array $files = []): void
{
    post_resend('jobs', $id, $userId);
    job_save($id, $userId, $d, $files);
    post_requeue('jobs', $id);
}

/** The poster or an admin can take a live job down early. */
function job_remove(int $id, array $user): void
{
    post_remove('jobs', $id, $user);
}

function job_own_live(int $id, int $userId): array
{
    $j = job_get($id);
    if (!$j || (int)$j['user_id'] !== $userId || !job_live($j)) throw new InvalidArgumentException(t('Only your own live job can be changed this way.'));
    return $j;
}

function job_fill(int $id, int $userId): void
{
    job_own_live($id, $userId);
    db()->prepare("UPDATE jobs SET status = 'filled' WHERE id = ?")->execute([$id]);
}

/** A later last date needs no review: nothing else changes. */
function job_extend(int $id, int $userId, string $date): void
{
    $j = job_own_live($id, $userId);
    if (job_expiry($date) <= $j['expires_at']) throw new FieldException('expires_at', t('Choose a date after the present last date.'));
    db()->prepare('UPDATE jobs SET expires_at = ? WHERE id = ?')->execute([$date, $id]);
}

/** Filled, expired and taken-down jobs can be posted again. */
function job_closed(array $j): bool
{
    return in_array($j['status'], ['filled', 'removed'], true) || ($j['status'] === 'approved' && !job_live($j));
}

/** Live jobs for a question to Lehar: [jobs, whether they match what was asked; null when nothing special was asked]. */
function jobs_for_question(string $q, string $terms = '', int $limit = 5): array
{
    static $words = [
        'sales' => ['salesman', 'salesgirl', 'sales', 'shopkeeper', 'cashier', 'سیلزمین', 'سیلز مین', 'دکان'], 'driver' => ['driver', 'driving', 'ڈرائیور'],
        'teacher' => ['teacher', 'teaching', 'tutor', 'ustad', 'ustani', 'استاد', 'استانی', 'ٹیچر'], 'medical' => ['nurse', 'nursing', 'doctor', 'dispenser', 'medical', 'نرس', 'ڈاکٹر', 'ڈسپنسر', 'میڈیکل'],
        'office' => ['office', 'computer', 'operator', 'clerk', 'accountant', 'دفتر', 'کمپیوٹر', 'کلرک', 'آپریٹر'], 'security' => ['guard', 'security', 'chowkidar', 'گارڈ', 'چوکیدار', 'سیکیورٹی'],
        'cook' => ['cook', 'chef', 'waiter', 'bawarchi', 'باورچی', 'ویٹر', 'شیف'], 'skilled' => ['electrician', 'plumber', 'mechanic', 'tailor', 'welder', 'الیکٹریشن', 'پلمبر', 'درزی', 'ویلڈر', 'مستری'],
        'labour' => ['labour', 'labor', 'mazdoor', 'helper', 'مزدور', 'ہیلپر'], 'home' => ['maid', 'maasi', 'babysitter', 'ماسی', 'ملازمہ', 'آیا'],
    ];
    $norm = assistant_normalize($q);
    $f = [];
    foreach ($words as $type => $syn) if (assistant_find($norm, $syn) !== null) { $f['type'] = $type; break; }
    if (assistant_find($norm, ['government', 'govt', 'sarkari', 'سرکاری', 'گورنمنٹ']) !== null) $f['tab'] = 'government';
    $area = assistant_detect_area($q);
    if ($f || $area !== null) {
        $hits = jobs_search($f, 1, 50)['items'];
        if ($area !== null) { // posters write areas freely and in either language
            $names = [mb_strtolower($area), assistant_detect_area($q, 'ur')];
            $hits = array_filter($hits, function ($j) use ($names) { $a = mb_strtolower($j['area']); return mb_strpos($a, $names[0]) !== false || mb_strpos($a, $names[1]) !== false; });
        }
        return $hits ? [array_slice($hits, 0, $limit), true] : [jobs_active($limit), false];
    }
    $hits = $terms === '' ? [] : jobs_search(['q' => $terms], 1, $limit)['items'];
    return $hits ? [$hits, true] : [jobs_active($limit), null];
}
