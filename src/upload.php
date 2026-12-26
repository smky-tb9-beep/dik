<?php
/** Validates an uploaded proof photo and moves it into $dir (PROOF_DIR is not web-served). Returns the stored filename. */
function store_proof_photo(array $file, string $dir = PROOF_DIR): string
{
    if (in_array($file['error'] ?? null, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
        throw new InvalidArgumentException(t('Photo is too large (max 5 MB).'));
    }
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || empty($file['tmp_name'])) {
        throw new InvalidArgumentException(t('Please attach a photo of your shop front or signboard.'));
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

/** Stored proof names are 32 hex chars + image extension; anything else (e.g. ../) is refused. */
function proof_name_ok(string $name): bool
{
    return (bool)preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/', $name);
}
