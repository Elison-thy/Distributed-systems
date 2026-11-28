<?php
/* ============================================================
   AVATAR UPLOAD HELPER
   ============================================================ */

function handleAvatarUpload(array $file, string $prefix, int $userID): array
{
    if (!isset($file) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'path' => null, 'error' => null];
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'path' => null,
                'error' => 'Upload failed (code ' . $file['error'] . ').'];
    }
    if ($file['size'] > 2 * 1024 * 1024) {
        return ['ok' => false, 'path' => null,
                'error' => 'Image too large (max 2 MB).'];
    }

    $info = @getimagesize($file['tmp_name']);
    if ($info === false) {
        return ['ok' => false, 'path' => null,
                'error' => 'File is not a valid image.'];
    }

    $allowedMime = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
        'image/gif'  => 'gif',
    ];
    if (!isset($allowedMime[$info['mime']])) {
        return ['ok' => false, 'path' => null,
                'error' => 'Only JPG, PNG, WEBP, or GIF allowed.'];
    }
    $ext = $allowedMime[$info['mime']];

    $filename = sprintf('%s_%d_%s.%s',
        $prefix, $userID, bin2hex(random_bytes(4)), $ext);

    $targetDir = __DIR__ . '/../uploads/avatars/';
    if (!is_dir($targetDir)) @mkdir($targetDir, 0775, true);

    $targetPath = $targetDir . $filename;
    if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
        return ['ok' => false, 'path' => null,
                'error' => 'Could not save the uploaded file.'];
    }

    return ['ok' => true, 'path' => 'uploads/avatars/' . $filename, 'error' => null];
}

function deleteAvatarFile(?string $relativePath): void
{
    if (!$relativePath) return;
    $full = __DIR__ . '/../' . $relativePath;
    if (is_file($full)) @unlink($full);
}