<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A badge an admin added to one church's passport page ("Photo with the Santo Niño"). */
class ChurchBadge extends Model
{
    protected $table = 'church_badges';

    protected $fillable = ['church_id', 'title', 'description', 'needs_photo', 'icon', 'is_required', 'sort_order'];

    protected function casts(): array
    {
        return ['needs_photo' => 'boolean', 'is_required' => 'boolean', 'sort_order' => 'integer'];
    }

    public function church(): BelongsTo
    {
        return $this->belongsTo(Church::class);
    }

    /** Its key in passport_badges. */
    public function key(): string
    {
        return 'b'.$this->id;
    }

    /** The drawn icon: the one picked, or the default (camera for a photo, otherwise a pennant). */
    public function art(): string
    {
        return \App\Support\QuestArt::pick($this->icon, (bool) $this->needs_photo, 'flag');
    }
}
