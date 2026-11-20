<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Photo extends Model
{
    public $timestamps = false;

    protected $fillable = ['file', 'uploader_id', 'hash', 'is_public'];
    protected $casts = ['is_public' => 'boolean'];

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
