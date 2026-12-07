<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ERD entity: Feedback. A pilgrim's comment about a church they visited. */
class Feedback extends Model
{
    protected $table = 'feedback';

    public $timestamps = false;

    protected $fillable = [
        'user_id', 'church_id', 'visit_history_id', 'comment', 'status', 'created_at', 'photo_url',
    ];

    /** The photo added from Visit History, if any. */
    public function photo(): ?string
    {
        if (! $this->photo_url) {
            return null;
        }

        return str_starts_with($this->photo_url, 'http') ? $this->photo_url : asset(ltrim($this->photo_url, '/'));
    }

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function church(): BelongsTo
    {
        return $this->belongsTo(Church::class);
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(VisitHistory::class, 'visit_history_id');
    }

    public function scopeApproved(Builder $query): Builder
    {
        return $query->where('status', 'Approved');
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', 'Pending');
    }
}
