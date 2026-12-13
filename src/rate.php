<?php
/**
 * Hourly per-visitor limits for one $scope (e.g. 'ask', 'suggest'). Only salted hashes are stored.
 * Records the hit when allowed.
 */
function rate_ok(string $scope, string $sessionKey, string $ip, int $perSession, int $perIp): bool
{
    $db = db();
    $db->exec('DELETE FROM assistant_hits WHERE created_at < NOW() - INTERVAL 1 DAY');
    $s = hash('sha256', APP_SECRET . "|$scope|s|" . $sessionKey);
    $i = hash('sha256', APP_SECRET . "|$scope|i|" . $ip);
    $q = $db->prepare('SELECT COUNT(*) FROM assistant_hits WHERE key_hash = ? AND created_at > NOW() - INTERVAL 1 HOUR');
    foreach ([[$s, $perSession], [$i, $perIp]] as [$key, $limit]) {
        $q->execute([$key]);
        if ((int)$q->fetchColumn() >= $limit) return false;
    }
    $db->prepare('INSERT INTO assistant_hits (key_hash) VALUES (?), (?)')->execute([$s, $i]);
    return true;
}
