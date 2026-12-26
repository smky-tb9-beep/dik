<?php
// The admin's decision on anything people send, and the reason they see on My account.

/** Ready-made reasons, saved in English; t() shows each person their own language. Every one is also in lang/ur.php. */
function review_reasons_en(string $type = 'all'): array
{
    if ($type === 'blood') return ['We could not reach the contact number.', 'Do not write the name or illness of the patient.', 'Blood cannot be sold or bought.', 'Important details are missing.'];
    return array_merge(['The photo is not clear.', 'The phone number is wrong.', 'It is already listed.', 'Important details are missing.', 'This is not allowed here.'],
        in_array($type, ['job', 'all'], true) ? ['The picture cannot be read.', 'It asks for money.', 'Please add the official website.'] : [],
        $type === 'notice' ? ['The picture cannot be read.'] : [],
        in_array($type, ['notice', 'all'], true) ? ['Shop offers are not notices.', 'Please add where the news is from.'] : []);
}

function review_reason(?string $reason): ?string
{
    $reason = mb_substr(trim((string)$reason), 0, 300);
    return $reason === '' ? null : $reason;
}

/** $table is a fixed name from code, never user input. A post its owner took down stays down. */
function review_set(string $table, int $id, string $status, ?string $reason = null): void
{
    if (!in_array($status, ['approved', 'rejected'], true)) throw new InvalidArgumentException(t('Bad status.'));
    $q = db()->prepare("SELECT status FROM $table WHERE id = ?");
    $q->execute([$id]);
    $now = $q->fetchColumn();
    if ($now === 'filled') throw new InvalidArgumentException(t('This job is already filled.'));
    if ($now === 'solved') throw new InvalidArgumentException(t('This is already marked as solved.'));
    if ($now === 'found') throw new InvalidArgumentException(t('The person who asked has already found blood.'));
    if ($now === 'removed') throw new InvalidArgumentException(t('The person who posted this has taken it down.'));
    db()->prepare("UPDATE $table SET status = ?, reject_reason = ? WHERE id = ?")
        ->execute([$status, $status === 'approved' ? null : review_reason($reason), $id]);
}

/** user id => ['shops' => names of their live businesses, 'donor' => approved donor]: what is proven, not what was ticked. */
function users_proven(array $userIds): array
{
    $ids = implode(',', array_unique(array_map('intval', $userIds))) ?: '0';
    $out = [];
    foreach (db()->query("SELECT owner_id, name FROM businesses WHERE status = 'approved' AND owner_id IN ($ids) ORDER BY name") as $r) $out[(int)$r['owner_id']]['shops'][] = $r['name'];
    foreach (db()->query("SELECT user_id FROM donors WHERE status = 'approved' AND hidden = 0 AND user_id IN ($ids)") as $r) $out[(int)$r['user_id']]['donor'] = true;
    return array_map(function ($p) { return $p + ['shops' => [], 'donor' => false]; }, $out);
}

/** Everything waiting for the admin in one list: blood needed soonest, urgent notices, then oldest first: [['type', 'at', 'row', 'proven'], …]. */
function admin_inbox(): array
{
    $list = [];
    foreach (admin_queue() + ['suggestions' => suggestions_pending(), 'reports' => reports_pending()] as $kind => $rows) {
        $type = ['businesses' => 'business', 'claims' => 'claim', 'notices' => 'notice', 'jobs' => 'job', 'donors' => 'donor', 'suggestions' => 'suggestion', 'blood' => 'blood', 'reports' => 'report'][$kind];
        foreach ($rows as $r) $list[] = ['type' => $type, 'at' => $kind === 'donors' ? $r['updated_at'] : $r['created_at'], 'row' => $r];
    }
    $first = function (array $i): string { return $i['type'] === 'blood' ? '0' . $i['row']['needed_at'] : ($i['type'] === 'notice' && notice_urgent($i['row']) ? '1' : '2'); }; // a patient or a power cut tomorrow cannot wait its turn
    usort($list, function ($a, $b) use ($first) { return strcmp($first($a), $first($b)) ?: strcmp($a['at'], $b['at']) ?: $a['row']['id'] <=> $b['row']['id']; });
    $who = function (array $i): int { return (int)($i['row']['user_id'] ?? $i['row']['owner_id'] ?? 0); };
    $proven = users_proven(array_map($who, $list));
    foreach ($list as &$i) $i['proven'] = $proven[$who($i)] ?? ['shops' => [], 'donor' => false];
    return $list;
}
