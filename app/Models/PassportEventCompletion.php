<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A pilgrim who finished a passport event: Pending (photos to review), Approved or Rejected. */
class PassportEventCompletion extends Model
{
    protected $table = 'passport_event_completions';

    public $timestamps = false;

    protected $fillable = ['user_id', 'event_id', 'status', 'completed_at', 'seen_at', 'reviewed_at', 'reviewed_by', 'review_note'];

    protected function casts(): array
    {
        return ['completed_at' => 'datetime', 'seen_at' => 'datetime', 'reviewed_at' => 'datetime'];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(PassportEvent::class, 'event_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Approved: the stamps are given. Pending waits for an administrator. */
    public function scopeApproved(\Illuminate\Database\Eloquent\Builder $q): \Illuminate\Database\Eloquent\Builder
    {
        return $q->where('status', 'Approved');
    }

    public function isApproved(): bool
    {
        return ($this->status ?? 'Approved') === 'Approved';
    }
}
