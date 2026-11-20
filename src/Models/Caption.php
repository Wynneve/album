<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Caption extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'photo_id',
        'writer_id',
        'font',
        'size',
        'position_x',
        'position_y',
        'text',
    ];

    protected $casts = [
        'photo_id' => 'integer',
        'writer_id' => 'integer',
        'size' => 'integer',
        'position_x' => 'integer',
        'position_y' => 'integer',
    ];

    public function photo(): BelongsTo
    {
        return $this->belongsTo(Photo::class);
    }

    public function writer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'writer_id');
    }
}
