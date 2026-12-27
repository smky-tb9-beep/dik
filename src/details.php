<?php
// A few details for each type of business: what can be entered, how it is shown, and the directory's filters.
// Everything is optional. A missing detail means "not known", never "no".

const DETAILS_FILTER_MIN = 5; // a filter is offered when this many published businesses have the detail

const DETAILS_SHOP = [
    'services' => ['ticks', 'Services', ['delivery' => 'Home delivery', 'repair' => 'Repair', 'wholesale' => 'Wholesale', 'installments' => 'Installments']],
    'pay' => ['ticks', 'Payment', ['cash' => 'Cash', 'easypaisa' => 'Easypaisa / JazzCash', 'card' => 'Bank card']],
];

/**
 * category => field => [type, label, options, tag text]. Types: ticks, choice, money, count, text, phone, date.
 * The first ones are the most useful: they become the tags in lists. A choice whose key is 'both' also counts for the other two.
 */
const DETAILS = [
    'doctor' => [
        'specialty' => ['ticks', 'Specialty', []], // filled from SPECIALTIES
        'fee' => ['money', 'Fee for one visit', [], 'Rs {n}'],
        'come' => ['choice', 'How to come', ['walk' => 'Walk in', 'call' => 'Call first', 'both' => 'Walk in or call first']],
        'also' => ['ticks', 'Also', ['lady' => 'Lady doctor', 'home_visit' => 'Home visits']],
    ],
    'hospital' => [
        'open24' => ['ticks', 'Open 24 hours', ['emergency' => '24-hour emergency', 'pharmacy' => '24-hour pharmacy', 'lab' => '24-hour laboratory']],
        'also' => ['ticks', 'Also', ['ambulance' => 'Ambulance', 'sehat' => 'Sehat Card', 'lady' => 'Lady doctor']],
        'er_phone' => ['phone', 'Emergency phone', []],
    ],
    'pharmacy' => [
        'services' => ['ticks', 'Services', ['open24' => 'Open 24 hours', 'delivery' => 'Home delivery', 'injections' => 'Injections', 'animals' => 'Animal medicines']],
    ],
    'school' => [
        'for' => ['choice', 'For', ['boys' => 'Boys', 'girls' => 'Girls', 'both' => 'Boys and girls']],
        'classes' => ['text', 'Classes', []],
        'fee_from' => ['money', 'Monthly fee from', [], 'From Rs {n} a month'],
        'admission' => ['date', 'Admissions open until', [], 'Admissions until {d}'],
        'also' => ['ticks', 'Also', ['van' => 'School van', 'hostel' => 'Hostel', 'hifz' => 'Hifz classes']],
    ],
    'college' => [
        'for' => ['choice', 'For', ['boys' => 'Boys', 'girls' => 'Girls', 'both' => 'Boys and girls']],
        'programmes' => ['text', 'Programmes', []],
        'admission' => ['date', 'Admissions open until', [], 'Admissions until {d}'],
        'also' => ['ticks', 'Also', ['hostel' => 'Hostel', 'bus' => 'College bus', 'evening' => 'Evening classes']],
    ],
    'restaurant' => [
        'food' => ['ticks', 'Food', ['pakistani' => 'Pakistani food', 'bbq' => 'BBQ', 'fast' => 'Fast food', 'chinese' => 'Chinese food', 'bakery' => 'Bakery and sweets', 'tea' => 'Tea and coffee']],
        'services' => ['ticks', 'Services', ['delivery' => 'Home delivery', 'takeaway' => 'Take away', 'family' => 'Family hall', 'parking' => 'Parking']],
    ],
    'hotel' => [
        'night_from' => ['money', 'One night from', [], 'From Rs {n} a night'],
        'also' => ['ticks', 'Also', ['ac' => 'Air conditioning', 'family' => 'Family rooms', 'parking' => 'Parking', 'power' => 'Backup power', 'wifi' => 'Wi-Fi']],
    ],
    'hall' => [
        'guests' => ['count', 'Guests, up to', [], 'Up to {n} guests'],
        'book_from' => ['money', 'Booking from', [], 'From Rs {n}'],
        'also' => ['ticks', 'Also', ['ac' => 'Air conditioning', 'women_hall' => 'Separate hall for women', 'catering' => 'Catering', 'parking' => 'Parking', 'power' => 'Backup power']],
    ],
    'vehicle' => [
        'kinds' => ['ticks', 'For which vehicles', ['cars' => 'Cars', 'motorcycles' => 'Motorcycles', 'tractors' => 'Tractors', 'trucks' => 'Trucks']],
        'services' => ['ticks', 'Services', ['new' => 'New vehicles', 'repair' => 'Repair', 'parts' => 'Spare parts', 'tyres' => 'Tyres', 'visits' => 'Comes to you']],
    ],
    'beauty' => [
        'for' => ['choice', 'For', ['women' => 'Women', 'men' => 'Men', 'both' => 'Women and men']],
        'services' => ['ticks', 'Services', ['bridal' => 'Bridal make-up', 'home' => 'Home service', 'appointment' => 'Appointment needed']],
    ],
    'fitness' => [
        'for' => ['choice', 'For', ['men' => 'Men', 'women' => 'Women', 'both' => 'Separate times for men and women']],
        'fee_from' => ['money', 'Monthly fee from', [], 'From Rs {n} a month'],
        'also' => ['ticks', 'Also', ['trainer' => 'Trainer', 'children' => 'Children\'s area']],
    ],
    'grocery' => DETAILS_SHOP, 'clothing' => DETAILS_SHOP, 'mobile' => DETAILS_SHOP, 'electronics' => DETAILS_SHOP,
    'hardware' => DETAILS_SHOP, 'printing' => DETAILS_SHOP, 'solar' => DETAILS_SHOP,
];

/** field => type, icon, label and options in the reader's language (and in English), tag text, whether it can be a filter. */
function details_fields(?string $category): array
{
    $icons = ['ticks' => 'check', 'choice' => 'user', 'money' => 'banknote', 'count' => 'users', 'text' => 'graduation-cap', 'phone' => 'phone', 'date' => 'calendar'];
    $out = [];
    foreach (DETAILS[$category] ?? [] as $field => $def) {
        [$type, $label, $options] = $def;
        $shown = array_map('t', $options);
        if ($field === 'specialty') {
            foreach (SPECIALTIES as $k => $s) { $options[$k] = $s[0]; $shown[$k] = specialty_label($k); }
            $options['general'] = 'General doctor';
            $shown['general'] = t('General doctor');
        }
        $out[$field] = ['type' => $type, 'icon' => ['specialty' => 'stethoscope', 'food' => 'utensils'][$field] ?? $icons[$type], 'label' => t($label), 'options' => $shown,
            'en' => $label, 'en_options' => $options, 'tag' => $def[3] ?? null, 'filter' => in_array($type, ['ticks', 'choice'], true)];
    }
    return $out;
}

/** "Rs 1,000/-", "1,00,000" and Urdu or Arabic digits are fine; "80-100" is not. */
function details_number(string $v): ?int
{
    $v = strtr(trim($v), array_combine(preg_split('//u', '۰۱۲۳۴۵۶۷۸۹٠١٢٣٤٥٦٧٨٩،٬', -1, PREG_SPLIT_NO_EMPTY), array_merge(range(0, 9), range(0, 9), [',', ','])));
    $v = preg_replace(['/^rs\.?\s*/i', '~\s*(?:/-|rs\.?|rupees|روپے)$~iu'], '', $v);
    if (preg_match('/^\d{1,3}(?:,\d{2,3})*,\d{3}$/', $v)) $v = str_replace(',', '', $v);
    return preg_match('/^\d{1,9}$/', $v) ? (int)$v : null;
}

/** Posted boxes (d_field, d_field-option) -> field => values. Empty boxes and options we do not have are left out. */
function details_clean(?string $category, array $post): array
{
    $out = [];
    foreach (details_fields($category) as $field => $f) {
        $name = "d_$field";
        if ($f['type'] === 'ticks') {
            $on = array_values(array_filter(array_map('strval', array_keys($f['options'])), function ($k) use ($post, $name) { return !empty($post["$name-$k"]); }));
            if ($on) $out[$field] = $on;
            continue;
        }
        $v = trim(preg_replace('/\s+/u', ' ', (string)($post[$name] ?? '')));
        if ($v === '') continue;
        $vars = ['label' => $f['label']];
        switch ($f['type']) {
            case 'choice':
                if (!isset($f['options'][$v])) throw new FieldException($name, t('{label}: please choose from the list.', $vars));
                break;
            case 'money':
            case 'count':
                $max = $f['type'] === 'money' ? 9999999 : 99999;
                $n = details_number($v);
                if ($n === null || $n < 1 || $n > $max) throw new FieldException($name, t('{label}: write one number from 1 to {max}, like 1000.', $vars + ['max' => number_format($max)]));
                $v = (string)$n;
                break;
            case 'text':
                if (mb_strlen($v) > 100) throw new FieldException($name, t('{label}: up to 100 letters.', $vars));
                break;
            case 'phone':
                try {
                    $v = phone_clean($v);
                } catch (FieldException $e) {
                    throw new FieldException($name, $e->getMessage());
                }
                break;
            case 'date':
                $d = DateTime::createFromFormat('!Y-m-d', $v);
                if (!$d || $d->format('Y-m-d') !== $v || $v > date('Y-m-d', strtotime('+2 years'))) throw new FieldException($name, t('{label}: please choose a date.', $vars));
                if ($v < date('Y-m-d')) continue 2; // passed: no longer worth keeping
        }
        $out[$field] = [$v];
    }
    return $out;
}

/** Replaces the details that belong to this category; those kept from an earlier category stay, hidden. */
function details_save(int $id, ?string $category, array $clean): void
{
    $db = db();
    $add = $db->prepare('INSERT INTO business_details (business_id, field, value) VALUES (?,?,?)');
    foreach (details_fields($category) as $field => $f) {
        $sql = 'DELETE FROM business_details WHERE business_id = ? AND field = ?';
        $args = [$id, $field];
        if ($f['type'] === 'ticks') {
            $sql .= ' AND value IN (' . implode(',', array_fill(0, count($f['options']), '?')) . ')';
            $args = array_merge($args, array_map('strval', array_keys($f['options'])));
        }
        $db->prepare($sql)->execute($args);
        foreach ($clean[$field] ?? [] as $v) $add->execute([$id, $field, $v]);
    }
}

/** business id => field => values, in one query. */
function details_for(array $ids): array
{
    $ids = array_map('intval', $ids);
    if (!$ids) return [];
    $out = [];
    foreach (db()->query('SELECT * FROM business_details WHERE business_id IN (' . implode(',', $ids) . ') ORDER BY business_id, field, value') as $r) $out[(int)$r['business_id']][$r['field']][] = $r['value'];
    return $out;
}

/** The value as people read it; null when it is not one of this field's options or its date has passed. */
function details_text(array $f, string $v, bool $tag = false): ?string
{
    $ltr = function (string $s): string { return lang() === 'ur' ? "\u{2066}$s\u{2069}" : $s; };
    switch ($f['type']) {
        case 'ticks':
        case 'choice':
            return $f['options'][$v] ?? null;
        case 'money':
            return $tag ? t($f['tag'], ['n' => $ltr(number_format((float)$v))]) : t('Rs {n}', ['n' => $ltr(number_format((float)$v))]);
        case 'count':
            return $tag ? t($f['tag'], ['n' => $ltr(number_format((float)$v))]) : $ltr(number_format((float)$v));
        case 'date':
            return $v < date('Y-m-d') ? null : ($tag ? t($f['tag'], ['d' => fmt_date($v)]) : fmt_date($v));
        case 'phone':
            return $tag ? null : $ltr($v);
    }
    return $v;
}

/** Rows for "Good to know": [field, icon, label, text]. $d: this business's part of details_for(). Text is not escaped. */
function details_rows(array $b, array $d): array
{
    $rows = [];
    foreach (details_fields($b['category']) as $field => $f) {
        $texts = [];
        foreach ($f['type'] === 'ticks' ? array_intersect(array_map('strval', array_keys($f['options'])), $d[$field] ?? []) : $d[$field] ?? [] as $v) $texts[] = details_text($f, $v);
        $texts = array_filter($texts, 'is_string');
        if ($texts) $rows[] = ['field' => $field, 'icon' => $f['icon'], 'label' => $f['label'], 'text' => implode(lang() === 'ur' ? '، ' : ', ', $texts)];
    }
    return $rows;
}

/** Short tags for lists, the most useful first. */
function details_tags(array $b, array $d, int $max = 4): array
{
    $tags = [];
    foreach (details_fields($b['category']) as $field => $f) {
        foreach ($f['type'] === 'ticks' ? array_intersect(array_map('strval', array_keys($f['options'])), $d[$field] ?? []) : $d[$field] ?? [] as $v) {
            $text = details_text($f, $v, true);
            if ($text !== null) $tags[] = $text;
        }
    }
    return array_slice($tags, 0, $max);
}

function details_old(array $b): bool
{
    return !empty($b['checked_at']) && substr($b['checked_at'], 0, 10) < date('Y-m-d', strtotime('-6 months'));
}

/** "Checked by phone on 20 Dec 2026", or the note that it was long ago; null when nobody has checked. */
function details_checked_line(array $b): ?string
{
    if (empty($b['checked_at'])) return null;
    if (details_old($b)) return t('Checked over 6 months ago. Please call to confirm.');
    $date = ['date' => fmt_date(substr($b['checked_at'], 0, 10))];
    if ($b['checked_how'] === 'owner') return t('Details by the owner, {date}', $date);
    return $b['checked_how'] === 'visit' ? t('Checked by a visit on {date}', $date) : t('Checked by phone on {date}', $date);
}

/** Changes when someone else saves the business, so an old open form cannot overwrite it. */
function details_version(int $id): string
{
    $q = db()->prepare('SELECT name, category, area, phone, hours, address, lat, lng, description, facts, other_names, owner_id FROM businesses WHERE id = ?');
    $q->execute([$id]);
    return substr(hash('sha256', json_encode([$q->fetch(PDO::FETCH_NUM), details_for([$id])])), 0, 16);
}

/** Refuses an old open form. Call it inside the transaction, with the row locked. Older apps send no version. */
function details_version_check(int $id, array $post): void
{
    if (isset($post['version']) && !hash_equals(details_version($id), (string)$post['version'])) throw new InvalidArgumentException(t('Someone changed this business meanwhile. Open it again and check what is new.'));
}

/** The hidden version of a form. After "someone changed it" also a link to the newer version, so what was typed here is not lost. */
function details_version_field(int $id): string
{
    $now = details_version($id);
    $sent = is_string($_POST['version'] ?? null) ? $_POST['version'] : $now;
    return '<input type="hidden" name="version" value="' . e($sent) . '">'
        . ($sent === $now ? '' : '<p class="error"><a href="' . e(basename($_SERVER['SCRIPT_NAME']) . '?' . ($_SERVER['QUERY_STRING'] ?? '')) . '" target="_blank">' . e(t('Open it again in a new tab')) . '</a></p>');
}

/** The money details in one line ("Fee for one visit: Rs 1,000. Checked by phone on ..."), or null. */
function details_price_line(array $b, ?array $d = null): ?string
{
    $fields = details_fields($b['category']);
    $rows = array_filter(details_rows($b, $d ?? details_for([$b['id']])[$b['id']] ?? []), function ($r) use ($fields) { return $fields[$r['field']]['type'] === 'money'; });
    if (!$rows) return null;
    return implode(lang() === 'ur' ? '، ' : ', ', array_map(function ($r) { return $r['label'] . ': ' . $r['text']; }, $rows)) . (($line = details_checked_line($b)) !== null ? ' (' . $line . ')' : '');
}

/** The form as plain data, for the app. */
function details_form_data(?string $category, array $values = []): array
{
    $out = [];
    foreach (details_fields($category) as $field => $f) {
        $options = [];
        foreach ($f['options'] as $k => $label) $options[] = ['value' => (string)$k, 'label' => $label];
        $out[] = ['field' => $field, 'type' => $f['type'], 'icon' => $f['icon'], 'label' => $f['label'], 'options' => $options, 'values' => $values[$field] ?? []];
    }
    return $out;
}

/** The filters on offer as plain data, for the app. */
function details_filters_data(?string $category): array
{
    $fields = details_fields($category);
    $out = [];
    foreach (details_filters_available($category) as $field => $options) {
        if ($field === 'open') { $out[] = ['name' => 'f_open', 'label' => t('Open now'), 'single' => false, 'options' => []]; continue; }
        $list = [];
        foreach ($options as $k => $n) $list[] = ['value' => (string)$k, 'label' => $fields[$field]['options'][$k], 'count' => $n];
        $out[] = ['name' => "f_$field", 'label' => $fields[$field]['label'], 'single' => $fields[$field]['type'] === 'choice' || $field === 'specialty', 'options' => $list];
    }
    return $out;
}

/* ---- Filters: [field, option] pairs, and ['open', '1'] ---- */

/** Reads f_field=option and f_field-option=1 from the address; anything this category does not have is ignored. */
function details_filters_from(?string $category, array $get): array
{
    $out = [];
    foreach (details_fields($category) as $field => $f) {
        if (!$f['filter']) continue;
        foreach (array_map('strval', array_keys($f['options'])) as $k) {
            if ($f['type'] === 'choice' && $k === 'both') continue; // shown under the other two
            if (($get["f_$field"] ?? '') === $k || !empty($get["f_$field-$k"])) $out[] = [$field, $k];
        }
    }
    if (!empty($get['f_open'])) $out[] = ['open', '1'];
    return $out;
}

/** The same filters as address parameters. */
function details_filters_query(array $filters): array
{
    $out = [];
    foreach ($filters as [$field, $v]) $out[$field === 'open' ? 'f_open' : "f_$field-$v"] = '1';
    return $out;
}

function details_open24(?string $hours): bool
{
    return array_map(function ($p) { return array_slice($p, 0, 4); }, hours_parse($hours) ?? []) === [[0, 6, 0, 1440]];
}

/**
 * Business ids with this detail. Specialty: ticked, or read from the name and description when nothing is ticked.
 * $named: a category; also those of it with nothing entered for this field whose name or description says it. For Lehar only.
 */
function details_filter_ids(string $field, string $value, ?string $named = null): array
{
    if ($field === 'specialty' && $value !== 'general') return specialty_ids($value);
    $q = db()->prepare("SELECT business_id FROM business_details WHERE field = ? AND value IN (?, ?)");
    $q->execute([$field, $value, in_array($field, ['for', 'come'], true) ? 'both' : $value]);
    $ids = array_map('intval', $q->fetchAll(PDO::FETCH_COLUMN));
    if ("$field-$value" === 'services-open24') {
        foreach (listing_hours('pharmacy') as $id => $hours) if (details_open24($hours)) $ids[] = (int)$id;
    }
    if ($named === null) return $ids;
    $q = db()->prepare("SELECT id, name, description FROM businesses b WHERE status = 'approved' AND category = ? AND NOT EXISTS (SELECT 1 FROM business_details d WHERE d.business_id = b.id AND d.field = ?)");
    $q->execute([$named, $field]);
    foreach ($q as $b) if (assistant_find(assistant_normalize($b['name'] . ' ' . $b['description']), DETAIL_WORDS["$field-$value"] ?? []) !== null) $ids[] = (int)$b['id'];
    return $ids;
}

/** field => option => how many published businesses; only what enough of them have. 'open' counts readable hours. */
function details_filters_available(?string $category): array
{
    $out = [];
    if (count(listing_hours($category)) >= DETAILS_FILTER_MIN) $out['open'] = ['1' => count(listing_open_ids($category))];
    $fields = details_fields($category);
    if (!$fields) return $out;
    $q = db()->prepare("SELECT id FROM businesses WHERE status = 'approved' AND category = ?");
    $q->execute([$category]);
    $live = array_map('intval', $q->fetchAll(PDO::FETCH_COLUMN));
    foreach ($fields as $field => $f) {
        if (!$f['filter']) continue;
        $n = [];
        $known = [];
        foreach (array_map('strval', array_keys($f['options'])) as $k) {
            if ($f['type'] === 'choice' && $k === 'both') continue;
            $ids = array_intersect($live, details_filter_ids($field, $k));
            $known += array_flip($ids);
            if ($ids) $n[$k] = count($ids);
        }
        // one choice (or the specialty) is one detail; every other tick is a detail of its own
        if ($f['type'] === 'choice' || $field === 'specialty') $n = count($known) >= DETAILS_FILTER_MIN ? $n : [];
        else $n = array_filter($n, function ($c) { return $c >= DETAILS_FILTER_MIN; });
        if ($n) $out[$field] = $n;
    }
    return $out;
}

/** Tags under a business's name in lists. */
function details_tags_html(array $tags, ?string $note = null): string
{
    if (!$tags) return '';
    return '<span class="dt">' . implode('', array_map(function ($x) { return '<span class="tag" dir="auto">' . e($x) . '</span>'; }, $tags)) . ($note !== null ? '<small>' . e($note) . '</small>' : '') . '</span>';
}

/** The boxes of one category, named as details_clean() reads them. $post: what was just sent, after an error. */
function details_form(?string $category, array $values, array $post = []): string
{
    $sent = isset($post['details']);
    $html = '';
    foreach (details_fields($category) as $field => $f) {
        $name = "d_$field";
        $have = $values[$field] ?? [];
        if ($f['type'] === 'ticks') {
            $html .= '<fieldset class="full tk"><legend>' . e($f['label']) . '</legend>';
            foreach ($f['options'] as $k => $label) $html .= '<label><input type="checkbox" name="' . e("$name-$k") . '" value="1"' . (($sent ? !empty($post["$name-$k"]) : in_array((string)$k, $have, true)) ? ' checked' : '') . '> ' . e($label) . '</label>';
            $html .= '</fieldset>';
            continue;
        }
        $v = $sent ? (is_string($post[$name] ?? null) ? $post[$name] : '') : (string)($have[0] ?? '');
        $input = [
            'choice' => '<select name="' . $name . '">' . options($f['options'], $v, t('Not known')) . '</select>',
            'money' => '<input name="' . $name . '" inputmode="numeric" dir="ltr" maxlength="14" autocomplete="off" value="' . e($v) . '">',
            'count' => '<input name="' . $name . '" inputmode="numeric" dir="ltr" maxlength="9" autocomplete="off" value="' . e($v) . '">',
            'text' => '<input name="' . $name . '" dir="auto" maxlength="100" value="' . e($v) . '">',
            'phone' => str_replace('name="phone"', 'name="' . $name . '"', phone_input($v, false)),
            'date' => '<input type="date" name="' . $name . '" min="' . date('Y-m-d') . '" max="' . date('Y-m-d', strtotime('+2 years')) . '" value="' . e($v) . '">',
        ][$f['type']];
        $html .= '<label>' . e($f['label'] . ($f['type'] === 'money' ? ' (' . t('Rs') . ')' : '')) . ' ' . $input . '</label>';
    }
    return $html;
}

/**
 * For forms where the category can change: every category's boxes, only the chosen one's switched on (forms.js follows the choice).
 * $wrap puts the page's own frame around the boxes.
 */
function details_form_all(string $chosen, array $values, array $post, callable $wrap): string
{
    $same = [];
    foreach (DETAILS as $category => $def) $same[json_encode($def)][] = $category;
    $html = '<input type="hidden" name="details" value="1">';
    foreach ($same as $categories) {
        $on = in_array($chosen, $categories, true);
        $html .= '<fieldset class="cats" data-cats="' . e(implode(' ', $categories)) . '"' . ($on ? '' : ' hidden disabled') . '>' . $wrap(details_form($categories[0], $values, $on ? $post : [])) . '</fieldset>';
    }
    return $html;
}

/** "How did you check?" for helpers. */
function details_how(string $chosen): string
{
    $html = '';
    foreach (['phone' => t('By phone'), 'visit' => t('I went there')] as $k => $label) $html .= '<label class="pick"><input type="radio" name="how" required value="' . $k . '"' . ($k === $chosen ? ' checked' : '') . '><span>' . e($label) . '</span></label>';
    return '<div class="full kinds" data-error-for="how" role="radiogroup" aria-label="' . e(t('How did you check?')) . '">' . $html . '</div>';
}
