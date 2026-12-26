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
    return isset($row['expires_at']) && $row['expires_at'] < date('Y-m-d') ? status_dot('off', t('Expired')) : status_dot('on', t('Live'));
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
function business_form_parts(callable $v, ?string $hours, array $post, bool $hasPhoto): string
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
    $have = '';
    foreach ($photos as $i => $f) {
        $id = 'drop_' . substr($f, 0, 32);
        $have .= '<li><a href="photo.php?f=' . e($f) . '" target="_blank"><img src="photo.php?f=' . e($f) . '" alt="' . e(t('Advertisement picture {n}', ['n' => $i + 1])) . '"></a><label><input type="checkbox" name="' . $id . '" value="1"' . (empty($v[$id]) ? '' : ' checked') . '> ' . e(t('Remove')) . '</label></li>';
    }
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
            ($have ? '<ul class="full thumbs">' . $have . '</ul>' : '')
            . '<label class="full drop">' . icon('image') . '<b>' . e(t('Add up to {n} pictures', ['n' => JOB_MAX_PHOTOS])) . '</b><small>' . e(t('The writing must be readable. JPG, PNG or WebP, up to 5 MB each.')) . '</small>'
            . '<input type="hidden" name="MAX_FILE_SIZE" value="5242880"><input type="file" name="photos[]" data-error-for="photos" multiple accept="image/jpeg,image/png,image/webp"></label>'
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

function job_pictures(array $files): string
{
    $html = '';
    foreach ($files as $i => $f) $html .= '<li><a href="photo.php?f=' . e($f) . '" target="_blank"><img loading="lazy" src="photo.php?f=' . e($f) . '" alt="' . e(t('Advertisement picture {n}', ['n' => $i + 1])) . '"></a></li>';
    return '<ul class="ads">' . $html . '</ul>';
}
