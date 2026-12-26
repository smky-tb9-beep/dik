<?php
// Admin: everything waiting for a decision, oldest first, with who sent it and what is proven about them.
require __DIR__ . '/../src/app.php';
require_admin();
$types = ['business' => [t('Business'), 'store'], 'claim' => [t('Claim'), 'check'], 'donor' => [t('Donor'), 'droplet'], 'job' => [t('Job'), 'briefcase'], 'notice' => [t('Notice'), 'megaphone'], 'suggestion' => [t('Correction'), 'wrench']];
$only = isset($types[$_GET['type'] ?? '']) ? $_GET['type'] : '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id = (int)($_POST['id'] ?? 0);
    $type = $_POST['type'] ?? '';
    $approve = ($_POST['decision'] ?? '') === 'approve';
    $status = $approve ? 'approved' : 'rejected';
    $reason = trim(($_POST['reason'] ?? '')) !== '' ? $_POST['reason'] : ($_POST['preset'] ?? '');
    try {
        switch ($type) {
            case 'business': listing_set_status($id, $status, $reason); break;
            case 'claim': claim_decide($id, $approve, $reason); break;
            case 'notice':
                if ($approve) notice_mark($id, !empty($_POST['official']), !empty($_POST['important']));
                notice_set_status($id, $status, $reason);
                break;
            case 'job': job_set_status($id, $status, $reason); break;
            case 'donor': donor_set_status($id, $status, $reason); break;
            case 'suggestion': $approve ? suggestion_apply($id) : suggestion_dismiss($id); break;
        }
        flash($type === 'suggestion' ? ($approve ? t('Applied.') : t('Dismissed.')) : ($approve ? t('Approved.') : t('Rejected.')));
    } catch (InvalidArgumentException $e) {
        flash($e->getMessage());
    }
    redirect('admin.php' . ($only ? "?type=$only" : ''));
}
$all = admin_inbox();
$counts = array_count_values(array_column($all, 'type'));
$list = $only ? array_values(array_filter($all, function ($i) use ($only) { return $i['type'] === $only; })) : $all;

/** Icon, title, line under it, facts [[label, ready HTML, wide?]], edit link. */
$show = function (string $type, array $r): array {
    $txt = function (?string $s): string { return '<span dir="auto">' . nl2br(e((string)$s !== '' ? $s : '—')) . '</span>'; };
    $ltr = function (?string $s): string { return '<span dir="ltr">' . e((string)$s !== '' ? $s : '—') . '</span>'; };
    switch ($type) {
        case 'business': return [category_class($r['category']), category_icon($r['category']), $r['name'], category_label($r['category']) . ' · ' . $r['area'], [
            [t('Phone'), $ltr($r['phone'])], [t('Address'), $txt($r['address'])], [t('Opening hours'), $r['hours'] ? implode('<br>', array_map('e', hours_lines($r['hours']))) : '—'],
            [t('Proof'), $r['proof_photo'] ? '<a href="proof.php?f=' . e($r['proof_photo']) . '" target="_blank"><img class="thumb" loading="lazy" src="proof.php?f=' . e($r['proof_photo']) . '" alt="' . e(t('Proof photo for {name}', ['name' => $r['name']])) . '"></a>' : '—'],
            [t('Description'), $txt($r['description']), true]], 'admin_manage.php?edit=' . (int)$r['id']];
        case 'claim': return ['green', icon('check'), $r['business_name'], t('Wants to own this listing'), [
            [t('Business'), '<a href="business.php?id=' . (int)$r['business_id'] . '" target="_blank">' . e($r['business_name']) . '</a>'], [t('Their note'), $txt($r['note']), true]], ''];
        case 'donor': return ['red', icon('droplet'), t('Blood group {group}', ['group' => "\u{2066}" . $r['blood_group'] . "\u{2069}"]), $r['user_name'] . ' · ' . $r['area'], [
            [t('Phone'), $ltr($r['phone'])], [t('Last donated'), $r['last_donated'] ? e(fmt_date($r['last_donated'])) : '—'], [t('Available'), e($r['available'] ? t('Yes') : t('No'))]], ''];
        case 'job':
            $facts = [[t('Who is hiring'), e(job_kinds()[$r['kind']])], [t('Last date to apply'), e(fmt_date($r['expires_at']))], [t('Job time'), e(job_times()[$r['job_time']] ?? '—')], [t('Open to'), e(job_open_to()[$r['open_to']])]];
            foreach (job_apply($r) as $k => $val) $facts[] = [['phone' => t('Phone'), 'whatsapp' => t('WhatsApp'), 'address' => t('Address'), 'website' => t('Website link'), 'text' => t('How to apply')][$k],
                $k === 'website' ? '<a dir="ltr" href="' . e($val) . '" target="_blank" rel="noopener noreferrer nofollow">' . e($val) . '</a>' : ($k === 'phone' || $k === 'whatsapp' ? $ltr($val) : $txt($val))];
            if ($r['source']) $facts[] = [t('Where is it from?'), $txt($r['source'])];
            $facts[] = [t('Posts'), implode('<br>', array_map(function ($p) { return '<bdi>' . e($p['name']) . '</bdi>: ' . e(implode(' · ', array_filter([t('{n} needed', ['n' => $p['seats']]), job_types()[$p['type']] ?? '', job_education()[$p['education']] ?? '', $p['pay'], $p['needs']]))); }, $r['posts'])), true];
            if ($r['description'] !== '') $facts[] = [t('Details'), $txt($r['description']), true];
            if ($r['photos']) $facts[] = [t('Advertisement picture'), post_pictures($r['photos']), true];
            return [$r['kind'] === 'government' ? 'green' : 'blue', icon($r['kind'] === 'government' ? 'landmark' : 'briefcase'), $r['title'], $r['employer'] . ' · ' . $r['area'], $facts, 'admin_posts.php?edit=job:' . (int)$r['id']];
        case 'notice':
            $facts = [[t('When'), e(notice_when($r))], [t('Area'), $txt($r['area'])]];
            if ($r['place']) $facts[] = [t('Place'), $txt($r['place'])];
            if ($r['phone']) $facts[] = [t('Phone'), $ltr($r['phone'])];
            if ($r['whatsapp']) $facts[] = [t('WhatsApp'), $ltr($r['whatsapp'])];
            if (in_array($r['type'], NOTICE_PROVEN, true)) $facts[] = [t('Where is it from?'), $txt($r['source'])];
            $facts[] = [t('Notice text'), $txt($r['body']), true];
            if ($r['photos']) $facts[] = [t('Pictures'), post_pictures($r['photos']), true];
            [$ic, $color] = notice_look($r['type']);
            return [$color, icon($ic), $r['title'], notice_kind($r) . ' · ' . $r['user_name'], $facts, 'admin_posts.php?edit=notice:' . (int)$r['id']];
    }
    $facts = [];
    foreach (['phone' => t('Phone'), 'hours' => t('Opening hours'), 'address' => t('Address')] as $k => $label) {
        if ($r[$k] !== null) $facts[] = [$label, ((string)$r["current_$k"] !== '' ? '<s dir="auto">' . e($r["current_$k"]) . '</s><br>' : '') . $txt($r[$k])];
    }
    if ($r['closed']) $facts[] = [t('Status'), e(t('Closed permanently'))];
    if ($r['note']) $facts[] = [t('Their note'), $txt($r['note']), true];
    return ['green', icon('wrench'), $r['business_name'], t('A visitor suggested a correction'), $facts, 'admin_manage.php?edit=' . (int)$r['business_id']];
};
layout_header(t('Review queue'));
echo admin_tabs('admin.php');
?>
<header class="ph"><div><h1><?= e(t('Review queue')) ?></h1><p><?= e($all ? t('{n} waiting: urgent notices first, then oldest', ['n' => count($all)]) : t('All done. Nothing is waiting for you.')) ?></p></div></header>
<?php if ($all): ?>
<nav class="seg" aria-label="<?= e(t('Filter')) ?>">
  <a href="admin.php"<?= $only === '' ? ' aria-current="true"' : '' ?>><?= e(t('All')) ?><i><?= count($all) ?></i></a>
  <?php foreach ($types as $k => [$label]): if (empty($counts[$k]) && $k !== $only) continue; ?><a href="admin.php?type=<?= $k ?>"<?= $only === $k ? ' aria-current="true"' : '' ?>><?= e($label) ?><i><?= $counts[$k] ?? 0 ?></i></a><?php endforeach; ?>
</nav>
<?php endif; ?>
<?php if (!$list): ?><div class="empty"><?= icon('check') ?><p><?= e(t('Nothing waiting.')) ?></p></div><?php endif; ?>
<div class="rvs">
<?php foreach ($list as $n => ['type' => $type, 'at' => $at, 'row' => $r, 'proven' => $proven]):
    [$class, $ic, $title, $sub, $facts, $edit] = $show($type, $r);
    $hidden = csrf_field() . '<input type="hidden" name="type" value="' . $type . '"><input type="hidden" name="id" value="' . (int)$r['id'] . '">'; ?>
<details class="rv"<?= $n === 0 ? ' open' : '' ?>>
  <summary><span class="ic <?= $class ?>"><?= $ic ?></span><span class="rv-t"><b dir="auto"><?= e($title) ?></b><small dir="auto"><?= e($sub) ?></small></span><span class="kind"><?= e($types[$type][0]) ?></span><time datetime="<?= e(substr($at, 0, 10)) ?>"><?= e(days_ago($at)) ?></time></summary>
  <div class="rv-body">
    <?php if ($type === 'notice' && notice_urgent($r)): ?><p class="soon"><?= e(t('Urgent: {when}', ['when' => notice_when($r)])) ?></p><?php endif; ?>
    <?php if ($warn = $type === 'job' ? job_warnings($r, (bool)$r['user_admin']) : ($type === 'notice' ? notice_warnings($r) : [])): ?><div class="warn"><?= icon('megaphone') ?><p><b><?= e(t('Check before you approve.')) ?></b> <?= e(implode(' ', $warn)) ?></p></div><?php endif; ?>
    <dl class="facts"><?php foreach ($facts as $f): ?><div<?= !empty($f[2]) ? ' class="full"' : '' ?>><dt><?= e($f[0]) ?></dt><dd><?= $f[1] ?></dd></div><?php endforeach; ?></dl>
    <?php if (!empty($r['user_name'])): $ticks = array_filter(explode(',', (string)$r['user_uses'])); ?>
    <div class="person"><span class="avatar" aria-hidden="true"><?= e(initials($r['user_name'])) ?></span>
      <div><b dir="auto"><?= e($r['user_name']) ?></b><small><?= $r['user_phone'] ? '<a dir="ltr" href="tel:' . e(preg_replace('/[^\d+]/', '', $r['user_phone'])) . '">' . e($r['user_phone']) . '</a>' : e(t('No phone')) ?> · <span dir="ltr"><?= e($r['user_email']) ?></span></small>
        <?php if ($ticks): ?><small><?= e(t('Ticked: {list}', ['list' => implode(', ', array_map('uses_label', $ticks))])) ?></small><?php endif; ?></div>
      <?php if ($proven['shops']): ?><span class="proof ok"><?= icon('check') ?><span dir="auto"><?= e(t('Owner of {name}', ['name' => implode(', ', $proven['shops'])])) ?></span></span><?php endif; ?>
      <?php if ($proven['donor']): ?><span class="proof ok"><?= icon('check') ?><?= e(t('Approved donor')) ?></span><?php endif; ?>
      <?php if (!$proven['shops'] && !$proven['donor']): ?><span class="proof"><?= icon('user') ?><?= e(t('Individual')) ?></span><?php endif; ?></div>
    <?php endif; ?>
    <div class="rv-act">
      <form method="post"<?= $type === 'notice' ? ' class="marks"' : '' ?>><?= $hidden ?><?= $type === 'notice' ? notice_marks($r) : '' ?><button name="decision" value="approve"><?= icon('check') ?><?= e($type === 'suggestion' ? t('Apply') : t('Approve')) ?></button></form>
      <?php if ($type === 'suggestion'): ?><form method="post"><?= $hidden ?><button class="secondary" name="decision" value="reject"><?= e(t('Dismiss')) ?></button></form>
      <?php else: ?><details class="rej"><summary class="btn secondary"><?= e(t('Reject')) ?></summary>
        <form method="post"><?= $hidden ?>
          <fieldset class="presets"><legend class="sr-only"><?= e(t('Reason')) ?></legend><?php foreach (review_reasons_en($type) as $en): ?><label><input type="radio" name="preset" value="<?= e($en) ?>"><?= e(t($en)) ?></label><?php endforeach; ?></fieldset>
          <label class="why"><?= e(t('Or write the reason. The person sees it.')) ?> <input name="reason" dir="auto" maxlength="300"></label>
          <button class="danger" name="decision" value="reject"><?= e(t('Reject and send reason')) ?></button>
        </form></details><?php endif; ?>
      <?php if ($edit): ?><a class="edit" href="<?= e($edit) ?>"><?= e(t('Edit first')) ?></a><?php endif; ?>
    </div>
  </div>
</details>
<?php endforeach; ?>
</div>
<?php layout_footer();
