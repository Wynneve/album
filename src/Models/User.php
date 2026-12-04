<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $callsign
 * @property string $password_hash
 * @property string|null $name
 * @property bool $admin
 * @property-read \Illuminate\Database\Eloquent\Collection<int, Photo> $photos
 * @property-read \Illuminate\Database\Eloquent\Collection<int, Album> $albums
 * @property-read \Illuminate\Database\Eloquent\Collection<int, Caption> $captions
 */
class User extends Model
{
    protected $fillable = ['callsign', 'password_hash', 'name', 'created_at', 'updated_at'];
    protected $casts = ['admin' => 'boolean', 'created_at' => 'date', 'updated_at' => 'date'];

    public function photos(): HasMany
    {
        return $this->hasMany(Photo::class, 'uploader_id');
    }

    public function albums(): HasMany
    {
        return $this->hasMany(Album::class, 'author_id');
    }

    public function captions(): HasMany
    {
        return $this->hasMany(Caption::class, 'writer_id');
    }
}