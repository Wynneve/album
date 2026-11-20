<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class User extends Model
{
    protected $fillable = ['callsign', 'password_hash', 'name', 'created_at', 'updated_at'];
    protected $casts = ['created_at' => 'date', 'updated_at' => 'date'];
}