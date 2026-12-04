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
$isAdmin = !empty($USER) && (bool) $USER->admin;
if(!$photo || (!$isAdmin && !$photo->is_public && (int) $photo->uploader_id !== $userId)) {
    http_response_code(404);
    exit;
}

$path = PhotoStorage::path((string) $photo->file);
if($path === null || !is_file($path)) {
    http_response_code(404);
    exit;
}

$size = filesize($path);
$mediaInfo = PhotoStorage::mediaInfo($path);
if($size === false || $size < 1 || $mediaInfo === null) {
    http_response_code(404);
    exit;
}

$start = 0;
$end = $size - 1;
$status = 200;
$range = $_SERVER['HTTP_RANGE'] ?? null;
if(is_string($range) && $range !== '') {
    if(preg_match('/\Abytes=(\d*)-(\d*)\z/', trim($range), $matches) !== 1
        || ($matches[1] === '' && $matches[2] === '')) {
        http_response_code(416);
        header('Content-Range: bytes */' . $size);
        header('Content-Length: 0');
        exit;
    }

    if($matches[1] === '') {
        $suffixLength = filter_var($matches[2], FILTER_VALIDATE_INT);
        if($suffixLength === false || $suffixLength < 1) {
            http_response_code(416);
            header('Content-Range: bytes */' . $size);
            header('Content-Length: 0');
            exit;
        }
        $start = max(0, $size - $suffixLength);
    } else {
        $startValue = filter_var($matches[1], FILTER_VALIDATE_INT);
        $endValue = $matches[2] === '' ? $size - 1 : filter_var($matches[2], FILTER_VALIDATE_INT);
        if($startValue === false || $endValue === false || $startValue >= $size || $endValue < $startValue) {
            http_response_code(416);
            header('Content-Range: bytes */' . $size);
            header('Content-Length: 0');
            exit;
        }
        $start = $startValue;
        $end = min($endValue, $size - 1);
    }
    $status = 206;
}

$handle = fopen($path, 'rb');
if($handle === false || fseek($handle, $start) !== 0) {
    if(is_resource($handle)) {
        fclose($handle);
    }
    http_response_code(500);
    exit;
}

http_response_code($status);
header('Content-Type: ' . $mediaInfo['mime']);
header('Content-Length: ' . ($end - $start + 1));
header('Accept-Ranges: bytes');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
if($status === 206) {
    header('Content-Range: bytes ' . $start . '-' . $end . '/' . $size);
}

if($_SERVER['REQUEST_METHOD'] !== 'HEAD') {
    $remaining = $end - $start + 1;
    while($remaining > 0 && !connection_aborted()) {
        $chunk = fread($handle, min(8192, $remaining));
        if($chunk === false || $chunk === '') {
            error_log('Photo file delivery failed while reading a stored media file.');
            break;
        }
        echo $chunk;
        $remaining -= strlen($chunk);
    }
}
fclose($handle);
exit;
