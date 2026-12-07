<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A church's official stamp in a pilgrim's passport: every required badge there collected. */
class ChurchStamp extends Model
{
    protected $table = 'church_stamps';

    public $timestamps = false;

    protected $fillable = ['user_id', 'church_id', 'stamped_at', 'seen_at'];

    protected function casts(): array
    {
        return ['stamped_at' => 'datetime', 'seen_at' => 'datetime'];
    }

    public function church(): BelongsTo
    {
        return $this->belongsTo(Church::class);
    }
}
