<?php
// English text is the key (gettext style); lang/ur.php maps it to Urdu. Missing entries fall back to English.

function pick_lang(?string $fromQuery, ?string $fromCookie): string
{
    foreach ([$fromQuery, $fromCookie] as $l) {
        if ($l === 'en' || $l === 'ur') return $l;
    }
    return 'en';
}

function set_lang(string $lang): void
{
    $GLOBALS['__lang'] = $lang === 'ur' ? 'ur' : 'en';
}

function lang(): string
{
    return $GLOBALS['__lang'] ?? 'en';
}

function text_dir(): string
{
    return lang() === 'ur' ? 'rtl' : 'ltr';
}

function t(string $text, array $vars = []): string
{
    static $ur = null;
    if (lang() === 'ur') {
        $ur = $ur ?? require __DIR__ . '/../lang/ur.php';
        $text = $ur[$text] ?? $text;
    }
    foreach ($vars as $k => $v) $text = str_replace('{' . $k . '}', (string)$v, $text);
    return $text;
}

function category_label(string $key): string
{
    $all = function_exists('categories_all') ? categories_all() : [];
    if (isset($all[$key])) {
        $c = $all[$key];
        if (lang() === 'ur' && $c['name_ur'] !== '') return $c['name_ur'];
        return t($c['name_en']);
    }
    return isset(CATEGORIES[$key]) ? t(CATEGORIES[$key]) : $key;
}

/** Current URL with ?lang= swapped, for the language switch link. */
function lang_switch_url(string $to): string
{
    $q = $_GET;
    $q['lang'] = $to;
    return basename($_SERVER['SCRIPT_NAME'] ?? 'index.php') . '?' . http_build_query($q);
}

/** 'Y-m-d' -> "Dec 2026" */
function fmt_month(string $ymd): string
{
    return preg_replace('/^\d+ /', '', fmt_date($ymd));
}

/** 'Y-m-d' -> "12 Dec 2026" or "12 دسمبر 2026". */
function fmt_date(string $ymd): string
{
    $ts = strtotime($ymd);
    if (lang() !== 'ur') return date('j M Y', $ts);
    $months = ['جنوری', 'فروری', 'مارچ', 'اپریل', 'مئی', 'جون', 'جولائی', 'اگست', 'ستمبر', 'اکتوبر', 'نومبر', 'دسمبر'];
    return date('j', $ts) . ' ' . $months[(int)date('n', $ts) - 1] . ' ' . date('Y', $ts);
}
