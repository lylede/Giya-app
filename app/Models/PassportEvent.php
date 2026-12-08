<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A time-limited passport event: a photo scavenger hunt, a selfie with the
 * priest. Removing one keeps it (soft delete, with who removed it), so its
 * pilgrims, photos and stamps stay on record and it can be restored.
 */
class PassportEvent extends Model
{
    use SoftDeletes;

    protected $table = 'passport_events';

    protected $fillable = ['title', 'kind', 'municipality', 'description', 'starts_on', 'ends_on', 'church_id', 'reward_type', 'reward_value', 'is_active', 'stamps', 'nights', 'every_night'];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date', 'reward_value' => 'integer', 'is_active' => 'boolean', 'stamps' => 'integer', 'nights' => 'integer', 'every_night' => 'boolean'];
    }

    public function remover(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    /** Current (running, upcoming or off), finished, or removed. */
    public function phase(): string
    {
        return match (true) {
            $this->trashed() => 'removed',
            $this->ends_on->lt(today()) => 'finished',
            default => 'current',
        };
    }

    public function church(): BelongsTo
    {
        return $this->belongsTo(Church::class);
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(PassportEventTask::class, 'event_id')->orderBy('sort_order')->orderBy('id');
    }

    public function completions(): HasMany
    {
        return $this->hasMany(PassportEventCompletion::class, 'event_id');
    }

    /** Running today. */
    public function scopeRunning(Builder $q): Builder
    {
        return $q->where('is_active', true)
            ->whereDate('starts_on', '<=', today()->toDateString())
            ->whereDate('ends_on', '>=', today()->toDateString());
    }

    public function isRunning(): bool
    {
        return $this->is_active && today()->betweenIncluded($this->starts_on, $this->ends_on);
    }

    public function rewardLabel(): ?string
    {
        if (! $this->reward_type) {
            return null;
        }

        return StampReward::describe($this->reward_type, $this->rewardValue());
    }

    public function rewardValue(): int
    {
        return match ($this->reward_type) {
            'itinerary'     => max(1, min(10, (int) $this->reward_value)),
            'discount'      => max(5, min(90, (int) $this->reward_value)),
            'premium_week'  => 7,
            'premium_month' => 30,
            default         => 0,
        };
    }

    public function isFeast(): bool
    {
        return $this->kind === 'feast';
    }

    /** A novena of Masses, like Simbang Gabi: Mass on so many nights. */
    public function isNovena(): bool
    {
        return $this->kind === 'novena';
    }

    /** Nights of Mass a novena needs: 9 unless set, never more than its days. */
    public function nightsNeeded(): int
    {
        $days = $this->starts_on && $this->ends_on ? $this->starts_on->diffInDays($this->ends_on) + 1 : 9;

        return max(1, min((int) ($this->nights ?: 9), (int) $days));
    }

    /** An event with a photo task is checked by an administrator before its stamps. */
    public function needsReview(): bool
    {
        return $this->tasks->contains(fn ($t) => (bool) $t->needs_photo);
    }
}
