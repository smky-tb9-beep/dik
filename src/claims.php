<?php
function claim_create(int $businessId, int $userId, string $note): int
{
    $note = trim($note);
    $q = db()->prepare("SELECT owner_id FROM businesses WHERE id = ? AND status = 'approved'");
    $q->execute([$businessId]);
    $b = $q->fetch();
    if (!$b) throw new InvalidArgumentException('This business cannot be claimed.');
    if ($b['owner_id'] !== null) throw new InvalidArgumentException('This business already has an owner. Contact us if you think this is wrong.');
    if (mb_strlen($note) < 20) throw new InvalidArgumentException('Please tell us a bit more (at least 20 characters) so we can verify you.');
    try {
        db()->prepare('INSERT INTO claims (business_id, user_id, note) VALUES (?,?,?)')->execute([$businessId, $userId, mb_substr($note, 0, 2000)]);
    } catch (PDOException $e) {
        if ($e->errorInfo[1] === 1062) throw new InvalidArgumentException('You have already sent a claim for this business.');
        throw $e;
    }
    return (int)db()->lastInsertId();
}

function claim_for_user(int $businessId, int $userId): ?array
{
    $q = db()->prepare('SELECT * FROM claims WHERE business_id = ? AND user_id = ?');
    $q->execute([$businessId, $userId]);
    return $q->fetch() ?: null;
}
