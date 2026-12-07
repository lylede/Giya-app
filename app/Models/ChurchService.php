<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;

/** A sacrament or service a parish offers, with its fee (church page, Services tab). */
class ChurchService extends Model
{
    /** The kinds, in the order the church page lists them, with their icons. */
    public const KINDS = [
        'baptism'         => 'droplet-fill',
        'confirmation'    => 'fire',
        'first_communion' => 'star-fill',
        'wedding'         => 'heart-fill',
        'funeral'         => 'giya-candle',
        'mass_intention'  => 'journal-text',
        'blessing'        => 'house-fill',
        'certificate'     => 'file-earmark-fill',
        'other'           => 'giya-spires',
    ];

    /** What "Add the usual services" adds: the four most asked about. */
    public const TYPICAL = ['baptism', 'confirmation', 'wedding', 'funeral'];

    protected $fillable = ['church_id', 'kind', 'name', 'price_min', 'price_max', 'price_note', 'schedule',
        'requirements', 'how_to', 'is_active', 'sort_order'];

    protected function casts(): array
    {
        return ['price_min' => 'decimal:2', 'price_max' => 'decimal:2', 'is_active' => 'boolean', 'sort_order' => 'integer'];
    }

    public function church(): BelongsTo
    {
        return $this->belongsTo(Church::class);
    }

    public static function ready(): bool
    {
        static $ready = null;

        return $ready ??= Schema::hasTable('church_services');
    }

    /** "Baptism", or the parish's own name for it. */
    public function title(): string
    {
        return $this->name ?: __('giya.svc.k_'.$this->kind);
    }

    public function icon(): string
    {
        return self::KINDS[$this->kind] ?? 'giya-spires';
    }

    /** "₱1,500", "₱1,500 to ₱3,000", "Free", or "Ask the parish office". */
    public function priceLabel(): string
    {
        $peso = fn ($n) => '₱'.number_format((float) $n, fmod((float) $n, 1) ? 2 : 0);
        $min = $this->price_min !== null ? (float) $this->price_min : null;
        $max = $this->price_max !== null ? (float) $this->price_max : null;

        if ($min === null && $max === null) {
            return __('giya.svc.price_ask');
        }
        if (($min ?? 0) == 0 && ($max ?? 0) == 0) {
            return __('giya.svc.price_free');
        }
        if ($min !== null && $max !== null && $max > $min) {
            return __('giya.svc.price_range', ['min' => $peso($min), 'max' => $peso($max)]);
        }

        return $peso($min ?? $max);
    }

    /** @return string[] */
    public function requirementList(): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\r?\n/', (string) $this->requirements))));
    }
}
