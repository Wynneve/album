<?php

namespace App\Services;

use App\Models\Photo;
use InvalidArgumentException;
use RuntimeException;

final class PhotoStorage
{
    private const THUMBNAIL_DIMENSIONS = [
        'small' => 200,
        'medium' => 400,
    ];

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

    public static function thumbnailUrl(int $photoId, string $size): string
    {
        if(!isset(self::THUMBNAIL_DIMENSIONS[$size])) {
            throw new InvalidArgumentException('Unsupported photo thumbnail size.');
        }

        return '/api/photo-thumbnail.php?id=' . $photoId . '&size=' . $size;
    }

    public static function ensureThumbnails(string $file): void
    {
        foreach(array_keys(self::THUMBNAIL_DIMENSIONS) as $size) {
            self::ensureThumbnail($file, $size);
        }
    }

    public static function ensureThumbnail(string $file, string $size): string
    {
        if(!isset(self::THUMBNAIL_DIMENSIONS[$size])) {
            throw new InvalidArgumentException('Unsupported photo thumbnail size.');
        }

        $sourcePath = self::path($file);
        $thumbnailPath = self::thumbnailPath($file, $size);
        if($sourcePath === null || $thumbnailPath === null || !is_file($sourcePath)) {
            throw new RuntimeException('Photo thumbnail source file is missing or invalid.');
        }

        $mediaInfo = self::mediaInfo($sourcePath);
        if($mediaInfo === null || $mediaInfo['is_video']) {
            throw new RuntimeException('Photo thumbnail source is not a supported image.');
        }
        if($mediaInfo['width'] * $mediaInfo['height'] > 50000000) {
            throw new RuntimeException('Photo thumbnail source exceeds the pixel limit.');
        }
        if(self::isValidThumbnail($thumbnailPath, $mediaInfo['mime'])) {
            return $thumbnailPath;
        }
        if(is_file($thumbnailPath) && !@unlink($thumbnailPath)) {
            throw new RuntimeException('Unable to replace an invalid photo thumbnail.');
        }

        $directory = dirname($thumbnailPath);
        if(!is_dir($directory) || !is_writable($directory)) {
            throw new RuntimeException('Photo upload directory is not writable.');
        }

        $sourceImage = self::loadImage($sourcePath, $mediaInfo['mime']);
        $thumbnailImage = false;
        $temporaryPath = null;
        try {
            $scale = min(
                1,
                self::THUMBNAIL_DIMENSIONS[$size] / $mediaInfo['width'],
                self::THUMBNAIL_DIMENSIONS[$size] / $mediaInfo['height']
            );
            $width = max(1, (int) round($mediaInfo['width'] * $scale));
            $height = max(1, (int) round($mediaInfo['height'] * $scale));
            $thumbnailImage = @imagecreatetruecolor($width, $height);
            if($thumbnailImage === false) {
                throw new RuntimeException('Unable to allocate photo thumbnail image.');
            }

            imagealphablending($thumbnailImage, false);
            imagesavealpha($thumbnailImage, true);
            $transparent = imagecolorallocatealpha($thumbnailImage, 0, 0, 0, 127);
            imagefill($thumbnailImage, 0, 0, $transparent);
            if(!@imagecopyresampled(
                $thumbnailImage,
                $sourceImage,
                0,
                0,
                0,
                0,
                $width,
                $height,
                $mediaInfo['width'],
                $mediaInfo['height']
            )) {
                throw new RuntimeException('Unable to resize photo thumbnail.');
            }

            if($mediaInfo['mime'] === 'image/jpeg') {
                $thumbnailImage = self::applyExifOrientation($thumbnailImage, $sourcePath);
            }

            $temporaryPath = tempnam($directory, '.thumbnail-');
            if($temporaryPath === false) {
                throw new RuntimeException('Unable to create a temporary photo thumbnail.');
            }
            if(!self::saveImage($thumbnailImage, $temporaryPath, $mediaInfo['mime'])) {
                throw new RuntimeException('Unable to save photo thumbnail.');
            }
            if(!@rename($temporaryPath, $thumbnailPath)) {
                if(self::isValidThumbnail($thumbnailPath, $mediaInfo['mime'])) {
                    return $thumbnailPath;
                }
                throw new RuntimeException('Unable to publish photo thumbnail.');
            }
            $temporaryPath = null;

            return $thumbnailPath;
        } finally {
            if($thumbnailImage instanceof \GdImage) {
                imagedestroy($thumbnailImage);
            }
            imagedestroy($sourceImage);
            if($temporaryPath !== null && is_file($temporaryPath)) {
                unlink($temporaryPath);
            }
        }
    }

    public static function thumbnailPath(string $file, string $size): ?string
    {
        if(!isset(self::THUMBNAIL_DIMENSIONS[$size])) {
            return null;
        }

        $sourcePath = self::path($file);
        if($sourcePath === null) {
            return null;
        }
        $extension = pathinfo($sourcePath, PATHINFO_EXTENSION);
        if($extension === '') {
            return null;
        }

        $filenameWithoutExtension = substr($sourcePath, 0, -(strlen($extension) + 1));
        return $filenameWithoutExtension . '.thumb.' . $size . '.' . $extension;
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

        foreach(array_keys(self::THUMBNAIL_DIMENSIONS) as $size) {
            $thumbnailPath = self::thumbnailPath($filename, $size);
            if($thumbnailPath !== null && is_file($thumbnailPath) && !unlink($thumbnailPath)) {
                throw new RuntimeException('Unable to delete stored photo thumbnail.');
            }
        }
        if(is_file($path) && !unlink($path)) {
            throw new RuntimeException('Unable to delete stored photo file.');
        }
    }

    private static function isValidThumbnail(string $path, string $mime): bool
    {
        if(!is_file($path)) {
            return false;
        }
        $size = @filesize($path);
        if($size === false || $size < 1) {
            return false;
        }

        $imageInfo = @getimagesize($path);
        return \is_array($imageInfo) && ($imageInfo['mime'] ?? null) === $mime;
    }

    private static function loadImage(string $path, string $mime): \GdImage
    {
        $image = match($mime) {
            'image/jpeg' => @imagecreatefromjpeg($path),
            'image/png' => @imagecreatefrompng($path),
            'image/gif' => @imagecreatefromgif($path),
            'image/webp' => @imagecreatefromwebp($path),
            default => false,
        };
        if(!($image instanceof \GdImage)) {
            throw new RuntimeException('Unable to decode photo thumbnail source.');
        }

        return $image;
    }

    private static function saveImage(\GdImage $image, string $path, string $mime): bool
    {
        return match($mime) {
            'image/jpeg' => @imagejpeg($image, $path, 82),
            'image/png' => @imagepng($image, $path, 6),
            'image/gif' => @imagegif($image, $path),
            'image/webp' => @imagewebp($image, $path, 82),
            default => false,
        };
    }

    private static function applyExifOrientation(\GdImage $image, string $path): \GdImage
    {
        $exif = function_exists('exif_read_data') ? @exif_read_data($path) : false;
        $orientation = \is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;

        switch($orientation) {
            case 2:
                self::flipImage($image, IMG_FLIP_HORIZONTAL);
                break;
            case 3:
                $image = self::rotateImage($image, 180);
                break;
            case 4:
                self::flipImage($image, IMG_FLIP_VERTICAL);
                break;
            case 5:
                $image = self::rotateImage($image, -90);
                self::flipImage($image, IMG_FLIP_HORIZONTAL);
                break;
            case 6:
                $image = self::rotateImage($image, -90);
                break;
            case 7:
                $image = self::rotateImage($image, 90);
                self::flipImage($image, IMG_FLIP_HORIZONTAL);
                break;
            case 8:
                $image = self::rotateImage($image, 90);
                break;
        }

        return $image;
    }

    private static function rotateImage(\GdImage $image, int $angle): \GdImage
    {
        $transparent = imagecolorallocatealpha($image, 0, 0, 0, 127);
        $rotated = @imagerotate($image, $angle, $transparent);
        if(!($rotated instanceof \GdImage)) {
            throw new RuntimeException('Unable to orient photo thumbnail.');
        }

        imagedestroy($image);
        return $rotated;
    }

    private static function flipImage(\GdImage $image, int $mode): void
    {
        if(!imageflip($image, $mode)) {
            throw new RuntimeException('Unable to orient photo thumbnail.');
        }
    }
}
