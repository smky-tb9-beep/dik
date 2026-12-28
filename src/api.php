<?php
// Mobile JSON API core (/api/v1/): Bearer token auth, push device registration, and structured formatters.

const API_MIN_APP_VERSION = '1.0.0';
const API_PUSH_TOPICS = ['mandi', 'blood', 'jobs', 'notices'];

/** Sets JSON response headers, handles CORS/OPTIONS, and picks language from ?lang= or Accept-Language. */
function api_init(): void
{
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: no-store');
        header('Access-Control-Allow-Origin: *');
        header('Access-Control-Allow-Headers: Authorization, Content-Type, Accept-Language');
        header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
    }
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
        http_response_code(204);
        exit;
    }
    $lang = $_GET['lang'] ?? null;
    if ($lang === null && !empty($_SERVER['HTTP_ACCEPT_LANGUAGE'])) {
        $al = strtolower((string)$_SERVER['HTTP_ACCEPT_LANGUAGE']);
        if (strpos($al, 'ur') === 0 || strpos($al, ',ur') !== false) $lang = 'ur';
    }
    if ($lang !== null) set_lang(pick_lang($lang, null));
}

function api_ok($data, int $code = 200): void
{
    http_response_code($code);
    echo json_encode(['ok' => true, 'data' => $data], JSON_UNESCAPED_UNICODE);
    exit;
}

function api_error(string $message, int $code = 400, array $extra = []): void
{
    http_response_code($code);
    echo json_encode(array_merge(['ok' => false, 'error' => $message], $extra), JSON_UNESCAPED_UNICODE);
    exit;
}

function api_require_method(string ...$methods): void
{
    $m = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    if (!in_array($m, $methods, true)) {
        api_error('Method not allowed.', 405);
    }
}

/** Decodes JSON request body safely, falling back to $_POST for form/multipart requests. */
function api_json_body(): array
{
    $raw = file_get_contents('php://input');
    if (is_string($raw) && trim($raw) !== '') {
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) return $decoded;
    }
    return $_POST;
}

/** Extracts Bearer token from Authorization header (works under Apache/XAMPP and CGI/FastCGI). */
function api_bearer_token(): ?string
{
    $h = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? null;
    if ($h === null && function_exists('apache_request_headers')) {
        $headers = apache_request_headers();
        if (is_array($headers)) {
            foreach ($headers as $k => $v) {
                if (strtolower((string)$k) === 'authorization') {
                    $h = (string)$v;
                    break;
                }
            }
        }
    }
    if (!is_string($h) || !preg_match('/^\s*Bearer\s+([A-Za-z0-9._-]{32,128})\s*$/i', $h, $m)) {
        return null;
    }
    return $m[1];
}

/** Issues a new 90-day Bearer token for $userId. Stores only its SHA-256 hash. */
function api_token_issue(int $userId, string $deviceName = '', int $ttlDays = 90): array
{
    $q = db()->prepare('SELECT id, password_hash FROM users WHERE id = ?');
    $q->execute([$userId]);
    $u = $q->fetch();
    if (!$u) throw new InvalidArgumentException('User not found.');

    $plain = bin2hex(random_bytes(32));
    $hash = hash('sha256', $plain);
    $pwv = password_version($u['password_hash']);
    $deviceName = mb_substr(trim($deviceName), 0, 100);
    $expiresAt = date('Y-m-d H:i:s', time() + max(1, $ttlDays) * 86400);

    db()->prepare('INSERT INTO api_tokens (user_id, token_hash, pw_version, device_name, expires_at) VALUES (?,?,?,?,?)')
        ->execute([$userId, $hash, $pwv, $deviceName, $expiresAt]);

    return ['token' => $plain, 'expires_at' => $expiresAt];
}

/** Resolves a Bearer token to a sanitized user array, or null if invalid, expired, or password changed. */
function api_token_user(?string $plainToken): ?array
{
    if ($plainToken === null || $plainToken === '') return null;
    $hash = hash('sha256', $plainToken);
    $q = db()->prepare('SELECT t.id AS token_id, t.pw_version, t.expires_at,
        u.id, u.name, u.email, u.area, u.phone, u.uses, u.is_admin, u.rates_helper, u.listings_helper, u.password_hash
        FROM api_tokens t JOIN users u ON u.id = t.user_id
        WHERE t.token_hash = ? AND t.expires_at > NOW() LIMIT 1');
    $q->execute([$hash]);
    $row = $q->fetch();
    if (!$row) return null;
    if (!hash_equals((string)$row['pw_version'], password_version($row['password_hash']))) {
        db()->prepare('DELETE FROM api_tokens WHERE id = ?')->execute([$row['token_id']]);
        return null;
    }
    db()->prepare('UPDATE api_tokens SET last_used_at = NOW() WHERE id = ?')->execute([$row['token_id']]);
    return api_user_format($row);
}

/** A person's own profile. The phone goes to nobody else through the API. */
function api_user_format(array $u): array
{
    return ['id' => (int)$u['id'], 'name' => $u['name'], 'email' => $u['email'], 'area' => $u['area'], 'phone' => $u['phone'],
        'uses' => array_values(array_filter(explode(',', (string)$u['uses']))), 'is_admin' => (bool)$u['is_admin'], 'rates_helper' => (bool)$u['rates_helper'],
        'listings_helper' => (bool)$u['listings_helper']];
}

/** One list with its true dates; the app works out "Yesterday" itself, so a saved copy never looks new. */
function api_mandi_list(string $list): array
{
    $l = mandi_list($list);
    return ['date' => $l['date'] ?? null, 'share' => mandi_share($list), 'items' => array_map(function (array $r) use ($list): array {
        return api_mandi_item($r, $list) + ['date' => $r['rate_date'], 'range' => mandi_range($r['price_min'], $r['price_max']), 'change' => $r['change']];
    }, $l['rows'] ?? [])];
}

function api_mandi_item(array $i, string $list): array
{
    $u = MANDI_LISTS[$list];
    return ['id' => (int)$i['id'], 'name_en' => $i['name_en'], 'name_ur' => $i['name_ur'], 'group' => $i['grp'], 'unit_en' => $i["{$u}_en"], 'unit_ur' => $i["{$u}_ur"]];
}

/** Ready-made reasons are saved in English; the person reads them in their own language. */
function api_reason(array $row): ?string
{
    return isset($row['reject_reason']) ? t($row['reject_reason']) : null;
}

/** A notice with everything about it; title, body, poster and expires_at are what app 1.2 reads. */
function api_notice_format(array $n): array
{
    $keys = ['title', 'body', 'poster', 'expires_at', 'created_at', 'type', 'lost', 'area', 'place', 'starts_at', 'ends_at', 'phone', 'whatsapp', 'source', 'photos'];
    return ['id' => (int)$n['id'], 'sponsored' => !empty($n['sponsored']), 'official' => (bool)$n['official'], 'important' => (bool)$n['important']] + array_intersect_key($n, array_flip($keys));
}

/** One month for the app. A wrong month is this month. */
function api_calendar_month(?string $ym): array
{
    $today = date('Y-m-d');
    $ym = calendar_month($ym, $today)['ym'];
    $first = "$ym-01";
    $tag = function (string $ymd, bool $confirmed) use ($today): ?string { return $confirmed ? 'confirmed' : ($ymd < $today ? null : 'expected'); };
    $days = [];
    foreach (calendar_days($first, date('Y-m-t', strtotime($first))) as $ymd => $d) {
        $days[] = ['date' => $ymd, 'hijri_day' => $d['h'][0], 'hijri' => hijri_format($d['h']), 'tag' => $tag($ymd, $d['confirmed']), 'islamic' => $d['islamic'], 'holidays' => $d['holidays'],
            'events' => array_map(function (array $x): array { return array_intersect_key($x, ['id' => 1, 'title' => 1, 'when' => 1, 'place' => 1]); }, $d['events'])];
    }
    $coming = array_map(function (array $x) use ($tag): array {
        return ['name' => $x['name'], 'date' => $x['date'], 'date_label' => fmt_date($x['date']), 'days' => $x['days'], 'tag' => $x['confirmed'] === null ? null : $tag($x['date'], $x['confirmed'])];
    }, calendar_coming($today));
    return ['month' => $ym, 'title' => calendar_title($ym), 'hijri' => calendar_hijri_span($ym), 'today' => $today, 'days' => $days, 'coming' => $coming];
}

/** Sehri and iftar for the app; a table is null when its times cannot be had, and all are outside the window. */
function api_ramadan(): array
{
    $w = ramadan_window(date('Y-m-d'));
    $tables = [];
    foreach (array_keys(PRAYER_FIQH) as $f) $tables[$f] = $w['open'] ? ramadan_table($w['hy'], $f) : null;
    return ['open' => $w['open'], 'year' => $w['hy'], 'starts' => $w['starts'], 'starts_label' => fmt_date($w['starts']), 'ends' => $w['ends'], 'confirmed' => $w['confirmed'], 'eid' => $w['eid'], 'eid_confirmed' => $w['eid_confirmed'], 'tables' => $tables];
}

/** The person's own notice: also its status and the reason. */
function api_own_notice_format(array $n): array
{
    return api_notice_format($n) + ['status' => $n['status'], 'reject_reason' => api_reason($n)];
}

/** A job with everything about it; title, employer, area, description and contact are what app 1.2 reads. */
function api_job_format(array $j): array
{
    $keys = ['title', 'employer', 'area', 'description', 'contact', 'expires_at', 'created_at', 'kind', 'job_time', 'open_to', 'phone', 'whatsapp', 'address', 'website', 'source'];
    return ['id' => (int)$j['id'], 'sponsored' => !empty($j['sponsored']), 'shop_id' => $j['shop_id'], 'photos' => $j['photos'],
        'posts' => array_map(function ($p) { return ['seats' => (int)$p['seats']] + array_intersect_key($p, array_flip(['name', 'type', 'education', 'needs', 'pay'])); }, $j['posts'])]
        + array_intersect_key($j, array_flip($keys));
}

/** The person's own job: also its status, the reason, and the shop it was sent for. */
function api_own_job_format(array $j): array
{
    return api_job_format($j) + ['status' => $j['status'], 'reject_reason' => api_reason($j), 'business_id' => $j['business_id'] === null ? null : (int)$j['business_id']];
}

function api_token_revoke(?string $plainToken): void
{
    if ($plainToken === null || $plainToken === '') return;
    db()->prepare('DELETE FROM api_tokens WHERE token_hash = ?')->execute([hash('sha256', $plainToken)]);
}

function api_current_user(): ?array
{
    return api_token_user(api_bearer_token());
}

/**
 * Stops with 429 once an hourly limit is reached. Members get their own limit. Guests have no session here and any id
 * they send could be faked, so they are limited by IP alone (never one bucket shared by every guest).
 */
function api_rate_limit(string $scope, ?array $user, int $perUser, int $perIp): void
{
    if (!api_rate_ok($scope, $user, $_SERVER['REMOTE_ADDR'] ?? '', $perUser, $perIp)) {
        api_error('Rate limit reached. Please wait a while and try again.', 429);
    }
}

function api_rate_ok(string $scope, ?array $user, string $ip, int $perUser, int $perIp): bool
{
    return $user
        ? rate_ok($scope, 'user:' . $user['id'], $ip, $perUser, $perIp)
        : rate_ok($scope, 'ip:' . $ip, $ip, $perIp, $perIp);
}

/** Donor for JSON. The number is there only after this member opened it; last_donated is what app 1.2 reads, last_gave has no day. */
function api_donor_format(array $r, bool $opened = false): array
{
    return [
        'id' => (int)$r['id'],
        'name' => $r['name'],
        'blood_group' => $r['blood_group'],
        'area' => $r['area'],
        'phone' => $opened ? $r['phone'] : null,
        'whatsapp' => $opened ? $r['whatsapp'] : null,
        'best_time' => $opened ? $r['best_time'] : null,
        'last_donated' => null,
        'last_gave' => $r['last_donated'] === null ? null : substr($r['last_donated'], 0, 7),
        'available' => true,
    ];
}

/** App 1.2 shows numbers in its list: it opens them like "Show number", until the day's limit is reached. */
function api_donors_old(array $rows, ?array $viewer): array
{
    $more = $viewer !== null;
    return array_map(function (array $r) use (&$more, $viewer): array {
        if ($more) try { donor_open((int)$r['id'], $viewer); } catch (InvalidArgumentException $e) { $more = false; }
        return api_donor_format($r, $more);
    }, $rows);
}

function api_blood_format(array $r): array
{
    return ['id' => (int)$r['id'], 'bags' => (int)$r['bags'], 'givers' => blood_givers($r['blood_group'])]
        + array_intersect_key($r, array_flip(['blood_group', 'hospital', 'area', 'needed_at', 'contact_name', 'phone', 'whatsapp', 'note']));
}

/** The person's own request: also its status and the reason. */
function api_own_blood_format(array $r): array
{
    return api_blood_format($r) + ['status' => $r['status'], 'reject_reason' => api_reason($r)];
}

function api_require_user(): array
{
    $u = api_current_user();
    if (!$u) api_error('Unauthorized.', 401);
    return $u;
}

/** Registers or updates a mobile device's FCM push token and subscribed topics. */
function api_device_register(?int $userId, array $data): array
{
    $token = trim((string)($data['fcm_token'] ?? ''));
    if (strlen($token) < 20 || strlen($token) > 255) {
        throw new InvalidArgumentException('Invalid FCM token.');
    }
    $platform = strtolower(trim((string)($data['platform'] ?? 'android')));
    if (!in_array($platform, ['android', 'ios'], true)) $platform = 'android';
    $lang = strtolower(trim((string)($data['lang'] ?? lang()))) === 'ur' ? 'ur' : 'en';
    $area = trim((string)($data['area'] ?? ''));
    $area = $area === '' ? null : mb_substr($area, 0, 100);

    $rawTopics = $data['topics'] ?? API_PUSH_TOPICS;
    if (is_string($rawTopics)) $rawTopics = array_map('trim', explode(',', $rawTopics));
    if (!is_array($rawTopics)) $rawTopics = API_PUSH_TOPICS;
    $topics = array_values(array_intersect(API_PUSH_TOPICS, array_map('strtolower', array_map('strval', $rawTopics))));
    $topicsStr = implode(',', $topics);

    db()->prepare('INSERT INTO device_push_tokens (user_id, fcm_token, platform, lang, area, topics)
        VALUES (?,?,?,?,?,?)
        ON DUPLICATE KEY UPDATE user_id = COALESCE(VALUES(user_id), user_id),
        platform = VALUES(platform), lang = VALUES(lang), area = VALUES(area), topics = VALUES(topics)')
        ->execute([$userId, $token, $platform, $lang, $area, $topicsStr]);

    return ['fcm_token' => $token, 'platform' => $platform, 'lang' => $lang, 'area' => $area, 'topics' => $topics];
}

/** Formats a business row cleanly for JSON responses. */
/** $d: this business's part of details_for(), when the caller has already read it for the whole list. */
function api_listing_format(array $b, ?array $d = null): array
{
    $d = $d ?? details_for([$b['id']])[$b['id']] ?? [];
    return [
        'id' => (int)$b['id'],
        'name' => $b['name'],
        'category' => $b['category'],
        'category_label' => category_label($b['category']),
        'area' => $b['area'] ?? null,
        'phone' => $b['phone'] ?? null,
        'address' => $b['address'] ?? null,
        'lat' => isset($b['lat']) && $b['lat'] !== null ? (float)$b['lat'] : null,
        'lng' => isset($b['lng']) && $b['lng'] !== null ? (float)$b['lng'] : null,
        'distance_km' => isset($b['distance_km']) && $b['distance_km'] !== null ? round((float)$b['distance_km'], 2) : null,
        'hours' => $b['hours'] ?? null,
        'description' => $b['description'] ?? null,
        'verified' => !empty($b['verified_at']),
        'has_owner' => !empty($b['owner_id']),
        'status' => $b['status'] ?? 'approved',
        'sponsored' => !empty($b['sponsored']),
        'photos' => paid_active($b['featured_until'] ?? null)
            ? array_map(function ($f) { return APP_URL . '/photo.php?f=' . $f; }, listing_photos((int)$b['id'])) : [],
        'details' => details_rows($b, $d),
        'tags' => details_tags($b, $d),
        'open' => assistant_is_open_now($b['hours'] ?? null),
        'checked' => details_checked_line($b),
        'checked_old' => details_old($b),
    ];
}

function api_listings_format(array $items): array
{
    $d = details_for(array_column($items, 'id'));
    return array_map(function (array $b) use ($d) { return api_listing_format($b, $d[$b['id']] ?? []); }, $items);
}

/** Bootstrap payload for app startup & offline sync (categories, prayer adjustments, Hijri offset, today's times). */
function api_bootstrap_data(bool $includeRemote = true): array
{
    $counts = listing_category_counts();
    $cats = [];
    foreach (categories_all() as $slug => $c) {
        $cats[] = [
            'slug' => $slug,
            'name_en' => $c['name_en'],
            'name_ur' => $c['name_ur'],
            'icon' => $c['icon'],
            'sort' => (int)$c['sort'],
            'count' => (int)($counts[$slug] ?? 0),
        ];
    }

    $adjustments = [];
    foreach (array_keys(PRAYER_FIQH) as $f) {
        $adjustments[$f] = [];
        foreach (PRAYERS as $p) {
            $adjustments[$f][$p] = prayer_adjustment($f, $p);
        }
    }

    $hijriOffset = (int)setting_get('hijri_offset', '0');

    return [
        'app' => [
            'name' => 'Apna Dera',
            'min_version' => API_MIN_APP_VERSION,
            'city' => 'Dera Ismail Khan',
            'lat' => DIK_LAT,
            'lng' => DIK_LNG,
            'timezone' => 'Asia/Karachi',
        ],
        'categories' => $cats,
        'blood_groups' => BLOOD_GROUPS,
        'prayer' => [
            'hijri_offset' => $hijriOffset,
            'hijri_today' => hijri_today(),
            'ramadan_open' => ramadan_window(date('Y-m-d'))['open'],
            'adjustments' => $adjustments,
            'today' => $includeRemote ? prayer_all() : null,
        ],
        'sponsor' => ($s = home_sponsor()) ? api_listing_format($s) : null,
        'weather' => $includeRemote ? weather_now() : null,
        'server_time' => date('c'),
    ];
}

/** Structured Ask DIS reply for mobile clients (plain text + native cards + follow-up chips). */
function api_ask_structured(string $q, ?array $user, ?float $lat = null, ?float $lng = null, array $history = [], string $module = ''): array
{
    // $module: the app's screen this was asked from; it only helps a question that names no subject itself
    [$lat, $lng, $farKm] = visitor_location($lat, $lng);
    $a = shop_answer($q, $lat, $lng, $history) ?? followup_answer($q, $user, $lat, $lng, module_history($history, $module))
        ?? assistant_answer(module_question($q, $module), $user, true, $lat, $lng);
    $unanswered = $a['unanswered'] ?? [];
    $aiText = null;
    $cards = [];

    // Extract referenced business IDs from local HTML cards so mobile gets native tappable cards.
    if (preg_match_all('/data-biz-id="(\d+)"/', (string)$a['html'], $m)) {
        $ids = array_values(array_unique(array_map('intval', $m[1])));
        foreach ($ids as $id) {
            $b = listing_get($id);
            if ($b) {
                if ($lat !== null && $lng !== null && $b['lat'] !== null && $b['lng'] !== null) {
                    $b['distance_km'] = api_haversine_km($lat, $lng, (float)$b['lat'], (float)$b['lng']);
                }
                $cards[] = api_listing_format($b);
            }
        }
    }

    if (!$a['understood']) {
        $aiText = ai_answer($q, null, $history);
        if ($aiText !== null) {
            $matched = assistant_attach_distances(ai_matched_places($aiText, ai_last_places()), $q, $lat, $lng);
            foreach ($matched as $b) $cards[] = api_listing_format($b);
        }
    } elseif ($unanswered) {
        $aiQ = count($unanswered) === 1
            ? $unanswered[0]
            : implode("\n", array_map(function ($c, $i) { return ($i + 1) . ') ' . $c; }, $unanswered, array_keys($unanswered)));
        $aiText = ai_answer($aiQ, null, $history);
        if ($aiText !== null) {
            $matched = assistant_attach_distances(ai_matched_places($aiText, ai_last_places()), $q, $lat, $lng);
            foreach ($matched as $b) $cards[] = api_listing_format($b);
        }
    }

    $jobs = [];
    if (preg_match_all('/job\.php\?id=(\d+)/', (string)$a['html'], $m)) $jobs = array_values(array_filter(array_map('job_get', array_unique(array_map('intval', $m[1]))), 'job_live'));

    $notices = [];
    if (preg_match_all('/notice\.php\?id=(\d+)/', (string)$a['html'], $m)) $notices = array_values(array_filter(array_map('notice_get', array_unique(array_map('intval', $m[1]))), 'notice_live'));

    $blood = [];
    if (preg_match_all('/blood\.php\?id=(\d+)/', (string)$a['html'], $m)) $blood = array_values(array_filter(array_map('blood_get', array_unique(array_map('intval', $m[1]))), 'blood_live'));

    listing_stat_add(array_column($cards, 'id'), 'shown');
    assistant_log($q, $a['intent'], $a['understood'], $aiText !== null);

    $followups = [];
    if (!in_array($a['intent'], ['out_of_scope', 'urgent'], true)) {
        $followups = assistant_followups($aiText !== null ? 'ai' : $a['intent'], $a['category'] ?? null, ai_detect_lang($q), $q, $cards);
    }

    $localPlain = api_plain_text((string)$a['html']);
    $text = $aiText !== null
        ? (!$a['understood'] ? $aiText : trim($localPlain . "\n\n" . $aiText))
        : $localPlain;
    if (!in_array($a['intent'], ['out_of_scope', 'urgent'], true) && ($note = near_note($q, $lat, $farKm, $a['understood'] && $cards)) !== null) {
        $text = trim($note . "\n\n" . $text);
    }

    return [
        'text' => $text,
        'intent' => $a['intent'],
        'understood' => (bool)$a['understood'],
        'source' => $aiText !== null ? 'ai' : 'local',
        'cards' => $cards,
        'jobs' => array_map('api_job_format', $jobs),
        'notices' => array_map('api_notice_format', $notices),
        'blood' => array_map('api_blood_format', $blood),
        'followups' => array_values($followups),
        'see_all' => $aiText === null ? see_all($a['see'] ?? null, max(count($cards), count($jobs), count($notices))) : null,
    ];
}

/**
 * Pure: assistant HTML -> text for the app's bubble (also read aloud), one line per paragraph or row. Listing rows are
 * left out because the app shows them as cards, and so are paragraphs that are only a website link.
 */
function api_plain_text(string $html): string
{
    $html = preg_replace(['~<li [^>]*data-biz-id=.*?</li>~s', '~<p class="a-more"><a [^>]*>[^<]*</a></p>~'], '', $html);
    $html = preg_replace(['~<(li|p|br|hr|tr)\b[^>]*>~i', '~</(strong|span|a|b|td|th)>~i'], ["\n", ' '], $html);
    $lines = array_map(function ($l) { return trim(preg_replace(['/\s+/u', '/ (?=[.,،۔])/u'], [' ', ''], $l)); }, explode("\n", strip_tags($html)));
    return html_entity_decode(implode("\n", array_filter($lines, 'strlen')), ENT_QUOTES, 'UTF-8');
}

function api_haversine_km(float $lat1, float $lng1, float $lat2, float $lng2): float
{
    $dLat = deg2rad($lat2 - $lat1);
    $dLng = deg2rad($lng2 - $lng1);
    $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;
    return 6371.0 * 2.0 * asin(min(1.0, sqrt($a)));
}
