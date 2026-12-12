<?php
function admin_queue(): array
{
    return [
        'businesses' => db()->query("SELECT b.*, u.name AS user_name, u.email AS user_email FROM businesses b
            LEFT JOIN users u ON u.id = b.owner_id WHERE b.status = 'pending' ORDER BY b.created_at")->fetchAll(),
        'claims' => db()->query("SELECT c.*, b.name AS business_name, u.name AS user_name, u.email AS user_email
            FROM claims c JOIN businesses b ON b.id = c.business_id JOIN users u ON u.id = c.user_id
            WHERE c.status = 'pending' ORDER BY c.created_at")->fetchAll(),
        'notices' => db()->query("SELECT n.*, u.name AS user_name, u.email AS user_email FROM notices n
            JOIN users u ON u.id = n.user_id WHERE n.status = 'pending' ORDER BY n.created_at")->fetchAll(),
        'jobs' => db()->query("SELECT j.*, u.name AS user_name, u.email AS user_email FROM jobs j
            JOIN users u ON u.id = j.user_id WHERE j.status = 'pending' ORDER BY j.created_at")->fetchAll(),
    ];
}

/** Admin-entered listing: published straight away, phone optional, no proof photo. */
function listing_admin_create(array $data): int
{
    $phone = trim((string)($data['phone'] ?? ''));
    $keys = ['name', 'category', 'area', 'address', 'hours', 'description'];
    if ($phone !== '') $keys[] = 'phone';
    $c = listing_clean($data, $keys) + ['phone' => null];
    $norm = normalize_phone($c['phone']);
    if ($norm && listing_find_by_phone($norm)) throw new InvalidArgumentException(t('This phone number is already listed.'));
    $same = db()->prepare("SELECT 1 FROM businesses WHERE name = ? AND area = ? AND status <> 'rejected'");
    $same->execute([$c['name'], $c['area']]);
    if ($same->fetch()) throw new InvalidArgumentException(t('A business with this name is already listed in this area.'));
    db()->prepare("INSERT INTO businesses (name, category, area, phone, phone_norm, address, hours, description, source, status)
        VALUES (?,?,?,?,?,?,?,?, 'admin', 'approved')")
        ->execute([$c['name'], $c['category'], $c['area'], $c['phone'], $norm, $c['address'], $c['hours'], $c['description']]);
    return (int)db()->lastInsertId();
}

/** Category from a key ("pharmacy") or its label ("Pharmacies"), any case. */
function category_from_text(string $text): string
{
    $t = mb_strtolower(trim($text));
    foreach (CATEGORIES as $key => $label) {
        if ($t === $key || $t === mb_strtolower($label)) return $key;
    }
    return $t;
}

/**
 * Imports a UTF-8 CSV with header name,category,area,phone[,address,hours,description].
 * Returns ['added' => int, 'skipped' => [['line' => int, 'reason' => string], ...]]. Safe to re-upload.
 */
function listings_import_csv(string $path, int $maxRows = 2000): array
{
    $fh = fopen($path, 'r');
    if (!$fh) throw new InvalidArgumentException(t('Could not read the file.'));
    $header = fgetcsv($fh);
    if (!$header) throw new InvalidArgumentException(t('The file is empty.'));
    $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string)$header[0]);
    $header = array_map(function ($h) { return strtolower(trim((string)$h)); }, $header);
    foreach (['name', 'category', 'area', 'phone'] as $col) {
        if (!in_array($col, $header, true)) throw new InvalidArgumentException(t('The first row must include the column "{col}". Download the template.', ['col' => $col]));
    }
    $added = 0;
    $skipped = [];
    $line = 1;
    while (($cells = fgetcsv($fh)) !== false) {
        $line++;
        if ($cells === [null]) continue; // blank line
        if ($line - 1 > $maxRows) {
            $skipped[] = ['line' => $line, 'reason' => t('Only the first {n} rows are imported at a time.', ['n' => $maxRows])];
            break;
        }
        $row = array_combine($header, array_pad(array_slice($cells, 0, count($header)), count($header), ''));
        $row['category'] = category_from_text((string)$row['category']);
        try {
            listing_admin_create($row);
            $added++;
        } catch (InvalidArgumentException $e) {
            $skipped[] = ['line' => $line, 'reason' => $e->getMessage()];
        }
    }
    fclose($fh);
    return ['added' => $added, 'skipped' => $skipped];
}
