<?php
function claim_create(int $businessId, int $userId, string $note): int
{
    $note = trim($note);
    $q = db()->prepare("SELECT owner_id FROM businesses WHERE id = ? AND status = 'approved'");
    $q->execute([$businessId]);
    $b = $q->fetch();
    if (!$b) throw new InvalidArgumentException(t('This business cannot be claimed.'));
    if ($b['owner_id'] !== null) throw new InvalidArgumentException(t('This business already has an owner. Contact us if you think this is wrong.'));
    if (mb_strlen($note) < 20) throw new InvalidArgumentException(t('Please tell us a bit more (at least 20 characters) so we can verify you.'));
    user_require_phone($userId);
    try {
        db()->prepare('INSERT INTO claims (business_id, user_id, note) VALUES (?,?,?)')->execute([$businessId, $userId, mb_substr($note, 0, 2000)]);
    } catch (PDOException $e) {
        if ($e->errorInfo[1] !== 1062) throw $e;
        // one row per user+business: a rejected claim may be re-opened with a new note, a pending/approved one may not
        $q = db()->prepare("UPDATE claims SET status = 'pending', reject_reason = NULL, note = ?, created_at = NOW() WHERE business_id = ? AND user_id = ? AND status = 'rejected'");
        $q->execute([mb_substr($note, 0, 2000), $businessId, $userId]);
        if (!$q->rowCount()) throw new InvalidArgumentException(t('You have already sent a claim for this business.'));
        $id = db()->prepare('SELECT id FROM claims WHERE business_id = ? AND user_id = ?');
        $id->execute([$businessId, $userId]);
        return (int)$id->fetchColumn();
    }
    return (int)db()->lastInsertId();
}

function claim_for_user(int $businessId, int $userId): ?array
{
    $q = db()->prepare('SELECT * FROM claims WHERE business_id = ? AND user_id = ?');
    $q->execute([$businessId, $userId]);
    return $q->fetch() ?: null;
}

/** The person's claims that are still waiting or were not accepted. An approved one shows as their business. */
function claims_open(int $userId): array
{
    $q = db()->prepare("SELECT c.*, b.name AS business_name, b.category, b.owner_id FROM claims c JOIN businesses b ON b.id = c.business_id
        WHERE c.user_id = ? AND c.status <> 'approved' ORDER BY c.created_at DESC");
    $q->execute([$userId]);
    return $q->fetchAll();
}

/** Approving gives the business to this claimant and closes every other pending claim on it. */
function claim_decide(int $claimId, bool $approve, ?string $reason = null): void
{
    $db = db();
    $db->beginTransaction();
    try {
        $q = $db->prepare("SELECT c.business_id, c.user_id, b.owner_id, b.status AS business_status FROM claims c JOIN businesses b ON b.id = c.business_id
            WHERE c.id = ? AND c.status = 'pending' FOR UPDATE");
        $q->execute([$claimId]);
        $c = $q->fetch();
        if (!$c) throw new InvalidArgumentException(t('Claim not found or already decided.'));
        if ($approve) {
            if ($c['owner_id'] !== null) throw new InvalidArgumentException(t('This business already has an owner.'));
            if ($c['business_status'] !== 'approved') throw new InvalidArgumentException(t('This business is no longer listed.'));
            $db->prepare('UPDATE businesses SET owner_id = ? WHERE id = ?')->execute([$c['user_id'], $c['business_id']]);
            $db->prepare("UPDATE claims SET status = 'rejected' WHERE business_id = ? AND id <> ? AND status = 'pending'")
                ->execute([$c['business_id'], $claimId]);
        }
        $db->prepare('UPDATE claims SET status = ?, reject_reason = ? WHERE id = ?')->execute([$approve ? 'approved' : 'rejected', $approve ? null : review_reason($reason), $claimId]);
        $db->commit();
    } catch (Throwable $e) {
        $db->rollBack();
        throw $e;
    }
}
