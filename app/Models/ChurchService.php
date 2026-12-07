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

    /**
     * Estimated fees for the usual four, from what Cebu parishes are known to
     * ask. Parishes set their own amounts (Cebu treats them as stipends), so
     * these show as "Estimate" until an admin confirms the parish's real fee.
     */
    public const ESTIMATES = [
        'baptism' => [
            'price_min' => 500, 'price_max' => 1500,
            'price_note' => 'Usually includes two godparents. Extra godparents may cost more.',
            'requirements' => "PSA birth certificate of the child (copy)\nNames of the godparents (ninong and ninang)\nGodparents should be confirmed Catholics\nPre-baptism talk for the parents and godparents",
            'how_to' => 'Register at the parish office at least one week before. Most parishes baptize on Sundays.',
        ],
        'confirmation' => [
            'price_min' => 200, 'price_max' => 500,
            'price_note' => 'Usually given on a group date the parish sets.',
            'requirements' => "Baptismal certificate (for confirmation)\nName of one sponsor, a confirmed Catholic\nConfirmation seminar",
            'how_to' => 'Ask the parish office for the next confirmation date and seminar.',
        ],
        'wedding' => [
            'price_min' => 5000, 'price_max' => 20000,
            'price_note' => 'Regular schedule. Special dates, choir, flowers and air conditioning cost more.',
            'requirements' => "Baptismal and confirmation certificates (for marriage, issued in the last 6 months)\nPSA birth certificates of the couple\nCENOMAR from PSA\nMarriage license\nPre-Cana seminar and canonical interview\nMarriage banns posted in both parishes\nNames of the principal sponsors",
            'how_to' => 'Book at the parish office at least three months before the wedding date.',
        ],
        'funeral' => [
            'price_min' => 500, 'price_max' => 2000,
            'price_note' => 'Funeral Mass. A blessing without Mass often costs less.',
            'requirements' => "Death certificate\nName of the deceased\nPreferred date and time of the Mass",
            'how_to' => 'Call or visit the parish office as soon as the burial date is set.',
        ],
    ];

    protected $fillable = ['church_id', 'kind', 'name', 'price_min', 'price_max', 'price_note', 'schedule',
        'requirements', 'how_to', 'is_active', 'is_estimate', 'sort_order'];

    protected function casts(): array
    {
        return ['price_min' => 'decimal:2', 'price_max' => 'decimal:2', 'is_active' => 'boolean', 'is_estimate' => 'boolean', 'sort_order' => 'integer'];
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

    /**
     * Give a church the usual four with estimated fees: adds the ones it does
     * not list and fills those still without a price. Fees, notes and steps
     * the admin already typed are kept. Returns how many were added or filled.
     */
    public static function fillEstimates(Church $church): int
    {
        $have = $church->services()->whereIn('kind', self::TYPICAL)->get()->groupBy('kind');
        $count = 0;

        foreach (self::TYPICAL as $i => $kind) {
            $est = self::ESTIMATES[$kind];
            $rows = $have->get($kind);

            if (! $rows) {
                $church->services()->create($est + ['kind' => $kind, 'sort_order' => $i, 'is_active' => true, 'is_estimate' => true]);
                $count++;

                continue;
            }

            foreach ($rows as $row) {
                if ($row->price_min !== null || $row->price_max !== null) {
                    continue;
                }
                $row->fill(['price_min' => $est['price_min'], 'price_max' => $est['price_max'], 'is_estimate' => true]);
                foreach (['price_note', 'requirements', 'how_to'] as $f) {
                    if (blank($row->{$f})) {
                        $row->{$f} = $est[$f];
                    }
                }
                $row->save();
                $count++;
            }
        }

        return $count;
    }
}
