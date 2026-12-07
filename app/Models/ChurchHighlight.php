<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Something worth seeing at a church: an old image, a relic, a painted
 * ceiling, a bell. Shown as "What to see" on the church page and used by
 * the "Find the highlight" visit quest.
 */
class ChurchHighlight extends Model
{
    protected $fillable = ['church_id', 'title', 'description', 'where_to_look', 'image_url', 'sort_order'];

    public function church(): BelongsTo
    {
        return $this->belongsTo(Church::class);
    }

    /** The photo to show: its own, else the church's. */
    public function photo(): string
    {
        if ($this->image_url) {
            return str_starts_with($this->image_url, 'http') ? $this->image_url : asset(ltrim($this->image_url, '/'));
        }

        return $this->church ? $this->church->imagePath() : asset('images/churches/placeholder.svg');
    }
}
