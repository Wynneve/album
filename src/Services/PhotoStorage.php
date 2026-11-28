<?php

namespace App\Services;

use App\Models\Photo;
use RuntimeException;

final class PhotoStorage
{
    /**
     * @return array{mime: string, is_video: bool, width: int|null, height: int|null}|null
     */
    public static function mediaInfo(string $path): ?array
    {
        $imageInfo = @getimagesize($path);
        $imageMimeTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
        if(is_array($imageInfo) && in_array($imageInfo['mime'] ?? '', $imageMimeTypes, true)) {
            return [
                'mime' => $imageInfo['mime'],
                'is_video' => false,
                'width' => (int) $imageInfo[0],
                'height' => (int) $imageInfo[1],
            ];
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($path);
        if(!is_string($mime) || !in_array($mime, ['video/mp4', 'video/webm', 'video/ogg'], true)) {
            return null;
        }

        return [
            'mime' => $mime,
            'is_video' => true,
            'width' => null,
            'height' => null,
        ];
    }

    public static function directory(): string
    {
        return dirname(__DIR__, 2)
            . DIRECTORY_SEPARATOR . 'public'
            . DIRECTORY_SEPARATOR . 'uploads';
    }

    public static function url(int $photoId): string
    {
        return '/api/photo-file.php?id=' . $photoId;
    }

    public static function path(string $file): ?string
    {
        $normalized = ltrim(str_replace('\\', '/', $file), '/');
        $filename = basename($normalized);
        if($normalized !== $filename && $normalized !== 'uploads/' . $filename) {
            return null;
        }
        if(preg_match('/\A[a-z0-9][a-z0-9._-]{0,199}\z/i', $filename) !== 1) {
            return null;
        }

        return self::directory() . DIRECTORY_SEPARATOR . $filename;
    }

    public static function deleteIfUnreferenced(string $file): void
    {
        $path = self::path($file);
        if($path === null) {
            throw new RuntimeException('Photo file path is invalid or outside the uploads directory.');
        }

        $normalized = ltrim(str_replace('\\', '/', $file), '/');
        $filename = basename($normalized);
        if(Photo::whereIn('file', [$filename, 'uploads/' . $filename])->exists()) {
            return;
        }

        if(is_file($path) && !unlink($path)) {
            throw new RuntimeException('Unable to delete stored photo file.');
        }
    }
}
