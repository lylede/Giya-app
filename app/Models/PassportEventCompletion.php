<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A pilgrim who finished a passport event. */
class PassportEventCompletion extends Model
{
    protected $table = 'passport_event_completions';

    public $timestamps = false;

    protected $fillable = ['user_id', 'event_id', 'completed_at', 'seen_at'];

    protected function casts(): array
    {
        return ['completed_at' => 'datetime', 'seen_at' => 'datetime'];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(PassportEvent::class, 'event_id');
    }
}
