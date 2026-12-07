<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;

/** What a full stamp card gave a pilgrim (App\Support\StampCard). */
class StampReward extends Model
{
    public const TYPES = ['itinerary', 'discount', 'premium_week', 'premium_month', 'certificate', 'frame'];

    /** The title a gold frame gives when the admin has not set one. */
    public const DEFAULT_TITLE = 'Faithful Pilgrim';

    protected $table = 'stamp_rewards';

    public $timestamps = false;

    protected $fillable = [
        'user_id', 'card_number', 'event_id', 'type', 'value', 'granted_at',
        'starts_at', 'expires_at', 'transaction_id', 'used_at', 'title',
    ];

    protected function casts(): array
    {
        return [
            'card_number' => 'integer',
            'value'       => 'integer',
            'granted_at'  => 'datetime',
            'starts_at'   => 'datetime',
            'expires_at'  => 'datetime',
            'used_at'     => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** "1 extra free itinerary", "20% off Premium", "Pilgrim Certificate", "Gold frame: Faithful Pilgrim". */
    public static function describe(string $type, int $value, ?string $title = null): string
    {
        return match ($type) {
            'itinerary'     => trans_choice('giya.stamps.r_itinerary', $value, ['count' => $value]),
            'discount'      => __('giya.stamps.r_discount', ['pct' => $value]),
            'premium_week'  => __('giya.stamps.r_week'),
            'premium_month' => __('giya.stamps.r_month'),
            'certificate'   => __('giya.stamps.r_certificate'),
            'frame'         => __('giya.stamps.r_frame', ['title' => $title ?: self::DEFAULT_TITLE]),
            default         => '',
        };
    }

    public function label(): string
    {
        return self::describe($this->type, (int) $this->value, $this->title);
    }

    /** The certificate's number, printed on it: GIYA-2026-000042. */
    public function certificateNo(): string
    {
        return 'GIYA-'.($this->granted_at ?? now())->format('Y').'-'.str_pad((string) $this->id, 6, '0', STR_PAD_LEFT);
    }

    /** The newest gold-frame title a pilgrim has earned, if any. */
    public static function titleFor(int $userId): ?string
    {
        if (! self::ready()) {
            return null;
        }
        $r = self::where('user_id', $userId)->where('type', 'frame')->latest('granted_at')->latest('id')->first();

        return $r ? ($r->title ?: self::DEFAULT_TITLE) : null;
    }

    /** The table is missing until "php artisan migrate" runs; GIYA carries on without it. */
    public static function ready(): bool
    {
        static $ready = null;

        return $ready ??= Schema::hasTable('stamp_rewards');
    }

    /** Extra free itineraries this pilgrim has earned. */
    public static function extraItineraries(int $userId): int
    {
        return self::ready()
            ? (int) self::where('user_id', $userId)->where('type', 'itinerary')->sum('value')
            : 0;
    }

    /** The end of Premium given by stamp cards, if it covers now. */
    public static function premiumUntil(int $userId): ?\Illuminate\Support\Carbon
    {
        if (! self::ready()) {
            return null;
        }

        $until = self::where('user_id', $userId)
            ->whereIn('type', ['premium_week', 'premium_month'])
            ->where('starts_at', '<=', now())
            ->where('expires_at', '>', now())
            ->max('expires_at');

        if (! $until) {
            return null;
        }

        // Later cards may continue straight on from this one.
        $until = \Illuminate\Support\Carbon::parse($until);
        for ($i = 0; $i < 50; $i++) {
            $next = self::where('user_id', $userId)
                ->whereIn('type', ['premium_week', 'premium_month'])
                ->where('starts_at', '<=', $until)->where('expires_at', '>', $until)
                ->max('expires_at');
            if (! $next) {
                break;
            }
            $until = \Illuminate\Support\Carbon::parse($next);
        }

        return $until;
    }

    /** The oldest discount not yet spent. */
    public static function openDiscount(int $userId): ?self
    {
        return self::ready()
            ? self::where('user_id', $userId)->where('type', 'discount')->whereNull('used_at')
                ->orderBy('card_number')->first()
            : null;
    }
}
