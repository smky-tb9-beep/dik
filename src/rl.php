<?php
// Online Reinforcement Learning (RLHF-lite + Multi-Armed Bandit click-reward ranking).

/**
 * Records explicit visitor reward (+1 helpful, -1 not helpful) on an Ask DIS answer.
 * Self-correcting policy:
 *  - Downvoted unpinned AI answers (net <= -1) are auto-evicted from ai_answers so bad answers aren't repeated.
 *  - Votes never pin an answer: they are anonymous, so only the admin may make an answer permanent.
 */
function rl_record_feedback(string $q, string $intent, string $source, int $reward): array
{
    $reward = $reward >= 0 ? 1 : -1;
    $source = $source === 'ai' ? 'ai' : 'local';
    $intent = preg_replace('/[^a-z0-9_]/', '', strtolower($intent)) ?: 'unknown';
    $q = mb_substr(ai_scrub(trim($q)), 0, 300);
    if ($q === '') throw new InvalidArgumentException(t('Please enter a question.'));

    $hash = hash('sha256', assistant_normalize($q));
    $db = db();
    $db->exec('DELETE FROM assistant_feedback WHERE created_at < NOW() - INTERVAL 90 DAY');
    $db->prepare('INSERT INTO assistant_feedback (q_hash, question, intent, source, reward) VALUES (?,?,?,?,?)')
        ->execute([$hash, $q, $intent, $source, $reward]);

    $st = $db->prepare('SELECT SUM(reward) AS net FROM assistant_feedback WHERE q_hash = ?');
    $st->execute([$hash]);
    $net = (int)$st->fetchColumn();

    $evicted = false;
    if ($reward === -1 && $net <= -1) {
        $del = $db->prepare('DELETE FROM ai_answers WHERE q_hash = ? AND pinned = 0');
        $del->execute([$hash]);
        $evicted = $del->rowCount() > 0;
        // Also evict any unpinned canonical-equivalent cached entry that served this downvoted rephrasing
        if (!$evicted && function_exists('ai_content_words')) {
            $qWords = ai_content_words($q);
            if (count($qWords) >= 2) {
                $rows = $db->query('SELECT q_hash, question FROM ai_answers WHERE pinned = 0 AND question IS NOT NULL LIMIT 200')->fetchAll();
                foreach ($rows as $r) {
                    if (ai_content_words($r['question']) === $qWords) {
                        $del2 = $db->prepare('DELETE FROM ai_answers WHERE q_hash = ? AND pinned = 0');
                        $del2->execute([$r['q_hash']]);
                        if ($del2->rowCount() > 0) $evicted = true;
                    }
                }
            }
        }
    }

    return ['net' => $net, 'evicted' => $evicted];
}

/** Records an implicit positive reward when a visitor clicks Call / WhatsApp / Directions on a listing. */
function rl_record_click(int $businessId): bool
{
    if ($businessId <= 0) return false;
    $ok = db()->prepare("SELECT 1 FROM businesses WHERE id = ? AND status = 'approved'");
    $ok->execute([$businessId]);
    if (!$ok->fetchColumn()) return false;
    db()->prepare('INSERT INTO listing_rewards (business_id, impressions, clicks) VALUES (?, 1, 1)
        ON DUPLICATE KEY UPDATE clicks = clicks + 1, impressions = GREATEST(impressions, clicks + 1)')
        ->execute([$businessId]);
    listing_stat_add([$businessId], 'taps');
    return true;
}

/** Adds one to this month's $col ('taps' or 'shown') for each listing. */
function listing_stat_add(array $ids, string $col): void
{
    if (!in_array($col, ['taps', 'shown'], true)) throw new LogicException("Unknown stat $col");
    $st = db()->prepare("INSERT INTO listing_stats (business_id, month, $col) VALUES (?, ?, 1) ON DUPLICATE KEY UPDATE $col = $col + 1");
    foreach (array_unique($ids) as $id) $st->execute([$id, date('Y-m-01')]);
}

/** [business id => ['now' => [taps, shown], 'last' => [taps, shown]]] for this month and last month, zeros included. */
function listing_stats(array $ids): array
{
    if (!$ids) return [];
    $now = date('Y-m-01');
    $last = date('Y-m-01', strtotime('first day of last month'));
    $out = array_fill_keys($ids, ['now' => [0, 0], 'last' => [0, 0]]);
    $st = db()->prepare('SELECT * FROM listing_stats WHERE month IN (?, ?) AND business_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')');
    $st->execute(array_merge([$now, $last], array_values($ids)));
    foreach ($st as $r) $out[$r['business_id']][$r['month'] === $now ? 'now' : 'last'] = [(int)$r['taps'], (int)$r['shown']];
    return $out;
}

/** Pure smoothed bandit reward score (Empirical Bayes CTR + UCB exploration bonus). */
function rl_bandit_score(int $clicks, int $impressions, int $totalImpressions = 10): float
{
    if ($clicks <= 0) return 0.0;
    $ctr = ($clicks + 1.0) / ($impressions + 10.0);
    $explore = 0.15 * sqrt(log($totalImpressions + 2.0) / ($impressions + 1.0));
    return round($ctr + $explore, 6);
}

/** Summary RL metrics over the last $days days for the admin dashboard. */
function rl_stats(int $days = 30): array
{
    $st = db()->prepare('SELECT SUM(reward = 1) AS up, SUM(reward = -1) AS down FROM assistant_feedback WHERE created_at >= NOW() - INTERVAL ? DAY');
    $st->execute([max(1, $days)]);
    $r = $st->fetch() ?: ['up' => 0, 'down' => 0];
    $up = (int)($r['up'] ?? 0);
    $down = (int)($r['down'] ?? 0);
    $total = $up + $down;
    return [
        'up' => $up,
        'down' => $down,
        'total' => $total,
        'rate' => $total > 0 ? (int)round(($up / $total) * 100) : null,
    ];
}

/** Worst-rated questions (net reward < 0 or any downvotes) so the admin can fix/pin them first. */
function rl_needs_fixing(int $limit = 25): array
{
    return db()->query('SELECT MIN(question) AS question, MAX(intent) AS intent,
        SUM(reward = 1) AS up, SUM(reward = -1) AS down, SUM(reward) AS net, MAX(created_at) AS last_at
        FROM assistant_feedback
        GROUP BY q_hash
        HAVING down > 0
        ORDER BY net ASC, down DESC, last_at DESC
        LIMIT ' . max(1, $limit))->fetchAll();
}
