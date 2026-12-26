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
    return ['business' => 'add.php', 'donor' => 'donors.php#join', 'hire' => 'jobs.php#post'][$uses] ?? 'my.php';
}

/** Pages whose whole purpose is sending something: first the phone number, then back here. */
function require_phone(array $user): void
{
    if ((string)$user['phone'] === '') redirect(phone_first_url());
}

function phone_first_url(): string
{
    return 'account.php?next=' . urlencode(basename($_SERVER['SCRIPT_NAME']) . (empty($_SERVER['QUERY_STRING']) ? '' : '?' . $_SERVER['QUERY_STRING']));
}

/** Shown in place of a form until the account has a phone number. */
function phone_first(): string
{
    return '<div class="empty">' . icon('phone') . '<p>' . e(t('Add your phone number first. Only our team sees it, to check what you send.')) . '</p><a class="btn" href="' . e(phone_first_url()) . '">' . e(t('Add phone number')) . '</a></div>';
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
