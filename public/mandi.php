<?php
// Mandi rates: official shop prices, wholesale prices (?list=whole), and one item with its chart (?item=).
require __DIR__ . '/../src/app.php';
$list = ($_GET['list'] ?? '') === 'whole' ? 'whole' : 'shop';
$price = function (array $r): string { return '<bdi>' . e(mandi_rs($r)) . '</bdi>'; };
$change = function (array $r): string {
    if ($r['change'] === null) return '<span class="ch">' . e(t('First price')) . '</span>';
    if ((float)$r['change'] === 0.0) return '<span class="ch">' . e(t('Same')) . '</span>';
    $up = $r['change'] > 0;
    return '<span class="ch ' . ($up ? 'up' : 'dn') . '">' . ($up ? '▲ ' : '▼ ') . e(t($up ? 'Up Rs {n}' : 'Down Rs {n}', ['n' => mandi_money(abs($r['change']))])) . '</span>';
};
$updated = function (string $date): string { return mandi_age($date) === 0 ? t('Updated today, {date}', ['date' => fmt_date($date)]) : t('Last updated {date}', ['date' => fmt_date($date)]); };

if (isset($_GET['item'])) {
    $item = mandi_item((int)$_GET['item']);
    if (!$item || $item['hidden']) {
        http_response_code(404);
        layout_header(t('Not found'), 'narrow');
        echo '<div class="empty">', icon('wheat'), '<p>', e(t('This item is not on the list.')), '</p><a class="btn secondary" href="mandi.php">', e(t('See all rates')), '</a></div>';
        layout_footer();
        exit;
    }
    layout_header(mandi_name($item), 'mid');
    echo '<div class="mandi"><p class="crumb"><a href="mandi.php">', e(t('Mandi rates')), '</a></p><header class="ph"><h1>', e(mandi_name($item)), '</h1></header><div class="two">';
    foreach (MANDI_LISTS as $l => $u) {
        if ($item["{$u}_en"] === '') continue;
        $r = array_values(array_filter(mandi_newest($l), function ($r) use ($item) { return $r['id'] === $item['id']; }))[0] ?? null;
        echo '<div class="sheet"><div class="pad"><span class="muted">', e(mandi_list_name($l)), ', ', e(t('per {unit}', ['unit' => mandi_unit($item, $l)])), '</span>',
            !$r ? '<p>' . e(t('No price yet.')) . '</p>' : ($r['age'] > MANDI_MAX_DAYS ? '<p>' . e(t('No new rates since {date}.', ['date' => fmt_date($r['rate_date'])])) . '</p>'
                : '<b class="big">' . $price($r) . '</b>' . $change($r) . '<small class="muted">' . e($updated($r['rate_date'])) . '</small>'), '</div></div>';
    }
    echo '</div>';
    foreach (MANDI_LISTS as $l => $u) {
        $days = $item["{$u}_en"] === '' ? [] : mandi_history((int)$item['id'], $l);
        if (count($days) < 2) continue;
        $mid = array_map(function ($d) { return mandi_mid($d['price_min'], $d['price_max']); }, $days);
        [$lo, $hi] = [min($mid), max($mid)];
        $span = max($hi - $lo, $hi / 10);
        $pow = 10 ** floor(log10($span / 3));
        $step = $pow * ($span / 3 / $pow > 5 ? 10 : ($span / 3 / $pow > 2 ? 5 : 2)); // 2, 5, 10, 20, 50…
        [$lo, $hi] = [floor($lo / $step) * $step, ceil($hi / $step) * $step];
        if ($lo === $hi) $hi += $step;
        $from = strtotime($days[0]['rate_date']);
        $x = function (string $day) use ($from, $days) { return round(56 + (strtotime($day) - $from) / (strtotime(end($days)['rate_date']) - $from) * 488, 1); };
        $y = function (float $v) use ($lo, $hi) { return round(176 - ($v - $lo) / ($hi - $lo) * 160, 1); };
        $first = mandi_money($mid[0]);
        $last = mandi_money(end($mid));
        echo '<div class="sheet"><div class="pad"><h2>', e(t($l === 'whole' ? 'Wholesale price in the last 30 days' : 'Shop price in the last 30 days')), '</h2>',
            '<svg class="chart" viewBox="0 0 560 206" role="img" aria-label="', e(t('{item}: Rs {a} on {from}, Rs {b} on {to}', ['item' => mandi_name($item), 'a' => $first, 'b' => $last, 'from' => fmt_date($days[0]['rate_date']), 'to' => fmt_date(end($days)['rate_date'])])), '">';
        for ($v = $lo; $v <= $hi + $step / 2; $v += $step) echo '<line x1="56" x2="544" y1="', $y($v), '" y2="', $y($v), '"/><text x="46" y="', $y($v) + 5, '" text-anchor="end">', mandi_money($v), '</text>';
        echo '<polyline points="', implode(' ', array_map(function ($d, $m) use ($x, $y) { return $x($d['rate_date']) . ',' . $y($m); }, $days, $mid)), '"/>';
        foreach ($days as $i => $d) echo '<circle cx="', $x($d['rate_date']), '" cy="', $y($mid[$i]), '" r="', $i === count($days) - 1 ? 5 : 3, '"/>';
        $day = function (string $d): string { return "\u{2068}" . e(fmt_date($d)) . "\u{2069}"; }; // keeps an Urdu date in order inside the left-to-right chart
        echo '<text x="56" y="202">', $day($days[0]['rate_date']), '</text><text x="544" y="202" text-anchor="end">', $day(end($days)['rate_date']), '</text></svg>',
            '<p class="muted">', e(t('Middle of the lowest and highest price, in rupees per {unit}.', ['unit' => mandi_unit($item, $l)])), '</p>',
            '<details><summary>', e(t('See the numbers')), '</summary><table class="queue"><tr><th>', e(t('Date')), '</th><th>', e(t('Price (Rs)')), '</th></tr>';
        foreach (array_reverse($days) as $d) echo '<tr><td>', e(fmt_date($d['rate_date'])), '</td><td><bdi dir="ltr">', e(mandi_range($d['price_min'], $d['price_max'])), '</bdi></td></tr>';
        echo '</table></details></div></div>';
    }
    echo '</div>';
    layout_footer();
    exit;
}

$l = mandi_list($list);
$rows = $l['rows'] ?? [];
$photo = $list === 'shop' ? mandi_photo() : null;
$groups = array_unique(array_column($rows, 'grp'));
layout_header(t('Mandi rates'), 'mid');
?>
<div class="mandi">
<header class="ph"><div><h1><?= e(t('Mandi rates')) ?></h1><p><?= e($rows ? $updated($l['date']) : t('Prices in shops and at the Sabzi Mandi')) ?></p></div>
  <?php if ($rows): ?><a class="btn secondary" href="https://wa.me/?text=<?= rawurlencode(mandi_share($list)) ?>" target="_blank" rel="noopener"><?= icon('message-circle') ?><?= e(t('Share')) ?></a><?php endif; ?></header>
<nav class="seg" aria-label="<?= e(t('Which prices')) ?>"><?php foreach (['shop' => 'mandi.php', 'whole' => 'mandi.php?list=whole'] as $k => $href): ?><a href="<?= $href ?>"<?= $k === $list ? ' aria-current="page"' : '' ?>><?= e(mandi_list_name($k)) ?></a><?php endforeach; ?></nav>
<?php if (!$rows): ?>
  <div class="empty"><?= icon('wheat') ?><p><?= e($l ? t('No new rates since {date}.', ['date' => fmt_date($l['date'])]) : t('Rates have not been added yet.')) ?></p></div>
<?php else: ?>
  <?php if ($l['age'] >= MANDI_WARN_DAYS): ?><div class="warn"><?= icon('clock') ?><p><b><?= e(t('These rates are {n} days old.', ['n' => $l['age']])) ?></b> <?= e(t('Prices may have changed.')) ?></p></div><?php endif; ?>
  <div class="find" data-find hidden><input type="search" placeholder="<?= e(t('Search an item')) ?>" aria-label="<?= e(t('Search an item')) ?>">
    <?php if (count($groups) > 1): ?><select aria-label="<?= e(t('Kind of item')) ?>"><?= options(array_combine($groups, array_map('mandi_group_name', $groups)), '', t('All items')) ?></select><?php endif; ?></div>
  <p class="muted src"><span><?= e($list === 'whole' ? t('Auction prices at the Sabzi Mandi, for large amounts.') : t('From the official price list for shops.')) ?></span>
    <?php if ($photo): ?><a href="photo.php?f=<?= e($photo['file']) ?>" target="_blank"><?= e(t('See the list of {date}', ['date' => fmt_date($photo['rate_date'])])) ?></a><?php endif; ?></p>
  <?php foreach ($groups as $g): ?>
  <section data-group="<?= e($g) ?>"><h2 class="lab"><?= e(mandi_group_name($g)) ?></h2><div class="sheet">
    <?php foreach ($rows as $r): if ($r['grp'] !== $g) continue; ?>
    <a class="rt" href="mandi.php?item=<?= (int)$r['id'] ?>" data-name="<?= e(mb_strtolower($r['name_en'] . ' ' . $r['name_ur'])) ?>"><span class="n"><b><?= e(mandi_name($r)) ?></b><small><?= e(t('per {unit}', ['unit' => mandi_unit($r, $list)])) ?><?= $r['rate_date'] === $l['date'] ? '' : ' · <em>' . e(mandi_when($r['rate_date'])) . '</em>' ?></small></span>
      <span class="p"><b><?= $price($r) ?></b><?= $change($r) ?></span></a>
    <?php endforeach; ?>
  </div></section>
  <?php endforeach; ?>
  <p class="muted" data-none role="status" data-text="<?= e(t('No item with this name.')) ?>"></p>
  <?php if ($list === 'shop'): ?><p class="muted"><?= e(t('Is a shop asking for more? Show the shopkeeper the official list.')) ?></p><?php endif; ?>
<?php endif; ?>
</div>
<?php if ($rows): ?><script src="<?= e(asset('search.js')) ?>" defer></script><?php endif; ?>
<?php layout_footer();
