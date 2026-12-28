<?php
require __DIR__ . '/../src/app.php';
$weather = weather_now();
$prayers = prayer_all();
$soonest = prayer_soonest($prayers, date('H:i'));
$hijri = hijri_format(hijri_from_date(date('Y-m-d')));
$mandi = array_values(array_filter([mandi_list('shop'), mandi_list('whole')], function ($l) { return $l && $l['rows']; }))[0] ?? null; // nothing older than 7 days
$counts = listing_category_counts();
$total = array_sum($counts);
$recent = listings_recent(6);
$notices = notices_active(3);
$sponsor = home_sponsor();
$jobCount = jobs_search([], 1, 1)['total'];
$donorCount = donors_count();
$quick = ['pharmacy', 'doctor', 'hospital', 'transport', 'bank', 'restaurant'];
layout_header(t('Home'), 'none');
?>
<section class="hero">
  <div class="hero-bg">
    <?php foreach (hero_photos() as $i => $ph): ?>
    <figure<?= $i ? '' : ' class="on"' ?>><img src="<?= e($ph['src']) ?>" alt="" decoding="async" fetchpriority="<?= $i ? 'low' : 'high' ?>">
      <figcaption><b><?= e(t($ph['place'])) ?></b><small><?= e(t('Photo:')) ?> <a href="<?= e($ph['source']) ?>" rel="noopener" target="_blank"><?= e($ph['author']) ?></a>, <a href="<?= e($ph['license_url']) ?>" rel="noopener license" target="_blank"><?= e($ph['license']) ?></a></small></figcaption></figure>
    <?php endforeach; ?>
    <button type="button" class="hero-pause" aria-label="<?= e(t('Pause photos')) ?>" data-play="<?= e(t('Play photos')) ?>" hidden><?= icon('pause', 'i-pause') ?><?= icon('play', 'i-play') ?></button>
  </div>
  <div class="wrap">
  <div class="hero-main">
    <span class="eyebrow"><?= icon('map-pin') ?><?= e(t('Dera Ismail Khan · {n} places listed', ['n' => $total])) ?></span>
    <h1><?= e(t('Find any shop, doctor or service in D.I. Khan')) ?></h1>
    <p class="lead"><?= e(t('Phone numbers, addresses and opening hours for local businesses, plus jobs, blood donors and daily mandi rates.')) ?></p>
    <form class="hero-search" method="get" action="directory.php" role="search">
      <label class="field"><?= icon('search') ?><span class="sr-only"><?= e(t('Search the directory')) ?></span>
        <input type="search" name="q" placeholder="<?= e(t('Search doctors, shops, schools…')) ?>" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="hero-suggest" autocomplete="off"></label>
      <select name="category" aria-label="<?= e(t('Category')) ?>">
        <option value=""><?= e(t('All categories')) ?></option>
        <?php foreach (categories_map() as $k => $label): ?><option value="<?= e($k) ?>"><?= e(category_label($k)) ?></option><?php endforeach; ?>
      </select>
      <button><?= e(t('Search')) ?></button>
      <ul id="hero-suggest" class="suggest" role="listbox" aria-label="<?= e(t('Suggestions')) ?>" hidden></ul>
    </form>
    <nav class="chips" aria-label="<?= e(t('Popular')) ?>">
      <a class="chip-ai" href="#ask"><?= icon('sparkles') ?><?= e(t('Ask Lehar')) ?></a>
      <?php foreach ($quick as $k): ?><a href="directory.php?category=<?= e($k) ?>"><?= category_icon($k) ?><?= e(category_label($k)) ?></a><?php endforeach; ?>
    </nav>
  </div>
  </div>
</section>

<div class="wrap">
  <section class="today" aria-label="<?= e(t('Today in D.I. Khan')) ?>">
    <div>
      <span class="label"><?= e(t('Weather')) ?></span>
      <?php if ($weather): ?>
        <span class="value"><?= icon(weather_icon($weather['code'])) ?><span dir="ltr"><?= e(number_format($weather['temp'], 0)) ?>°C</span></span>
        <span class="sub"><?= e(t($weather['label'])) ?></span>
      <?php else: ?><span class="sub"><?= e(t('Not available right now')) ?></span><?php endif; ?>
    </div>
    <div class="prayer-cell">
      <div class="prayer-scroll">
      <table class="prayer-table">
        <caption class="label"><?= e(t('Prayer times today')) ?> · <?= e($hijri) ?></caption>
        <thead><tr><td></td><?php foreach (PRAYERS as $p): ?><th scope="col"><?= e(t($p)) ?></th><?php endforeach; ?></tr></thead>
        <tbody>
        <?php foreach ($prayers as $fiqh => $times): $next = $times ? next_prayer($times, date('H:i')) : null; ?>
          <tr data-fiqh="<?= e($fiqh) ?>">
            <th scope="row"><?= e(fiqh_label($fiqh)) ?><?php if ($fiqh === 'jafaria'): ?> <small><?= e(t('calculated')) ?></small><?php endif; ?></th>
            <?php if ($times): ?>
              <?php foreach (PRAYERS as $p): ?><td dir="ltr" data-p="<?= e($p) ?>"<?= $p === $next ? ' class="next" aria-current="true"' : '' ?>><?= e($times[$p]) ?></td><?php endforeach; ?>
            <?php else: ?><td colspan="5" class="sub"><?= e(t('Not available right now')) ?></td><?php endif; ?>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      </div>
      <?php if ($soonest): ?>
        <p class="countdown sub" data-times="<?= e(json_encode(prayer_countdown_data($prayers))) ?>"><?= e(prayer_countdown_text($soonest)) ?></p>
      <?php endif; ?>
      <?php if (ramadan_window(date('Y-m-d'))['open']): ?><a class="more" href="ramadan.php"><?= e(t('Ramadan sehri and iftar times')) ?></a><?php endif; ?>
    </div>
    <div>
      <span class="label"><?= e(t('Mandi rates')) ?></span>
      <?php if ($mandi): ?>
        <a href="mandi.php"><?= e($mandi['age'] === 0 ? t('Updated today') : t('Updated {date}', ['date' => fmt_date($mandi['date'])])) ?></a>
        <span class="sub"><?= e(t('{n} items', ['n' => count($mandi['rows'])])) ?></span>
      <?php else: ?>
        <a href="mandi.php"><?= e(t('See prices')) ?></a>
        <span class="sub"><?= e(t('No new rates yet')) ?></span>
      <?php endif; ?>
    </div>
  </section>

  <?php if ($sponsor): $photo = listing_photos((int)$sponsor['id'])[0] ?? null; ?>
  <section class="section sponsor" data-biz-id="<?= (int)$sponsor['id'] ?>" aria-label="<?= e(t('Sponsored')) ?>">
    <?php if ($photo): ?><img src="photo.php?f=<?= e($photo) ?>" alt=""><?php endif; ?>
    <div><span class="tag"><?= e(t('Sponsored')) ?></span>
      <h2><a href="business.php?id=<?= (int)$sponsor['id'] ?>"><?= e($sponsor['name']) ?></a></h2>
      <p class="muted"><?= e(category_label($sponsor['category'])) ?><?= $sponsor['area'] ? ' · ' . e($sponsor['area']) : '' ?></p>
      <?php if ($sponsor['description']): ?><p dir="auto"><?= e(mb_strimwidth(preg_replace('/\s+/u', ' ', $sponsor['description']), 0, 140, '…')) ?></p><?php endif; ?>
      <?php if ($sponsor['phone']): ?><a class="btn" href="tel:<?= e(preg_replace('/[^\d+]/', '', $sponsor['phone'])) ?>"><?= icon('phone') ?><?= e(t('Call')) ?></a><?php endif; ?></div>
  </section>
  <?php endif; ?>

  <section class="section">
    <div class="section-head">
      <h2><?= e(t('Browse by category')) ?></h2>
      <a href="directory.php"><?= e(t('See all')) ?><?= icon(text_dir() === 'rtl' ? 'chevron-left' : 'chevron-right') ?></a>
    </div>
    <ul class="tiles">
      <?php foreach (categories_map() as $k => $label): ?>
      <li><a class="<?= category_class($k) ?>" href="directory.php?category=<?= e($k) ?>">
        <span class="ic <?= category_class($k) ?>"><?= category_icon($k) ?></span>
        <span class="t"><b><?= e(category_label($k)) ?></b><?php if (!empty($counts[$k])): ?><small><?= e(t($counts[$k] === 1 ? '{n} place' : '{n} places', ['n' => $counts[$k]])) ?></small><?php endif; ?></span>
      </a></li>
      <?php endforeach; ?>
    </ul>
  </section>

  <div class="section split">
    <section>
      <div class="section-head">
        <h2><?= e(t('Recently added')) ?></h2>
        <a href="directory.php"><?= e(t('See all')) ?><?= icon(text_dir() === 'rtl' ? 'chevron-left' : 'chevron-right') ?></a>
      </div>
      <?php if ($recent): ?>
      <ul class="list">
        <?php foreach ($recent as $b): ?>
        <li class="row">
          <span class="ic <?= category_class($b['category']) ?>"><?= category_icon($b['category']) ?></span>
          <span class="main">
            <a href="business.php?id=<?= (int)$b['id'] ?>"><?= e($b['name']) ?></a>
            <span class="meta"><span><?= e(category_label($b['category'])) ?></span><?php if ($b['area'] || $b['address']): ?><span><?= icon('map-pin') ?> <?= e($b['area'] ?: $b['address']) ?></span><?php endif; ?></span>
          </span>
        </li>
        <?php endforeach; ?>
      </ul>
      <?php else: ?>
        <div class="empty"><p><?= e(t('No places listed yet.')) ?></p><a class="btn" href="add.php"><?= e(t('Add a business')) ?></a></div>
      <?php endif; ?>
    </section>

    <section>
      <div class="section-head"><h2><?= e(t('Community')) ?></h2></div>
      <div class="community">
        <a href="jobs.php"><span class="ic blue"><?= icon('briefcase') ?></span><span class="t"><b><?= e(t('Jobs')) ?></b><small><?= e(t('{n} open', ['n' => $jobCount])) ?></small></span><?= icon('chevron-right', 'chev') ?></a>
        <a href="donors.php"><span class="ic red"><?= icon('droplet') ?></span><span class="t"><b><?= e(t('Blood donors')) ?></b><small><?= e(t('{n} available now', ['n' => $donorCount])) ?></small></span><?= icon('chevron-right', 'chev') ?></a>
        <a href="notices.php"><span class="ic amber"><?= icon('megaphone') ?></span><span class="t"><b><?= e(t('Notices')) ?></b><small><?= $notices ? e($notices[0]['title']) : e(t('Power cuts, events, lost & found')) ?></small></span><?= icon('chevron-right', 'chev') ?></a>
        <a href="mandi.php"><span class="ic green"><?= icon('wheat') ?></span><span class="t"><b><?= e(t('Mandi rates')) ?></b><small><?= e(t('Daily prices of vegetables, flour, meat')) ?></small></span><?= icon('chevron-right', 'chev') ?></a>
      </div>
      <div class="cta">
        <h3><?= e(t('Own a business in D.I. Khan?')) ?></h3>
        <p><?= e(t('List it for free so customers can find your number, location and hours.')) ?></p>
        <a class="btn" href="add.php"><?= icon('plus') ?><?= e(t('Add your business')) ?></a>
      </div>
      <div class="cta" id="app">
        <h3><?= e(t('Get the Android app')) ?></h3>
        <p><?= e(t('Directory, prayer times and Lehar on your phone. If Android asks, allow installs from your browser.')) ?></p>
        <a class="btn" href="download/dis.apk" download><?= icon('smartphone') ?><?= e(t('Download app')) ?></a>
      </div>
    </section>
  </div>
</div>
<script src="<?= e(asset('hero.js')) ?>" defer></script>
<script src="<?= e(asset('prayer.js')) ?>" defer></script>
<script src="<?= e(asset('search.js')) ?>" defer></script>
<?php layout_footer();
