<?php

namespace App\Models;

use App\Support\MassTime;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A pilgrim checked in at a Mass (MassCheckInController). The stamp is
 * collected at the church after the Mass ends, until COLLECT_FOR minutes
 * after.
 */
class MassCheckIn extends Model
{
    protected $table = 'mass_checkins';

    public $timestamps = false;

    protected $fillable = ['user_id', 'church_id', 'schedule_id', 'visit_history_id', 'photo_url',
        'starts_at', 'ends_at', 'checked_in_at', 'reminded_at', 'collected_at', 'card_stamp_id'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'checked_in_at' => 'datetime',
            'reminded_at' => 'datetime', 'collected_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function stamp(): BelongsTo
    {
        return $this->belongsTo(CardStamp::class, 'card_stamp_id');
    }

    public function church(): BelongsTo
    {
        return $this->belongsTo(Church::class);
    }

    /** waiting (Mass not over), collect (now), missed (too late), done. */
    public function state(?Carbon $now = null): string
    {
        $now ??= now();

        return match (true) {
            (bool) $this->collected_at => 'done',
            $now->lt($this->ends_at) => 'waiting',
            $now->lte($this->ends_at->copy()->addMinutes(MassTime::COLLECT_FOR)) => 'collect',
            default => 'missed',
        };
    }

    /** Today's check-in still to collect (waiting or ready), if any. */
    public static function open(int $userId): ?self
    {
        static $ready = null;
        if (! ($ready ??= \Illuminate\Support\Facades\Schema::hasTable('mass_checkins'))) {
            return null;   // before "php artisan migrate"
        }

        return self::where('user_id', $userId)->whereNull('collected_at')
            ->where('checked_in_at', '>=', now()->startOfDay())
            ->latest('checked_in_at')->get()
            ->first(fn ($c) => in_array($c->state(), ['waiting', 'collect'], true));
    }
}
