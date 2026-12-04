<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $photo_id
 * @property int $writer_id
 * @property int|null $sort
 * @property string|null $font
 * @property int|null $size
 * @property int|null $position_x Horizontal coordinate in source-image pixels
 * @property int|null $position_y Vertical coordinate in source-image pixels
 * @property string $text
 * @property-read Photo|null $photo
 * @property-read User|null $writer
 */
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
        'sort',
    ];

    protected $casts = [
        'photo_id' => 'integer',
        'writer_id' => 'integer',
        'sort' => 'integer',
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
