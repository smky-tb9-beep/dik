<?php
/** Form/URL values are strings; an array (?q[]=x) becomes '' so pages never hit a TypeError. */
function request_strings_only(array $in): array
{
    foreach ($in as $k => $v) {
        if (!is_string($v)) $in[$k] = '';
    }
    return $in;
}

function e(?string $s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function flash(?string $msg = null): ?string
{
    if ($msg !== null) {
        $_SESSION['flash'] = $msg;
        return null;
    }
    $m = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $m;
}

function redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

function nav_link(string $href, string $label, string $icon = ''): string
{
    $current = basename($_SERVER['SCRIPT_NAME'] ?? '') === $href ? ' aria-current="page"' : '';
    return '<a href="' . e($href) . '"' . $current . '>' . ($icon ? icon($icon) : '') . e($label) . '</a>';
}

/** $layout: 'page' (centered content), 'mid' (cards, sectioned forms), 'narrow' (reading, short forms), 'none' (page draws its own sections, e.g. home). */
function layout_header(string $title, string $layout = 'page'): void
{
    $GLOBALS['__layout'] = $layout;
    $user = current_user();
    $msg = flash();
    $other = lang() === 'ur' ? 'en' : 'ur';
    $langLink = '<a class="plain" href="' . e(lang_switch_url($other)) . '" lang="' . $other . '" hreflang="' . $other . '">' . icon('languages') . ($other === 'ur' ? 'اردو' : 'English') . '</a>';
    $sections = [['directory.php', t('Directory'), 'search'], ['jobs.php', t('Jobs'), 'briefcase'], ['notices.php', t('Notices'), 'megaphone'],
        ['donors.php', t('Blood donors'), 'droplet'], ['mandi.php', t('Mandi rates'), 'wheat'], ['calendar.php', t('Calendar'), 'calendar']];
    ?><!DOCTYPE html>
<html lang="<?= lang() ?>" dir="<?= text_dir() ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> · <?= e(t('Apna Dera')) ?></title>
<meta name="theme-color" content="#06392a">
<link rel="manifest" href="manifest.webmanifest">
<link rel="icon" href="icon.svg" type="image/svg+xml">
<meta name="csrf" content="<?= e(csrf_token()) ?>">
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<?php if (lang() === 'ur'): ?>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Noto+Nastaliq+Urdu:wght@400;600&display=swap">
<?php endif; ?>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap">
<link rel="stylesheet" href="<?= e(asset('style.css')) ?>">
<script>(function(){try{var t=localStorage.getItem('dis-theme');if(t==='dark'||(!t&&matchMedia('(prefers-color-scheme:dark)').matches)){document.documentElement.dataset.theme='dark';}}catch(e){}})();</script>
</head>
<body>
<a class="skip" href="#main"><?= e(t('Skip to content')) ?></a>
<header class="site-header<?= $layout === 'none' ? ' at-top' : '' ?>">
  <div class="wrap bar">
    <a class="brand" href="index.php" aria-label="<?= e(t('Apna Dera')) ?>">
      <span class="mark" aria-hidden="true">DIK</span>
      <span class="name"><b><?= e(t('Apna Dera')) ?></b><small><?= e(t('D.I. Khan')) ?></small></span>
    </a>
    <nav class="primary-nav" aria-label="<?= e(t('Main')) ?>">
      <?php foreach ($sections as [$href, $label]): ?><?= nav_link($href, $label) ?><?php endforeach; ?>
    </nav>
    <div class="actions">
      <button type="button" class="theme-toggle plain" aria-label="<?= e(t('Toggle dark mode')) ?>" title="<?= e(t('Toggle dark mode')) ?>"><?= icon('moon', 'i-moon') ?><?= icon('sun', 'i-sun') ?></button>
      <?= $langLink ?>
      <?php if ($user): ?>
        <a class="plain hide-sm" href="my.php"><?= icon('user') ?><?= e(t('My account')) ?></a>
        <?php if ($user['is_admin']): ?><a class="plain hide-sm" href="admin.php"><?= e(t('Admin')) ?></a><?php endif; ?>
        <form method="post" action="logout.php" class="inline hide-sm"><?= csrf_field() ?><button class="link plain"><?= e(t('Log out')) ?></button></form>
      <?php else: ?>
        <a class="plain hide-sm" href="login.php"><?= e(t('Log in')) ?></a>
        <a class="btn sm hide-sm" href="add.php"><?= icon('plus') ?><?= e(t('Add business')) ?></a>
      <?php endif; ?>
    </div>
    <details class="menu">
      <summary aria-label="<?= e(t('Menu')) ?>"><?= icon('menu', 'i-open') ?><?= icon('x', 'i-close') ?></summary>
      <div class="menu-panel">
        <?php foreach ($sections as [$href, $label, $ic]): ?><?= nav_link($href, $label, $ic) ?><?php endforeach; ?>
        <hr>
        <?php if (!$user): ?><a href="add.php"><?= icon('plus') ?><?= e(t('Add business')) ?></a><?php endif; ?>
        <a href="index.php#app"><?= icon('smartphone') ?><?= e(t('Download app')) ?></a>
        <?php if ($user): ?>
          <a href="my.php"><?= icon('user') ?><?= e(t('My account')) ?></a>
          <?php if ($user['is_admin']): ?><a href="admin.php"><?= icon('check') ?><?= e(t('Admin')) ?></a><?php endif; ?>
          <form method="post" action="logout.php" class="inline"><?= csrf_field() ?><button class="link"><?= icon('log-in') ?><?= e(t('Log out')) ?></button></form>
        <?php else: ?>
          <a href="login.php"><?= icon('log-in') ?><?= e(t('Log in')) ?></a>
        <?php endif; ?>
      </div>
    </details>
  </div>
</header>
<main id="main">
<?php if ($layout === 'none'): ?>
<?php if ($msg): ?><div class="flash-wrap"><p class="flash" role="status"><?= e($msg) ?></p></div><?php endif; ?>
<?php else: ?>
<div class="page<?= $layout === 'page' ? '' : ' ' . $layout ?>">
<?php if ($msg): ?><p class="flash" role="status"><?= e($msg) ?></p><?php endif; ?>
<?php endif; ?>
<?php
}

function layout_footer(): void
{
    $layout = $GLOBALS['__layout'] ?? 'page';
    $admin = !empty($GLOBALS['__admin']); // admin_tabs() opened the content column; Lehar's button would cover the row buttons there
    ?><?= $admin ? '</div>' : '' ?><?= $layout === 'none' ? '' : '</div>' ?>
</main>
<footer class="site-footer">
  <div class="wrap foot">
    <div>
      <a class="brand" href="index.php"><span class="mark" aria-hidden="true">DIK</span><span class="name"><b><?= e(t('Apna Dera')) ?></b><small><?= e(t('D.I. Khan')) ?></small></span></a>
      <p style="margin-top:var(--s3)"><?= e(t('Shops, doctors, schools, jobs and community notices for Dera Ismail Khan, in Urdu and English.')) ?></p>
    </div>
    <div>
      <h3><?= e(t('Explore')) ?></h3>
      <ul><li><a href="directory.php"><?= e(t('Directory')) ?></a></li><li><a href="jobs.php"><?= e(t('Jobs')) ?></a></li><li><a href="mandi.php"><?= e(t('Mandi rates')) ?></a></li><li><a href="index.php#app"><?= e(t('Download app')) ?></a></li></ul>
    </div>
    <div>
      <h3><?= e(t('Community')) ?></h3>
      <ul><li><a href="notices.php"><?= e(t('Notices')) ?></a></li><li><a href="donors.php"><?= e(t('Blood donors')) ?></a></li><li><a href="add.php"><?= e(t('Add business')) ?></a></li></ul>
    </div>
  </div>
  <div class="wrap foot-base">
    <span>© <?= date('Y') ?> <?= e(t('Apna Dera')) ?> · <a href="privacy.php"><?= e(t('Privacy policy')) ?></a></span>
    <span><?= e(t('Directory data partly © OpenStreetMap contributors (ODbL) and Overture Maps Foundation (CDLA-Permissive-2.0).')) ?></span>
  </div>
</footer>
<script src="<?= e(asset('forms.js')) ?>" defer></script>
<?php if (!$admin): ?>
<button class="ask-fab" type="button" aria-haspopup="dialog" aria-controls="ask" aria-label="<?= e(t('Ask Lehar')) ?>"><span class="orb" aria-hidden="true"></span><span class="ask-name"><?= e(t('Ask Lehar')) ?></span></button>
<dialog id="ask" class="ask" aria-labelledby="ask-title" data-steps="<?= e(json_encode([t('Reading your question…'), t('Searching D.I. Khan data…'), t('Still working…')])) ?>" data-error="<?= e(t('Something went wrong. Please try again.')) ?>" data-fb-up="<?= e(t('Helpful')) ?>" data-fb-down="<?= e(t('Not helpful')) ?>" data-fb-thanks="<?= e(t('Thanks for the feedback!')) ?>">
  <div class="ask-head">
    <span class="orb" aria-hidden="true"></span>
    <div><h2 id="ask-title"><?= e(t('Lehar')) ?></h2><small class="ask-status" data-state="idle" data-idle="<?= e(t('Your D.I. Khan guide')) ?>" data-thinking="<?= e(t('Thinking…')) ?>" data-listening="<?= e(t('Listening…')) ?>" data-speaking="<?= e(t('Replying…')) ?>"><?= e(t('Your D.I. Khan guide')) ?></small></div>
    <button type="button" class="ask-close secondary" aria-label="<?= e(t('Close')) ?>"><?= icon('x') ?></button>
  </div>
  <div class="ask-log" aria-live="polite">
    <div class="ask-welcome"><span class="orb orb-lg" aria-hidden="true"></span>
      <p class="ask-hello"><?= e(t('Hi! How can I help?')) ?></p>
      <p class="muted"><?= e(t('Ask about shops, doctors, blood donors, mandi rates, jobs, prayer times or Islamic dates, in Urdu or English.')) ?></p>
      <div class="ask-tiles">
        <?php foreach (['pill' => category_label('pharmacy'), 'droplet' => t('Blood donors'), 'wheat' => t('Mandi rates'), 'moon-star' => t('Prayer times')] as $ic => $label): ?><button type="button" class="chip tile"><?= icon($ic) ?><span><?= e($label) ?></span></button><?php endforeach; ?>
      </div>
    </div>
  </div>
  <form class="ask-form">
    <label class="sr-only" for="ask-q"><?= e(t('Your question')) ?></label>
    <input id="ask-q" name="q" maxlength="300" autocomplete="off" list="ask-hints" dir="auto" placeholder="<?= e(t('Type your question…')) ?>">
    <datalist id="ask-hints"></datalist>
    <?php if (AI_TOKEN !== ''): ?><button type="button" class="mic-cancel" hidden aria-label="<?= e(t('Cancel recording')) ?>"><?= icon('x') ?></button><button type="button" class="mic" hidden aria-pressed="false" aria-label="<?= e(t('Speak your question')) ?>"
      data-stop="<?= e(t('Stop recording')) ?>" data-listening="<?= e(t('Listening…')) ?>" data-blocked="<?= e(t('Microphone is blocked. Allow it in your browser settings, or type.')) ?>"
      data-note="<?= e(t('Your voice is sent to Cloudflare to turn it into text. It is not saved.')) ?>" data-read="<?= e(t('Read aloud')) ?>" data-stop-read="<?= e(t('Stop reading')) ?>"<?= TTS_KEY !== '' ? ' data-tts="1"' : '' ?>><?= icon('mic') ?><?= icon('square', 'stop') ?><span class="secs" aria-hidden="true"></span></button><?php endif; ?>
    <button aria-label="<?= e(t('Send')) ?>"><?= icon('send-horizontal') ?></button>
  </form>
</dialog>
<script src="<?= e(asset('assistant.js')) ?>" defer></script>
<script src="<?= e(asset('orb.js')) ?>" defer></script>
<script src="<?= e(asset('feedback.js')) ?>" defer></script>
<?php if (AI_TOKEN !== ''): ?><template id="speak-icon"><?= icon('volume-2') ?></template><script src="<?= e(asset('voice.js')) ?>" defer></script><?php endif; ?>
<?php endif; ?>
<?= notice_popup() ?>
<script>if('serviceWorker'in navigator){navigator.serviceWorker.register('sw.js').catch(function(){});}
(function(){var b=document.querySelector('.theme-toggle');if(!b)return;b.addEventListener('click',function(){var d=document.documentElement;var dark=d.dataset.theme==='dark';if(dark){delete d.dataset.theme;try{localStorage.setItem('dis-theme','light');}catch(e){}}else{d.dataset.theme='dark';try{localStorage.setItem('dis-theme','dark');}catch(e){}}});})();</script>
</body>
</html>
<?php
}

/**
 * Sends $html to the browser and closes the connection, then runs $work. Used where how long the work takes
 * must not be visible to the visitor (e.g. whether a reset email was really sent).
 */
function respond_then(string $html, callable $work): void
{
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    ignore_user_abort(true);
    if (!headers_sent()) {
        header('Content-Length: ' . strlen($html));
        header('Connection: close');
        header('Content-Encoding: none'); // shortcut: assumes no output compression; revisit if mod_deflate is enabled
    }
    echo $html;
    while (ob_get_level() > 0) ob_end_flush();
    flush();
    if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
    $work();
}

/** public/ file URL with its change time, so browsers fetch a new copy as soon as the file changes. */
function asset(string $file): string
{
    $path = __DIR__ . '/../public/' . $file;
    return $file . (is_file($path) ? '?v=' . filemtime($path) : '');
}

/** Inline Lucide icon (src/icons, ISC licence). Decorative: hidden from screen readers. */
function icon(string $name, string $class = ''): string
{
    static $cache = [];
    if (!preg_match('/^[a-z0-9-]+$/', $name)) return '';
    if (!isset($cache[$name])) {
        $f = __DIR__ . '/icons/' . $name . '.svg';
        $svg = is_file($f) ? (string)file_get_contents($f) : '';
        $svg = trim(preg_replace(['/<!--.*?-->/s', '/\s*class="[^"]*"/', '/\s+/'], ['', '', ' '], $svg));
        $cache[$name] = $svg;
    }
    if ($cache[$name] === '') return '';
    return preg_replace('/^<svg/', '<svg class="icon ' . e($class) . '" aria-hidden="true" focusable="false"', $cache[$name], 1);
}

/** CSS class carrying the category's colour pair (see .cat-* in style.css). */
function category_class(string $category): string
{
    return 'cat-' . (isset(CATEGORIES[$category]) ? $category : 'other');
}

function category_icon(string $category, string $class = ''): string
{
    $all = function_exists('categories_all') ? categories_all() : [];
    if (isset($all[$category]['icon'])) {
        return icon($all[$category]['icon'], $class);
    }
    $map = ['doctor' => 'stethoscope', 'hospital' => 'hospital', 'pharmacy' => 'pill', 'school' => 'school',
        'college' => 'graduation-cap', 'bank' => 'landmark', 'restaurant' => 'utensils', 'grocery' => 'shopping-basket',
        'clothing' => 'shirt', 'mobile' => 'smartphone', 'electronics' => 'tv', 'hardware' => 'wrench',
        'beauty' => 'scissors', 'mosque' => 'moon-star', 'government' => 'building-2', 'transport' => 'fuel',
        'hotel' => 'bed-double', 'hall' => 'party-popper', 'vehicle' => 'car', 'property' => 'house', 'printing' => 'printer',
        'solar' => 'solar-panel', 'fitness' => 'dumbbell', 'other' => 'store'];
    return icon($map[$category] ?? 'store', $class);
}
