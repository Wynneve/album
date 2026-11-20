<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * @property int $id
 * @property string $topic
 * @property int $author_id
 * @property bool $is_public
 * @property string $hash
 * @property int|null $cover_id
 * @property-read User|null $author
 * @property-read Photo|null $cover
 * @property-read \Illuminate\Database\Eloquent\Collection<int, Photo> $photos
 */
class Album extends Model
{
    public $timestamps = false;

    protected $fillable = ['topic', 'author_id', 'is_public', 'hash', 'cover_id'];
    protected $casts = ['is_public' => 'boolean'];

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function photos(): BelongsToMany
    {
        return $this->belongsToMany(Photo::class, 'albums_photos', 'album_id', 'photo_id')
            ->withPivot('author');
    }

    public function cover(): BelongsTo
    {
        return $this->belongsTo(Photo::class, 'cover_id');
    }
}
