<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class User extends Model
{
    protected $fillable = ['callsign', 'password_hash', 'name', 'created_at', 'updated_at'];
    protected $casts = ['created_at' => 'date', 'updated_at' => 'date'];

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