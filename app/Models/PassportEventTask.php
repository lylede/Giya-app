<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One step of a passport event ("Find the bell tower", "Selfie with the priest"). */
class PassportEventTask extends Model
{
    protected $table = 'passport_event_tasks';

    public $timestamps = false;

    protected $fillable = ['event_id', 'title', 'description', 'needs_photo', 'icon', 'sort_order'];

    protected function casts(): array
    {
        return ['needs_photo' => 'boolean', 'sort_order' => 'integer'];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(PassportEvent::class, 'event_id');
    }

    /** Its key in passport_badges. */
    public function key(): string
    {
        return 'e'.$this->id;
    }

    /** The drawn icon: the one picked, or the default (camera for a photo, otherwise a star). */
    public function art(): string
    {
        return \App\Support\QuestArt::pick($this->icon, (bool) $this->needs_photo, 'star');
    }
}
