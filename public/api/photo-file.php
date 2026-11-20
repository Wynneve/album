<?php
require dirname(__DIR__, 2) . '/src/bootstrap.php';

use App\Models\Photo;
use App\Services\PhotoStorage;

global $USER;

$photoIdValue = $_GET['id'] ?? null;
$photoId = is_string($photoIdValue) || is_int($photoIdValue)
    ? filter_var($photoIdValue, FILTER_VALIDATE_INT)
    : false;
if($photoId === false || $photoId < 1) {
    http_response_code(404);
    exit;
}

$photo = Photo::find($photoId);
$userId = empty($USER) ? 0 : (int) $USER->id;
if(!$photo || (!$photo->is_public && (int) $photo->uploader_id !== $userId)) {
    http_response_code(404);
    exit;
}

$path = PhotoStorage::path((string) $photo->file);
if($path === null || !is_file($path)) {
    http_response_code(404);
    exit;
}

$size = filesize($path);
if($size === false) {
    http_response_code(404);
    exit;
}

$imageInfo = @getimagesize($path);
$mime = is_array($imageInfo) ? ($imageInfo['mime'] ?? '') : '';
if(!in_array($mime, ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true)) {
    http_response_code(404);
    exit;
}

header('Content-Type: ' . $mime);
header('Content-Length: ' . $size);
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
readfile($path);
exit;
