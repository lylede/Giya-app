<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A badge a pilgrim collected at a church (App\Support\PassportBook). */
class PassportBadge extends Model
{
    protected $table = 'passport_badges';

    public $timestamps = false;

    protected $fillable = ['user_id', 'church_id', 'badge', 'photo_url', 'note', 'completed_at'];

    protected function casts(): array
    {
        return ['completed_at' => 'datetime'];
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

    public function user(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
