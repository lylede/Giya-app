<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One visit quest a pilgrim finished at one stop of a pilgrimage. */
class QuestCompletion extends Model
{
    public $timestamps = false;

    protected $fillable = ['user_id', 'itinerary_stop_id', 'church_id', 'quest', 'highlight_id', 'photo_url', 'note', 'completed_at'];

    protected function casts(): array
    {
        return ['completed_at' => 'datetime'];
    }

    public function stop(): BelongsTo
    {
        return $this->belongsTo(ItineraryStop::class, 'itinerary_stop_id');
    }

    public function church(): BelongsTo
    {
        return $this->belongsTo(Church::class);
    }

    public function photo(): ?string
    {
        if (! $this->photo_url) {
            return null;
        }

        return str_starts_with($this->photo_url, 'http') ? $this->photo_url : asset(ltrim($this->photo_url, '/'));
    }
}
