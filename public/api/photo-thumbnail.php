<?php
require dirname(__DIR__, 2) . '/src/bootstrap.php';

use App\Models\Photo;
use App\Services\PhotoStorage;

global $USER;

$photoIdValue = $_GET['id'] ?? null;
$photoId = is_string($photoIdValue) || is_int($photoIdValue)
    ? filter_var($photoIdValue, FILTER_VALIDATE_INT)
    : false;
$size = $_GET['size'] ?? null;
if($photoId === false || $photoId < 1
    || !is_string($size) || !in_array($size, ['small', 'medium'], true)) {
    http_response_code(404);
    exit;
}

$photo = Photo::find($photoId);
$userId = empty($USER) ? 0 : (int) $USER->id;
$isAdmin = !empty($USER) && (bool) $USER->admin;
if(!$photo || $photo->is_video
    || (!$isAdmin && !$photo->is_public && (int) $photo->uploader_id !== $userId)) {
    http_response_code(404);
    exit;
}

try {
    $path = PhotoStorage::ensureThumbnail((string) $photo->file, $size);
} catch(\RuntimeException $exception) {
    error_log('Photo thumbnail generation failed: ' . $exception->getMessage());
    http_response_code(500);
    exit;
}

$sizeBytes = filesize($path);
$mediaInfo = PhotoStorage::mediaInfo($path);
if($sizeBytes === false || $sizeBytes < 1 || $mediaInfo === null || $mediaInfo['is_video']) {
    http_response_code(404);
    exit;
}

$handle = fopen($path, 'rb');
if($handle === false) {
    http_response_code(500);
    exit;
}

header('Content-Type: ' . $mediaInfo['mime']);
header('Content-Length: ' . $sizeBytes);
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
if($_SERVER['REQUEST_METHOD'] !== 'HEAD') {
    while(!feof($handle) && !connection_aborted()) {
        $chunk = fread($handle, 8192);
        if($chunk === false || $chunk === '') {
            error_log('Photo thumbnail delivery failed while reading a stored thumbnail.');
            break;
        }
        echo $chunk;
    }
}
fclose($handle);
exit;
