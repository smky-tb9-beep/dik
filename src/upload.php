<?php
/** Validates an uploaded proof photo and moves it into $dir (PROOF_DIR is not web-served). Returns the stored filename. */
function store_proof_photo(array $file, string $dir = PROOF_DIR): string
{
    if (in_array($file['error'] ?? null, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
        throw new InvalidArgumentException(t('Photo is too large (max 5 MB).'));
    }
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || empty($file['tmp_name'])) {
        throw new FieldException('proof', t('Please attach a photo of your shop front or signboard.'));
    }
    if ($file['size'] > 5 * 1024 * 1024) throw new InvalidArgumentException(t('Photo is too large (max 5 MB).'));
    $types = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    if (!isset($types[$mime]) || @getimagesize($file['tmp_name']) === false) {
        throw new InvalidArgumentException(t('The photo must be a JPG, PNG or WebP image.'));
    }
    if (!is_dir($dir)) mkdir($dir, 0775, true);
    $name = bin2hex(random_bytes(16)) . '.' . $types[$mime];
    // shortcut: tests can't produce real HTTP uploads, so test mode uses rename(); production always uses move_uploaded_file().
    $ok = UPLOAD_TEST_MODE ? rename($file['tmp_name'], "$dir/$name") : move_uploaded_file($file['tmp_name'], "$dir/$name");
    if (!$ok) throw new RuntimeException('Could not save the photo.');
    return $name;
}

/** Phone photos carry the place they were taken. Drops that and every other hidden note from a picture, keeping only its rotation. */
function photo_strip(string $file): void
{
    $in = (string)file_get_contents($file);
    if (strncmp($in, "\xFF\xD8", 2) === 0) $out = jpeg_strip($in);
    elseif (strncmp($in, "\x89PNG", 4) === 0) {
        $out = substr($in, 0, 8);
        for ($i = 8; $i + 12 <= strlen($in); $i += $len + 12) {
            $len = unpack('N', $in, $i)[1];
            $type = substr($in, $i + 4, 4);
            if (!in_array($type, ['eXIf', 'tEXt', 'zTXt', 'iTXt', 'tIME'], true)) $out .= substr($in, $i, $len + 12);
            if ($type === 'IEND') break;
        }
    } else { // WebP: RIFF header, then chunks padded to an even length
        $body = '';
        for ($i = 12; $i + 8 <= strlen($in); $i += 8 + $len + $len % 2) {
            $type = substr($in, $i, 4);
            $len = unpack('V', $in, $i + 4)[1];
            $chunk = substr($in, $i, 8 + $len + $len % 2);
            if ($type === 'VP8X') $chunk[8] = chr(ord($chunk[8]) & ~0x0C); // no longer has EXIF or XMP
            if ($type !== 'EXIF' && $type !== 'XMP ') $body .= $chunk;
        }
        $out = 'RIFF' . pack('V', strlen($body) + 4) . 'WEBP' . $body;
    }
    if (file_put_contents($file, $out) !== strlen($out) || @getimagesize($file) === false) throw new InvalidArgumentException(t('This picture could not be used. Try another one.'));
}

function jpeg_strip(string $in): string
{
    $out = "\xFF\xD8";
    $turn = 1;
    $n = strlen($in);
    for ($i = 2; $i + 4 <= $n;) {
        if ($in[$i] !== "\xFF") return ''; // damaged: the caller refuses it
        $m = ord($in[$i + 1]);
        if ($m === 0xFF) { $i++; continue; } // padding
        if ($m === 0xD9) break;
        $len = unpack('n', $in, $i + 2)[1] + 2;
        $seg = substr($in, $i, $len);
        $i += $len;
        if ($m === 0xE1 && substr($seg, 4, 6) === "Exif\0\0") $turn = exif_turn(substr($seg, 10)) ?: $turn;
        if (!in_array($m, [0xE1, 0xED, 0xFE], true) && substr($seg, 4, 4) !== "MPF\0") $out .= $seg; // APP1 (EXIF, XMP), APP13 (IPTC), comments and the index of extra pictures stay out
        if ($m !== 0xDA) continue;
        for ($from = $i; ($i = strpos($in, "\xFF", $i)) !== false; $i += 2) { // picture data runs to the next real marker
            $b = ord($in[$i + 1] ?? "\xD9");
            if ($b !== 0 && $b !== 0xFF && ($b < 0xD0 || $b > 0xD7)) break;
            if ($b === 0xFF) $i--;
        }
        if ($i === false) $i = $n;
        $out .= substr($in, $from, $i - $from);
    }
    $exif = $turn > 1 ? "\xFF\xE1" . pack('n', 34) . "Exif\0\0MM\0*\0\0\0\x08\0\x01\x01\x12\0\x03\0\0\0\x01\0" . chr($turn) . "\0\0\0\0\0\0" : '';
    return substr($out, 0, 2) . $exif . substr($out, 2) . "\xFF\xD9"; // anything after the end mark, such as a second picture, is dropped
}

/** Rotation (1-8) from the EXIF part of a JPEG, or 0. */
function exif_turn(string $tiff): int
{
    if (strlen($tiff) < 10) return 0;
    [$s, $l] = strncmp($tiff, 'II', 2) === 0 ? ['v', 'V'] : ['n', 'N'];
    $at = unpack($l, $tiff, 4)[1];
    if ($at + 2 > strlen($tiff)) return 0;
    $count = unpack($s, $tiff, $at)[1];
    for ($i = 0, $p = $at + 2; $i < $count && $p + 12 <= strlen($tiff); $i++, $p += 12) {
        if (unpack($s, $tiff, $p)[1] !== 0x0112) continue;
        $v = unpack($s, $tiff, $p + 8)[1];
        return $v >= 1 && $v <= 8 ? $v : 0;
    }
    return 0;
}

/** Stored proof names are 32 hex chars + image extension; anything else (e.g. ../) is refused. */
function proof_name_ok(string $name): bool
{
    return (bool)preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/', $name);
}

/* ---- Up to three pictures on a job or a notice ---- */
const POST_MAX_PHOTOS = 3;

/** The files of <input name="photos[]" multiple>, one array each; empty inputs are left out. */
function photo_files(array $in): array
{
    $out = [];
    foreach ((array)($in['error'] ?? []) as $i => $err) {
        if ($err !== UPLOAD_ERR_NO_FILE) $out[] = ['error' => $err, 'tmp_name' => ((array)$in['tmp_name'])[$i], 'size' => ((array)$in['size'])[$i]];
    }
    return $out;
}

/** [saved pictures that stay, new files]. Pictures named in $d ("drop_<name>" on the website, "drop" as a comma list from the app) go. */
function photos_plan(array $had, array $d, array $files): array
{
    $drop = explode(',', (string)($d['drop'] ?? ''));
    $keep = array_values(array_filter($had, function ($f) use ($d, $drop) { return empty($d['drop_' . substr($f, 0, 32)]) && !in_array($f, $drop, true); }));
    $new = photo_files($files);
    if (count($keep) + count($new) > POST_MAX_PHOTOS) throw new FieldException('photos', t('Add at most {n} pictures.', ['n' => POST_MAX_PHOTOS]));
    return [$keep, $new];
}

/**
 * Writes the new pictures and returns all names to save. $copy: a repeated post gets its own copies, so removing one never
 * empties the other. $made collects what was written, for the caller to delete when saving fails.
 */
function photos_store(array $keep, array $new, bool $copy, array &$made): array
{
    $photos = $copy ? [] : $keep;
    foreach ($copy ? $keep : [] as $k) {
        $name = bin2hex(random_bytes(16)) . strrchr($k, '.');
        if (!is_file(PHOTO_DIR . "/$k") || !copy(PHOTO_DIR . "/$k", PHOTO_DIR . "/$name")) continue;
        $photos[] = $made[] = $name;
    }
    foreach ($new as $file) {
        try {
            $photos[] = $made[] = $name = store_proof_photo($file, PHOTO_DIR);
            photo_strip(PHOTO_DIR . "/$name");
        } catch (InvalidArgumentException $e) {
            throw new FieldException('photos', $e->getMessage());
        }
    }
    return $photos;
}

function photos_drop(array $files): void
{
    foreach ($files as $f) if (proof_name_ok($f) && is_file(PHOTO_DIR . "/$f") && !unlink(PHOTO_DIR . "/$f")) error_log("could not remove picture $f");
}
