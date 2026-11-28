<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $file
 * @property int $uploader_id
 * @property string $hash
 * @property bool $is_public
 * @property bool $is_document
 * @property bool $is_video
 * @property string $content
 * @property-read User|null $uploader
 * @property-read \Illuminate\Database\Eloquent\Collection<int, Caption> $captions
 * @property-read \Illuminate\Database\Eloquent\Collection<int, Album> $albums
 */
class Photo extends Model
{
    public $timestamps = false;

    protected $fillable = ['file', 'uploader_id', 'hash', 'is_public', 'is_document', 'is_video', 'content'];
    protected $casts = ['is_public' => 'boolean', 'is_document' => 'boolean', 'is_video' => 'boolean'];

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploader_id');
    }

    public function captions(): HasMany
    {
        return $this->hasMany(Caption::class);
    }

    public function albums(): BelongsToMany
    {
        return $this->belongsToMany(Album::class, 'albums_photos', 'photo_id', 'album_id')
            ->withPivot('author');
    }
}
