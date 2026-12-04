<?php

namespace App\Services;

use Illuminate\Database\Capsule\Manager as Capsule;

final class SiteSettings
{
    public const MAX_UPLOAD_LIMIT_MB = 256;

    /**
     * @return array{photo: int, video: int}
     */
    public static function uploadLimits(): array
    {
        $settings = Capsule::connection()->table('site_settings')
            ->whereIn('setting_key', ['photo_upload_limit_mb', 'video_upload_limit_mb'])
            ->pluck('setting_value', 'setting_key');

        return [
            'photo' => (int) ($settings->get('photo_upload_limit_mb') ?? 32),
            'video' => (int) ($settings->get('video_upload_limit_mb') ?? self::MAX_UPLOAD_LIMIT_MB),
        ];
    }

    public static function saveUploadLimits(int $photoLimit, int $videoLimit): void
    {
        Capsule::connection()->transaction(static function () use ($photoLimit, $videoLimit): void {
            Capsule::connection()->table('site_settings')->updateOrInsert(
                ['setting_key' => 'photo_upload_limit_mb'],
                ['setting_value' => (string) $photoLimit]
            );
            Capsule::connection()->table('site_settings')->updateOrInsert(
                ['setting_key' => 'video_upload_limit_mb'],
                ['setting_value' => (string) $videoLimit]
            );
        });
    }
}
