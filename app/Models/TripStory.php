<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A pilgrim's story of a finished trip; public once an admin approves it. */
class TripStory extends Model
{
    protected $table = 'trip_stories';

    protected $fillable = ['user_id', 'itinerary_id', 'title', 'body', 'status'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function itinerary(): BelongsTo
    {
        return $this->belongsTo(Itinerary::class);
    }
}
