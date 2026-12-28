<?php
// Pieces shared by the forms, My account and the admin pages.

/** A validation error that knows its field, so the page can show it right under that field (public/forms.js). */
class FieldException extends InvalidArgumentException
{
    public string $field;

    public function __construct(string $field, string $message)
    {
        parent::__construct($message);
        $this->field = $field;
    }
}

/** The error of a failed form. Without JavaScript it stays where it is printed: above the form. */
function form_error($error): string
{
    if ($error === null || $error === '') return '';
    $field = $error instanceof FieldException ? ' data-field="' . e($error->field) . '"' : '';
    return '<p class="error" role="alert"' . $field . '>' . e($error instanceof Throwable ? $error->getMessage() : $error) . '</p>';
}

/** Coloured dot and word. $kind: on (live), wait, no (not accepted), off (hidden, taken down, expired). */
function status_dot(string $kind, string $label): string
{
    return '<span class="st ' . $kind . '">' . e($label) . '</span>';
}

/** Status as the person who sent it sees it. */
function status_own(array $row): string
{
    if ($row['status'] === 'pending') return status_dot('wait', t('Waiting for review'));
    if ($row['status'] === 'rejected') return status_dot('no', t('Not accepted'));
    if ($row['status'] === 'removed') return status_dot('off', t('Taken down'));
    if ($row['status'] === 'filled') return status_dot('off', t('Filled'));
    if ($row['status'] === 'solved') return status_dot('off', t('Solved'));
    if ($row['status'] === 'found') return status_dot('off', t('Blood found'));
    return isset($row['expires_at']) && notice_ended($row + ['ends_at' => null]) ? status_dot('off', t('Expired')) : status_dot('on', t('Live'));
}

function uses_label(string $use): string
{
    return ['business' => t('I own a business'), 'donor' => t('I want to donate blood'), 'hire' => t('I want to hire'), 'look' => t('Just looking')][$use] ?? $use;
}

/** The "What will you use Apna Dera for?" ticks. $post wins after a failed form. */
function uses_fields(string $saved, array $post): string
{
    $icons = ['business' => 'store', 'donor' => 'droplet', 'hire' => 'briefcase', 'look' => 'search'];
    $html = '';
    foreach (USER_USES as $k) {
        $on = $post ? !empty($post["use_$k"]) : in_array($k, explode(',', $saved), true);
        $html .= '<label class="pick"><input type="checkbox" name="use_' . $k . '" value="1"' . ($on ? ' checked' : '') . '>' . icon($icons[$k]) . '<span>' . e(uses_label($k)) . '</span></label>';
    }
    return '<fieldset class="picks"><legend>' . e(t('What will you use Apna Dera for?')) . '</legend><div data-error-for="uses">' . $html . '</div></fieldset>';
}

/** Where a new member goes: the one form they ticked, or My account with every next step. */
function uses_next(string $uses): string
{
    return ['business' => 'add.php', 'donor' => 'donor_edit.php', 'hire' => 'post_job.php'][$uses] ?? 'my.php';
}

/** Pages whose whole purpose is sending something: first the phone number, then back here. */
function require_phone(array $user): void
{
    if ((string)$user['phone'] === '') redirect('account.php?next=' . urlencode(basename($_SERVER['SCRIPT_NAME']) . (empty($_SERVER['QUERY_STRING']) ? '' : '?' . $_SERVER['QUERY_STRING'])));
}

/** One titled part of a form: help on the side, fields next to it. $fields is ready HTML. */
function form_part(string $title, string $help, string $fields): string
{
    return '<section><div><h2>' . e($title) . '</h2><p>' . e($help) . '</p></div><div class="fields">' . $fields . '</div></section>';
}

/** The whole business form for people: add, or correct and send again. $v returns the escaped value of a field. */
function business_form_parts(callable $v, ?string $hours, array $post, bool $hasPhoto, array $details = []): string
{
    $options = '<option value="">' . e(t('Choose…')) . '</option>';
    foreach (array_keys(categories_map()) as $k) $options .= '<option value="' . e($k) . '"' . ($v('category') === e($k) ? ' selected' : '') . '>' . e(category_label($k)) . '</option>';
    $position = '<div class="full loc">' . icon('map-pin') . '<span data-locate-status role="status">' . e(t('Stand at your shop, then add its place on the map.')) . '</span>'
        . '<button type="button" class="secondary sm" data-locate data-none="' . e(t('Location is not available on this device.')) . '" data-finding="' . e(t('Finding you…')) . '" data-added="' . e(t('Location added.')) . '" data-failed="' . e(t('Could not get your location.')) . '">' . e(t('Use my location')) . '</button></div>'
        . '<details class="full"><summary>' . e(t('Write the position yourself')) . '</summary><div class="fields"><label>' . e(t('Latitude')) . ' <input name="lat" dir="ltr" inputmode="decimal" value="' . $v('lat') . '"></label><label>' . e(t('Longitude')) . ' <input name="lng" dir="ltr" inputmode="decimal" value="' . $v('lng') . '"></label></div></details>';
    return form_part(t('The business'), t('What people see first in the directory.'),
            '<label class="full">' . e(t('Business name')) . ' <input name="name" dir="auto" required maxlength="200" value="' . $v('name') . '"></label>'
            . '<label>' . e(t('Category')) . ' <select name="category" required>' . $options . '</select></label>'
            . '<label>' . e(t('Area / Mohalla')) . ' <input name="area" dir="auto" required maxlength="100" value="' . $v('area') . '"></label>'
            . '<label class="full">' . e(t('Short description')) . ' <textarea name="description" dir="auto" maxlength="2000" rows="3" placeholder="' . e(t('For a doctor, write the specialty: heart, skin, child…')) . '">' . $v('description') . '</textarea></label>')
        . details_form_all(html_entity_decode($v('category'), ENT_QUOTES, 'UTF-8'), $details, $post, function (string $boxes): string { return form_part(t('Good to know'), t('Optional. Visitors see these first, and Lehar answers from them. Leave out what you are not sure about.'), $boxes); })
        . form_part(t('Contact and place'), t('Customers call this number and follow these directions.'),
            '<label>' . e(t('Phone')) . ' ' . phone_input(html_entity_decode($v('phone'), ENT_QUOTES, 'UTF-8')) . '</label>'
            . '<label>' . e(t('Address')) . ' <input name="address" dir="auto" maxlength="255" value="' . $v('address') . '"></label>' . $position)
        . form_part(t('Opening hours'), t('Days you leave out are shown as closed.'), hours_fields($hours, $post))
        . form_part(t('Proof'), t('Only our team sees this photo.'),
            '<label class="full drop">' . icon('store') . '<b>' . e($hasPhoto ? t('Add a new photo (optional)') : t('Add a photo of your shop front')) . '</b><small>' . e(t('The signboard must be readable. JPG, PNG or WebP, up to 5 MB.')) . '</small>'
            . '<input type="hidden" name="MAX_FILE_SIZE" value="5242880"><input type="file" name="proof" accept="image/jpeg,image/png,image/webp"' . ($hasPhoto ? '' : ' required') . '></label>');
}

/** "Today", "Yesterday", "5 days ago" for a time saved by the database (its clock may differ from PHP's). */
function days_ago(string $at): string
{
    static $today = null;
    $today = $today ?? (string)db()->query('SELECT CURDATE()')->fetchColumn();
    $n = (int)round((strtotime($today) - strtotime(substr($at, 0, 10))) / 86400);
    return $n <= 0 ? t('Today') : ($n === 1 ? t('Yesterday') : t('{n} days ago', ['n' => $n]));
}

/** First letters of a name for the round badge. */
function initials(string $name): string
{
    $w = preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY);
    return mb_strtoupper(mb_substr($w[0] ?? '?', 0, 1) . (count($w) > 1 ? mb_substr(end($w), 0, 1) : ''));
}

/** <option> list; $first is the choice for "nothing chosen yet". */
function options(array $list, string $chosen, ?string $first = null): string
{
    $html = $first === null ? '' : '<option value="">' . e($first) . '</option>';
    foreach ($list as $k => $label) $html .= '<option value="' . e((string)$k) . '"' . ((string)$k === $chosen ? ' selected' : '') . '>' . e($label) . '</option>';
    return $html;
}

/** What the job form shows: what was just sent, else the saved job, else a new one with the shop's own details filled in. */
function job_form_values(?array $job, array $post, ?array $shop): array
{
    if ($post) return ['posts' => job_posts_input($post) ?: [1 => []]] + $post;
    if (!$job) return ['kind' => $shop ? 'shop' : 'private', 'business_id' => $shop['id'] ?? '', 'area' => $shop['area'] ?? '', 'phone' => $shop['phone'] ?? '',
        'expires_at' => date('Y-m-d', strtotime('+14 days')), 'posts' => [1 => []]];
    if (isset(job_apply($job)['text'])) $job['address'] = $job['contact']; // an older job's own words about applying
    return ['phone' => job_apply($job)['phone'] ?? '', 'posts' => array_combine(range(1, count($job['posts'])), $job['posts'])] + $job;
}

/** The whole job form, for the poster and for the admin's edit. $v from job_form_values(). */
function job_form_parts(array $v, array $shops, array $photos): string
{
    $x = function (string $k) use ($v): string { return e((string)($v[$k] ?? '')); };
    $opt = ' <small class="opt">' . e(t('optional')) . '</small>';
    $kinds = job_kinds();
    if (!$shops) unset($kinds['shop']);
    $kind = isset($kinds[$v['kind'] ?? '']) ? $v['kind'] : 'private';
    $who = '';
    foreach ($kinds as $k => $label) $who .= '<label class="pick"><input type="radio" name="kind" value="' . $k . '"' . ($k === $kind ? ' checked' : '') . '><span>' . e($label) . '</span></label>';
    $shopList = '';
    foreach ($shops as $s) $shopList .= '<option value="' . (int)$s['id'] . '"' . ((string)$s['id'] === (string)($v['business_id'] ?? '') ? ' selected' : '') . ' data-area="' . e($s['area']) . '" data-phone="' . e($s['phone']) . '">' . e($s['name']) . '</option>';
    $posts = '';
    foreach (array_values($v['posts']) as $i => $p) {
        $n = $i + 1;
        $f = function (string $k) use ($p): string { return e((string)($p[$k] ?? '')); };
        $posts .= '<fieldset class="post" data-post><legend>' . e(t('Post')) . ' <span data-n>' . $n . '</span></legend>'
            . '<button class="quiet" name="remove_post" value="' . $n . '" formnovalidate' . (count($v['posts']) > 1 ? '' : ' hidden') . '>' . e(t('Remove')) . '</button>'
            . '<label class="wide">' . e(t('Post name')) . ' <input name="p' . $n . '_name" dir="auto" required minlength="2" maxlength="150" placeholder="' . e(t('Salesman, driver, teacher…')) . '" value="' . $f('name') . '"></label>'
            . '<label>' . e(t('Type of work')) . ' <select name="p' . $n . '_type" required>' . options(job_types(), (string)($p['type'] ?? ''), t('Choose…')) . '</select></label>'
            . '<label>' . e(t('People needed')) . ' <input type="number" name="p' . $n . '_seats" min="1" max="9999" required value="' . ($f('seats') ?: '1') . '"></label>'
            . '<label>' . e(t('Education')) . ' <select name="p' . $n . '_education">' . options(job_education(), (string)($p['education'] ?? 'any')) . '</select></label>'
            . '<label><span>' . e(t('Salary')) . $opt . '</span> <input name="p' . $n . '_pay" dir="auto" maxlength="60" placeholder="' . e(t('Rs 25,000 a month')) . '" value="' . $f('pay') . '"></label>'
            . '<label class="all"><span>' . e(t('Experience or skills')) . $opt . '</span> <input name="p' . $n . '_needs" dir="auto" maxlength="200" value="' . $f('needs') . '"></label></fieldset>';
    }
    return '<button style="display:none"></button>' // Enter in a field presses the first button of a form: it must send, not remove a post
        . form_part(t('Who is hiring'), $shops ? t('Your approved shop is filled in for you.') : t('Write the shop, family or office that needs people.'),
            '<div class="full kinds" data-error-for="kind" role="radiogroup" aria-label="' . e(t('Who is hiring')) . '">' . $who . '</div>'
            . ($shops ? '<label class="if-shop">' . e(t('My shop')) . ' <select name="business_id" data-shop>' . $shopList . '</select></label>' : '')
            . '<label class="if-other">' . e(t('Employer, shop or office')) . ' <input name="employer" dir="auto" maxlength="150" value="' . $x('employer') . '"></label>'
            . '<label>' . e(t('Area / Mohalla')) . ' <input name="area" dir="auto" required minlength="2" maxlength="100" value="' . $x('area') . '"></label>')
        . form_part(t('Advertisement picture'), t('If you have a printed or newspaper advertisement, add it here. Everyone will see it.'),
            photo_fields($photos, $v)
            . '<label class="full"><span>' . e(t('Where is it from?')) . $opt . '</span> <input name="source" dir="auto" maxlength="150" placeholder="' . e(t('Newspaper and date, or website')) . '" value="' . $x('source') . '"></label>')
        . form_part(t('Posts'), t('Write each post in the advertisement, so people and Lehar can find it.'),
            '<div class="full" data-posts data-error-for="posts" data-max="' . JOB_MAX_POSTS . '">' . $posts . '</div>'
            . '<button class="secondary add" name="add_post" value="1" formnovalidate' . (count($v['posts']) < JOB_MAX_POSTS ? '' : ' hidden') . '>' . icon('plus') . e(t('Add another post')) . '</button>')
        . form_part(t('Work and details'), t('These are for all the posts above.'),
            '<label>' . e(t('Job time')) . ' <select name="job_time">' . options(job_times(), (string)($v['job_time'] ?? 'full')) . '</select></label>'
            . '<label>' . e(t('Open to')) . ' <select name="open_to">' . options(job_open_to(), (string)($v['open_to'] ?? 'any')) . '</select></label>'
            . '<label class="full">' . e(t('Details')) . ' <textarea name="description" dir="auto" maxlength="3000" rows="4" placeholder="' . e(t('Duties, days and hours, age, meals or a room')) . '">' . $x('description') . '</textarea></label>')
        . form_part(t('How to apply'), t('Fill in at least one. Everyone sees these once the job is live.'),
            '<label>' . e(t('Phone')) . ' ' . phone_input((string)($v['phone'] ?? ''), false) . '</label>'
            . '<label>' . e(t('WhatsApp')) . ' <input type="tel" name="whatsapp" dir="ltr" maxlength="20" placeholder="0300-1234567" value="' . $x('whatsapp') . '"></label>'
            . '<label>' . e(t('Address to visit or send papers')) . ' <input name="address" dir="auto" maxlength="200" value="' . $x('address') . '"></label>'
            . '<label>' . e(t('Website link')) . ' <input name="website" dir="ltr" inputmode="url" maxlength="255" placeholder="https://" value="' . $x('website') . '"></label>'
            . '<label>' . e(t('Last date to apply')) . ' <input type="date" name="expires_at" required min="' . date('Y-m-d') . '" max="' . date('Y-m-d', strtotime('+60 days')) . '" value="' . $x('expires_at') . '"></label>');
}

/** "Add another post" and "Remove" without JavaScript: the same form again with one post more or less, or null for a real send. */
function job_form_step(array $post): ?array
{
    if (!isset($post['add_post']) && !isset($post['remove_post'])) return null;
    $posts = array_values(job_posts_input($post));
    if (isset($post['add_post'])) $posts[] = [];
    elseif (count($posts) > 1) array_splice($posts, max(0, (int)$post['remove_post'] - 1), 1);
    return ['posts' => array_slice($posts, 0, JOB_MAX_POSTS)] + $post;
}

/** "Approved shop" or "Government" next to the employer. */
function job_badge(array $j): string
{
    if ($j['kind'] === 'government') return ' <span class="gov">' . e(t('Government')) . '</span>';
    return $j['shop_id'] ? ' <span class="proof ok">' . icon('check') . e(t('Approved shop')) . '</span>' : '';
}

function post_pictures(array $files): string
{
    $html = '';
    foreach ($files as $i => $f) $html .= '<li><a href="photo.php?f=' . e($f) . '" target="_blank"><img loading="lazy" src="photo.php?f=' . e($f) . '" alt="' . e(t('Picture {n}', ['n' => $i + 1])) . '"></a></li>';
    return '<ul class="ads">' . $html . '</ul>';
}

/** Up to three pictures: the saved ones with "Remove", then the box for new ones. */
function photo_fields(array $photos, array $v): string
{
    $have = '';
    foreach ($photos as $i => $f) {
        $id = 'drop_' . substr($f, 0, 32);
        $have .= '<li><a href="photo.php?f=' . e($f) . '" target="_blank"><img src="photo.php?f=' . e($f) . '" alt="' . e(t('Picture {n}', ['n' => $i + 1])) . '"></a><label><input type="checkbox" name="' . $id . '" value="1"' . (empty($v[$id]) ? '' : ' checked') . '> ' . e(t('Remove')) . '</label></li>';
    }
    return ($have ? '<ul class="full thumbs">' . $have . '</ul>' : '')
        . '<label class="full drop">' . icon('image') . '<b>' . e(t('Add up to {n} pictures', ['n' => POST_MAX_PHOTOS])) . '</b><small>' . e(t('The writing must be readable. JPG, PNG or WebP, up to 5 MB each.')) . '</small>'
        . '<input type="hidden" name="MAX_FILE_SIZE" value="5242880"><input type="file" name="photos[]" data-error-for="photos" multiple accept="image/jpeg,image/png,image/webp"></label>';
}

/* ---- Notices ---- */

/** [icon, colour] of a type of notice. */
function notice_look(string $type): array
{
    return ['cut' => ['zap', 'amber'], 'road' => ['map-pin', 'amber'], 'office' => ['landmark', 'green'], 'event' => ['calendar', 'blue'], 'lost' => ['search', 'blue'], 'death' => ['moon-star', 'blue']][$type] ?? ['megaphone', 'amber'];
}

/** The type in words; for lost and found, which of the two. */
function notice_kind(array $n): string
{
    return $n['lost'] ? ($n['lost'] === 'lost' ? t('Lost') : t('Found')) : notice_types()[$n['type']] ?? t('Other');
}

/** Whether our team checked the source. */
function notice_badge(array $n): string
{
    return $n['official'] ? ' <span class="proof ok">' . icon('check') . e(t('Official')) . '</span>' : ' <span class="mem">' . e(t('Shared by a member')) . '</span>';
}

function notice_important(array $n): string
{
    return $n['important'] ? ' <span class="imp">' . e(t('Important')) . '</span>' : '';
}

/** The admin's two ticks. */
function notice_marks(array $n): string
{
    return (in_array($n['type'], NOTICE_PROVEN, true) ? '<label><input type="checkbox" name="official" value="1"' . ($n['official'] ? ' checked' : '') . '> ' . e(t('I checked the source: show "Official"')) . '</label>' : '')
        . '<label><input type="checkbox" name="important" value="1"' . ($n['important'] ? ' checked' : '') . '> ' . e(t('Important: show it as a popup to everyone')) . '</label>';
}

/** What the notice form shows: what was just sent, else the saved notice, else a new one. $copy: an ended notice posted again needs new times. */
function notice_form_values(?array $n, array $post, bool $copy = false): array
{
    if ($post) return $post;
    $new = ['expires_at' => date('Y-m-d', strtotime('+7 days'))];
    if (!$n) return $new;
    return ($copy ? $new + ['starts_at' => '', 'ends_at' => ''] : []) + $n;
}

/**
 * The whole notice form, for the poster and for the admin's edit. data-for names the types a field belongs to; forms.js hides
 * the rest. Without JavaScript all fields show and the server ignores those that do not belong.
 */
function notice_form_parts(array $v, array $photos): string
{
    $x = function (string $k) use ($v): string { return e((string)($v[$k] ?? '')); };
    $opt = ' <small class="opt">' . e(t('optional')) . '</small>';
    $types = notice_types();
    $type = isset($types[$v['type'] ?? '']) ? $v['type'] : '';
    $pick = '';
    foreach ($types as $k => $label) $pick .= '<label class="pick"><input type="radio" name="type" value="' . $k . '" required' . ($k === $type ? ' checked' : '') . '><span>' . e($label) . '</span></label>';
    $time = function (string $k, string $for, string $must, string $label) use ($v): string {
        $at = substr(str_replace(' ', 'T', (string)($v[$k] ?? '')), 0, 16);
        return '<label data-for="' . $for . '" data-must="' . $must . '">' . e($label) . ' <input type="datetime-local" name="' . $k . '" max="' . date('Y-m-d\T23:59', strtotime($k === 'ends_at' ? '+60 days' : '+1 year')) . '" value="' . e($at) . '"></label>';
    };
    return form_part(t('Type of notice'), t('The form asks only what this type needs.'), '<div class="full kinds" data-types data-error-for="type" role="radiogroup" aria-label="' . e(t('Type of notice')) . '">' . $pick . '</div>')
        . form_part(t('The notice'), t('Your name is shown with it. Shop sales and offers are not accepted here.'),
            '<label data-for="lost" data-must="lost">' . e(t('Lost or found?')) . ' <select name="lost">' . options(['lost' => t('I lost something'), 'found' => t('I found something')], (string)($v['lost'] ?? ''), t('Choose…')) . '</select></label>'
            . '<label class="full">' . e(t('Title')) . ' <input name="title" dir="auto" required minlength="5" maxlength="150" value="' . $x('title') . '"></label>'
            . '<label class="full">' . e(t('Details')) . ' <textarea name="body" dir="auto" required minlength="10" maxlength="2000" rows="4">' . $x('body') . '</textarea></label>'
            . '<p class="full hint" data-for="lost">' . e(t('Found something? Keep one detail to yourself, so the real owner can prove it is theirs.')) . '</p>')
        . form_part(t('When and where'), t('The notice ends by itself when its time is over.'),
            '<label>' . e(t('Area / Mohalla')) . ' <input name="area" dir="auto" required minlength="2" maxlength="100" placeholder="' . e(t('Saddar, Cantt')) . '" value="' . $x('area') . '"></label>'
            . '<label data-for="event death" data-must="event death">' . e(t('Place')) . ' <input name="place" dir="auto" maxlength="150" value="' . $x('place') . '"></label>'
            . $time('starts_at', 'cut road office event death', 'cut road event death', t('Starts'))
            . $time('ends_at', 'cut road event', 'cut road', t('Ends'))
            . '<label data-for="office lost other" data-must="office lost other">' . e(t('Show until')) . ' <input type="date" name="expires_at" min="' . date('Y-m-d') . '" max="' . date('Y-m-d', strtotime('+60 days')) . '" value="' . $x('expires_at') . '"></label>')
        . form_part(t('Pictures'), t('An event poster, an office letter, or the lost thing. Everyone will see them.'), photo_fields($photos, $v))
        . '<div data-for="cut road office">' . form_part(t('Proof'), t('Write where this news is from, or add a picture of the letter above. Our team checks it.'),
            '<label class="full">' . e(t('Where is it from?')) . ' <input name="source" dir="auto" maxlength="150" placeholder="' . e(t('Office name, letter or website')) . '" value="' . $x('source') . '"></label>') . '</div>'
        . form_part(t('Contact'), t('Everyone sees this. It is needed for lost and found.'),
            '<label><span>' . e(t('Phone')) . $opt . '</span> ' . phone_input((string)($v['phone'] ?? ''), false) . '</label>'
            . '<label><span>' . e(t('WhatsApp')) . $opt . '</span> <input type="tel" name="whatsapp" dir="ltr" maxlength="20" placeholder="0300-1234567" value="' . $x('whatsapp') . '"></label>');
}

/** Where an approved donor stands; the same words for the donor and the admin. */
function donor_dot(array $d): string
{
    switch (donor_state($d)) {
        case 'on': return status_dot('on', t('On the list'));
        case 'away': return status_dot('off', t('Not available'));
        case 'rest': return status_dot('off', t('Gave recently, back on {date}', ['date' => fmt_date(date('Y-m-d', strtotime($d['last_donated'] . ' +' . DONOR_REST_DAYS . ' days')))]));
        case 'ask': return status_dot('wait', t('Must confirm'));
        case 'hidden': return status_dot('off', t('Hidden by our team'));
    }
    return status_own($d);
}

/** Blood groups for a select box; the marks keep "A+" in order in Urdu. */
function blood_options(): array
{
    return array_combine(BLOOD_GROUPS, array_map(function ($g) { return "\u{2066}$g\u{2069}"; }, BLOOD_GROUPS));
}

/** Rows of blood requests, each a link to its page. */
function blood_rows(array $rows): string
{
    $html = '';
    foreach ($rows as $r) {
        $soon = $r['needed_at'] < date('Y-m-d', strtotime('+2 days'));
        $html .= '<a class="job" href="blood.php?id=' . (int)$r['id'] . '"><strong dir="ltr" class="blood">' . e($r['blood_group']) . '</strong><span class="t"><b>' . e(blood_title($r)) . '</b><span class="by">'
            . ($soon ? '<span class="imp">' . e(blood_soon($r)) . '</span>' : e(blood_soon($r))) . '</span><span class="meta"><span>' . e(blood_when($r)) . '</span><span><bdi>' . e($r['area']) . '</bdi></span></span></span></a>';
    }
    return '<div class="sheet">' . $html . '</div>';
}

/** The whole "Ask for blood" form, for the person and for the admin's edit. */
function blood_form_parts(array $v): string
{
    $x = function (string $k) use ($v): string { return e((string)($v[$k] ?? '')); };
    $opt = ' <small class="opt">' . e(t('optional')) . '</small>';
    return form_part(t('What is needed'), t('Write the group on the hospital slip.'),
            '<label>' . e(t('Blood group')) . ' <select name="blood_group" required>' . options(blood_options(), (string)($v['blood_group'] ?? ''), t('Choose…')) . '</select></label>'
            . '<label>' . e(t('Bags')) . ' <input type="number" name="bags" min="1" max="10" required value="' . ($x('bags') ?: '1') . '"></label>'
            . '<label class="full">' . e(t('Needed by')) . ' <input type="datetime-local" name="needed_at" required min="' . date('Y-m-d\TH:i') . '" max="' . date('Y-m-d\TH:i', strtotime('+' . BLOOD_MAX_DAYS . ' days')) . '" value="' . e(str_replace(' ', 'T', substr((string)($v['needed_at'] ?? ''), 0, 16))) . '"></label>')
        . form_part(t('Hospital'), t('Donors come here.'),
            '<label>' . e(t('Hospital')) . ' <input name="hospital" dir="auto" required minlength="2" maxlength="150" value="' . $x('hospital') . '"></label>'
            . '<label>' . e(t('Area')) . ' <input name="area" dir="auto" required minlength="2" maxlength="100" value="' . $x('area') . '"></label>')
        . form_part(t('Contact'), t('Everyone sees this. Do not write the name or illness of the patient.'),
            '<label>' . e(t('Contact name')) . ' <input name="contact_name" dir="auto" required minlength="2" maxlength="100" value="' . $x('contact_name') . '"></label>'
            . '<label>' . e(t('Phone')) . ' ' . phone_input((string)($v['phone'] ?? '')) . '</label>'
            . '<label class="full"><span>' . e(t('WhatsApp')) . $opt . '</span> <input type="tel" name="whatsapp" dir="ltr" maxlength="20" placeholder="0300-1234567" value="' . $x('whatsapp') . '"></label>'
            . '<label class="full"><span>' . e(t('Note')) . $opt . '</span> <textarea name="note" dir="auto" rows="2" maxlength="300" placeholder="' . e(t('Which gate or ward to come to')) . '">' . $x('note') . '</textarea></label>');
}

/** "Report a problem" or "Report a caller", closed until it is needed. $fields is ready HTML: hidden inputs and extra boxes. */
function report_form(string $kind, string $action, string $label, string $fields): string
{
    return '<details class="ext rep"><summary class="btn secondary sm">' . e($label) . '</summary><form method="post" action="' . $action . '">' . csrf_field() . $fields
        . '<label>' . e(t('What happened?')) . ' <select name="reason" required>' . options(report_reasons($kind), '', t('Choose…')) . '</select></label>'
        . '<label>' . e(t('Note (optional)')) . ' <input name="note" dir="auto" maxlength="300"></label><button class="sm">' . e(t('Send report')) . '</button></form></details>';
}

/**
 * Popups: requests this donor can help with, then important notices. All are on the page, closed; popup.js opens the first this
 * device has not seen, one at a time. Only on pages people read, never on forms, login or admin pages. The page of one notice
 * or request only remembers that it was seen.
 */
function notice_popup(): string
{
    $page = basename($_SERVER['SCRIPT_NAME'] ?? '');
    $script = '<script src="' . e(asset('popup.js')) . '" defer></script>';
    if ($page === 'notice.php' || ($page === 'blood.php' && isset($_GET['id']))) return $script;
    if (!in_array($page, ['index.php', 'directory.php', 'business.php', 'jobs.php', 'job.php', 'notices.php', 'donors.php', 'blood.php', 'mandi.php', 'calendar.php', 'ramadan.php', 'privacy.php'], true)) return '';
    $html = '';
    foreach (blood_for_donor(current_user()) as $r) {
        $id = 'b' . (int)$r['id'];
        $html .= '<dialog class="pop" data-notice="' . $id . '" data-until="' . strtotime($r['needed_at']) . '" aria-labelledby="pop-' . $id . '"><span class="imp">' . e(blood_soon($r)) . '</span><h2 id="pop-' . $id . '"><span dir="ltr" class="blood">' . e($r['blood_group']) . '</span>' . e(blood_title($r)) . '</h2>'
            . '<p class="when">' . e(blood_when($r)) . ' · <bdi>' . e($r['area']) . '</bdi></p><p>' . e(t('You can usually help this patient. The hospital always tests and decides.')) . '</p>'
            . '<p class="more" data-more="' . e(t('See all blood requests ({n})')) . '" style="display:none"><a href="blood.php"></a></p>'
            . '<form method="dialog"><button class="secondary" autofocus>' . e(t('Close')) . '</button><a class="btn" href="blood.php?id=' . (int)$r['id'] . '">' . e(t('See request')) . '</a></form></dialog>';
    }
    foreach (notices_search(['tab' => 'important'])['items'] as $n) {
        $id = (int)$n['id'];
        $html .= '<dialog class="pop" data-notice="' . $id . '" data-until="' . strtotime($n['ends_at'] ?? $n['expires_at'] . ' 23:59:59') . '" aria-labelledby="pop-' . $id . '"><span class="imp">' . e(t('Important notice')) . '</span><h2 id="pop-' . $id . '" dir="auto">' . e($n['title']) . '</h2>'
            . '<p class="when">' . e(notice_when($n)) . ($n['area'] ? ' · <bdi>' . e($n['area']) . '</bdi>' : '') . '</p><p dir="auto">' . e(mb_strimwidth($n['body'], 0, 180, '…')) . '</p>'
            . '<p class="by">' . e(notice_kind($n)) . notice_badge($n) . '</p><p class="more" data-more="' . e(t('See all important notices ({n})')) . '" style="display:none"><a href="notices.php?tab=important"></a></p>'
            . '<form method="dialog"><button class="secondary" autofocus>' . e(t('Close')) . '</button><a class="btn" href="notice.php?id=' . $id . '">' . e(t('See notice')) . '</a></form></dialog>';
    }
    return $html === '' ? '' : $html . $script;
}
