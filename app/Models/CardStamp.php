<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One stamp on the 7-stamp card, and where it came from (App\Support\StampLedger). */
class CardStamp extends Model
{
    protected $table = 'card_stamps';

    public $timestamps = false;

    protected $fillable = ['user_id', 'source', 'source_id', 'seq', 'period', 'church_id', 'photo_url', 'earned_at', 'revoked_at', 'revoked_reason', 'schedule_id', 'reviewed_at'];

    protected function casts(): array
    {
        return ['earned_at' => 'datetime', 'revoked_at' => 'datetime', 'reviewed_at' => 'datetime', 'seq' => 'integer'];
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(Schedule::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function church(): BelongsTo
    {
        return $this->belongsTo(Church::class);
    }

    public function scopeKept(Builder $q): Builder
    {
        return $q->whereNull('revoked_at');
    }

    public function photo(): ?string
    {
        if (! $this->photo_url) {
            return null;
        }

        return str_starts_with($this->photo_url, 'http') ? $this->photo_url : asset(ltrim($this->photo_url, '/'));
    }
}
