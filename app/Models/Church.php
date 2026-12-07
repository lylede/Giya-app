<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * ERD entity: Churches
 *
 * Three former columns are now derived, so existing Blade keeps working:
 *   $church->category      -> the category NAME (relation is churchCategory)
 *   $church->image_url     -> the primary ChurchImages row
 *   $church->rating        -> average star rating (Pending and Approved; not Flagged)
 *   $church->daily_visits  -> VisitHistory count over the last 30 days
 *   $church->mass_schedule -> recurring rows from Schedules
 */
class Church extends Model
{
    /* Stars count as soon as they are given; a written comment waits for an
       admin before it is shown (Feedback::approved). Flagged never counts. */
    public const RATED = ['Approved', 'Pending'];

    protected $table = 'churches';

    public $timestamps = false;

    protected $fillable = [
        'category_id', 'name', 'location', 'municipality', 'address', 'contact_phone', 'contact_email', 'facebook_url',
        'description', 'history',
        'latitude', 'longitude', 'opening_time', 'closing_time',
        'is_featured', 'is_major', 'is_active', 'created_at', 'updated_at',
    ];

    protected $appends = ['category', 'image_url', 'rating', 'daily_visits'];

    protected function casts(): array
    {
        return [
            'latitude'    => 'float',
            'longitude'   => 'float',
            'is_featured' => 'boolean',
            'is_active'   => 'boolean',
            'created_at'  => 'datetime',
            'updated_at'  => 'datetime',
        ];
    }

    /* ------------------------------ Relationships --------------------------- */

    /** Named churchCategory so the `category` accessor can stay a string. */
    public function churchCategory(): BelongsTo
    {
        return $this->belongsTo(ChurchCategory::class, 'category_id');
    }

    public function images(): HasMany
    {
        return $this->hasMany(ChurchImage::class);
    }

    public function primaryImage(): HasOne
    {
        return $this->hasOne(ChurchImage::class)->where('is_primary', true);
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(Schedule::class);
    }

    public function feedback(): HasMany
    {
        return $this->hasMany(Feedback::class);
    }

    public function visits(): HasMany
    {
        return $this->hasMany(VisitHistory::class);
    }

    public function favorites(): HasMany
    {
        return $this->hasMany(Favorite::class);
    }

    /** What to see here, in the admin's order (ChurchHighlight). */
    public function highlights(): HasMany
    {
        return $this->hasMany(ChurchHighlight::class)->orderBy('sort_order')->orderBy('id');
    }

    public function itineraryStops(): HasMany
    {
        return $this->hasMany(ItineraryStop::class);
    }

    /* --------------------------------- Scopes ------------------------------- */

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeFeatured(Builder $query): Builder
    {
        return $query->where('is_featured', true);
    }

    /**
     * The principal church of its town.
     *
     * Separate from featured on purpose: featured decides what the home page
     * shows, major says this is the mother church of its municipality. One is
     * about promotion and the other about place.
     */
    public function scopeMajor(Builder $query): Builder
    {
        return $query->where('is_major', true);
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        if (blank($term)) {
            return $query;
        }

        $term = '%'.mb_strtolower($term).'%';

        // Name, location or category - the same three the devotee map searches,
        // so typing "shrine" behaves the same in both places.
        return $query->where(fn (Builder $q) => $q
            ->whereRaw('LOWER(name) LIKE ?', [$term])
            ->orWhereRaw("LOWER(COALESCE(location, '')) LIKE ?", [$term])
            ->orWhereRaw("LOWER(COALESCE(municipality, '')) LIKE ?", [$term])
            ->orWhereRaw("LOWER(COALESCE(address, '')) LIKE ?", [$term])
            ->orWhereHas('churchCategory', fn ($c) => $c->whereRaw('LOWER(name) LIKE ?', [$term])));
    }

    /**
     * Sort by average approved rating. `rating` is no longer a column, so a
     * plain orderBy('rating') would fail - this adds the average as a computed
     * column the database can actually sort on.
     */
    public function scopeOrderByRating(Builder $query, string $direction = 'desc'): Builder
    {
        return $query
            ->withAvg(['feedback as avg_rating' => fn ($q) => $q->whereIn('status', self::RATED)], 'rating')
            ->orderByRaw('avg_rating '.($direction === 'asc' ? 'asc NULLS FIRST' : 'desc NULLS LAST'));
    }

    /** Sort by how many visits were logged in the last 30 days. */
    public function scopeOrderByPopularity(Builder $query): Builder
    {
        return $query
            ->withCount(['visits as recent_visits' => fn ($q) => $q->where('visited_at', '>=', now()->subDays(30))])
            ->orderByDesc('recent_visits');
    }

    /** Filter by category NAME, keeping old controller calls readable. */
    public function scopeOfCategory(Builder $query, ?string $name): Builder
    {
        if (blank($name) || $name === 'All') {
            return $query;
        }

        return $query->whereHas('churchCategory', fn ($q) => $q->where('name', $name));
    }

    /* ------------------- Derived attributes (were columns) ------------------- */

    public function getCategoryAttribute(): string
    {
        return $this->churchCategory?->name ?? 'Church';
    }

    public function getImageUrlAttribute(): ?string
    {
        return $this->primaryImage?->image_url
            ?? $this->images->first()?->image_url;
    }

    public function getRatingAttribute(): float
    {
        return round((float) $this->feedback()
            ->whereIn('status', self::RATED)
            ->whereNotNull('rating')
            ->avg('rating'), 2);
    }

    public function getDailyVisitsAttribute(): int
    {
        return $this->visits()
            ->where('visited_at', '>=', now()->subDays(30))
            ->count();
    }

    /** Recurring schedule rows, shaped like the old jsonb column. */
    public function getMassScheduleAttribute(): array
    {
        return $this->schedules()
            ->where('is_recurring', true)
            ->orderBy('start_time')
            ->get()
            ->map(fn (Schedule $s) => [
                'day'   => $s->recurrence,
                'time'  => $s->start_time,
                'title' => $s->event_name,
            ])
            ->all();
    }

    /* -------------------------------- Display ------------------------------- */

    public const CATEGORY_COLORS = [
        'Basilica'  => '#8E3B2F',
        'Cathedral' => '#8E3B2F',
        'Shrine'    => '#D7A94A',
        'Church'    => '#4A90D9',
        'Chapel'    => '#9B6B4A',
        'Heritage'  => '#6B7280',
    ];

    /**
     * The church's hours as its Masses make them: from the first Mass to the
     * last Mass on its schedule (the ones an admin created), whatever the day.
     * Regular weekly Masses count; one-off dated ones (a fiesta Mass) only
     * when there is nothing regular. Returns the first and last start times
     * as "H:i:s", plus when the last Mass ends (its end time, else an hour
     * after it starts) for "open now"; null when no Mass has a time.
     *
     * @return array{open: string, close: string, until: string}|null
     */
    public function massHours(): ?array
    {
        $regular = [];
        $any = [];

        foreach ($this->schedules as $s) {
            if (strcasecmp((string) $s->event_type, 'Mass') !== 0 || ! $s->start_time) {
                continue;
            }
            if (preg_match('/cancel|inactive/i', (string) $s->status)) {
                continue;
            }
            $any[] = $s;
            if ($s->weekdays() !== null) {
                $regular[] = $s;
            }
        }

        $use = $regular ?: $any;
        if (! $use) {
            return null;
        }

        $start = fn (Schedule $s) => substr($s->start_time, 0, 8);
        usort($use, fn ($x, $y) => strcmp($start($x), $start($y)));
        $first = $use[0];
        $last  = end($use);

        $until = $last->end_time && substr($last->end_time, 0, 8) > $start($last)
            ? substr($last->end_time, 0, 8)
            : date('H:i:s', strtotime($start($last)) + 3600);

        return ['open' => $start($first), 'close' => $start($last), 'until' => $until];
    }

    /** Are there hours to show: from the Masses, else the ones typed on the church? */
    public function hasHours(): bool
    {
        return $this->massHours() !== null || ($this->opening_time && $this->closing_time);
    }

    /** "5:00 AM - 8:00 PM" (first Mass to last Mass), or a fallback when there are none. */
    public function getHoursLabelAttribute(): string
    {
        if ($m = $this->massHours()) {
            $open  = date('g:i A', strtotime($m['open']));
            $close = date('g:i A', strtotime($m['close']));

            // A single Mass time is just that time.
            return $open === $close ? $open : $open.' - '.$close;
        }

        if (! $this->opening_time || ! $this->closing_time) {
            return 'Hours not listed';
        }

        return date('g:i A', strtotime($this->opening_time))
             . ' - '
             . date('g:i A', strtotime($this->closing_time));
    }

    /** Is the destination open at this moment, by its Mass hours (else its posted hours)? */
    public function isOpenNow(): bool
    {
        if ($m = $this->massHours()) {
            $open  = $m['open'];
            $close = $m['until'];
        } elseif ($this->opening_time && $this->closing_time) {
            $open  = substr($this->opening_time, 0, 8);
            $close = substr($this->closing_time, 0, 8);
        } else {
            return false;
        }

        $now = now()->format('H:i:s');

        // Handles a closing time past midnight.
        return $close < $open
            ? ($now >= $open || $now <= $close)
            : ($now >= $open && $now <= $close);
    }

    /**
     * Mass times by day for the Schedule tab, Sunday first, with days that
     * share the same times merged: ['Sunday' => ['5:30 AM', ...],
     * 'Monday to Thursday' => [...], 'Friday' => [...], 'Saturday' => [...]].
     * Dated one-off Masses keep their own date as the label.
     */
    public function massTimetable(): array
    {
        return array_map(fn (array $times) => array_column($times, 'time'), $this->massTimetableWithLanguage());
    }

    /**
     * The same timetable, with the language of each Mass:
     * ['Sunday' => [['time' => '6:00 AM', 'language' => 'Cebuano'], ...], ...].
     * Language is null when no admin has set it.
     *
     * @return array<string, array<int, array{time: string, language: ?string}>>
     */
    public function massTimetableWithLanguage(): array
    {
        $names = [0 => 'Sunday', 1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday'];
        $perDay = array_fill(0, 7, []);
        $other = [];

        foreach ($this->schedules as $s) {
            if (strcasecmp((string) $s->event_type, 'Mass') !== 0 || ! $s->start_time) {
                continue;
            }
            $entry = [substr($s->start_time, 0, 5), $s->language ?: null];
            $days = $s->weekdays();
            if ($days === null) {
                $other[$s->day_label][] = $entry;
                continue;
            }
            foreach ($days as $d) {
                $perDay[$d][] = $entry;
            }
        }

        // One entry per time, sorted; when two schedules share a time, the one with a language wins.
        $fmt = function (array $entries) {
            $byTime = [];
            foreach ($entries as [$time, $language]) {
                $byTime[$time] = ($byTime[$time] ?? null) ?: $language;
            }
            ksort($byTime);

            $out = [];
            foreach ($byTime as $time => $language) {
                $out[] = ['time' => date('g:i A', strtotime($time)), 'language' => $language];
            }

            return $out;
        };

        $out = [];
        if ($perDay[0]) {
            $out['Sunday'] = $fmt($perDay[0]);
        }
        for ($d = 1; $d <= 6; $d++) {
            if (! $perDay[$d]) {
                continue;
            }
            $end = $d;
            // Days merge only when both the times and their languages match.
            while ($end < 6 && $fmt($perDay[$end + 1]) === $fmt($perDay[$d])) {
                $end++;
            }
            $label = $end === $d ? $names[$d] : $names[$d].' to '.$names[$end];
            $out[$label] = $fmt($perDay[$d]);
            $d = $end;
        }
        foreach ($other as $label => $entries) {
            $out[$label] = $fmt($entries);
        }

        return $out;
    }

    /** The next Mass from now, for the church page: ['at' => Carbon, 'schedule' => Schedule] or null. */
    public function nextMass(): ?array
    {
        $best = null;

        foreach ($this->schedules as $s) {
            if (strcasecmp((string) $s->event_type, 'Mass') !== 0) {
                continue;
            }
            $at = $s->nextAt();
            if ($at && (! $best || $at->lt($best['at']))) {
                $best = ['at' => $at, 'schedule' => $s];
            }
        }

        return $best;
    }

    /**
     * The parish office's phone numbers as [shown, dialable] pairs:
     * "(032) 255-8823, 0956 992 4224" -> [["(032) 255-8823", "+63322558823"], ...].
     */
    public function phoneNumbers(): array
    {
        $out = [];
        foreach (preg_split('/\s*[,;\/]\s*/', (string) $this->contact_phone) as $shown) {
            $digits = preg_replace('/\D/', '', $shown);
            if (strlen($digits) < 7) {
                continue;
            }
            $dial = match (true) {
                str_starts_with($digits, '63')                       => '+'.$digits,
                str_starts_with($digits, '0')                        => '+63'.substr($digits, 1),
                strlen($digits) === 7 || strlen($digits) === 8       => '+6332'.substr($digits, -7),   // a Cebu landline without its area code
                default                                              => '+63'.$digits,
            };
            $out[] = [trim($shown), $dial];
        }

        return $out;
    }

    public function color(): string
    {
        return self::CATEGORY_COLORS[$this->category] ?? '#8E3B2F';
    }

    /**
     * Local image path. Falls back to a generated SVG when the church has no
     * uploaded photo, so nothing ever points at a remote URL.
     *
     * One exception: a photo GIYA itself uploaded to its Supabase bucket on
     * the hosted app (see App\Support\Uploads). Any other remote URL - an
     * imported photo_url from some website - is still ignored.
     */
    /**
     * Where this church is, as a schedule's Location: its location from the
     * map, else its address, else its town. Fits the 150-character column.
     */
    public function placeLabel(): ?string
    {
        $place = trim((string) ($this->location ?: $this->address ?: $this->municipality));

        return $place === '' ? null : mb_substr($place, 0, 150);
    }

    public function imagePath(): string
    {
        $url = $this->image_url;

        if (\App\Support\Uploads::owns($url)) {
            return $url;
        }

        // A free-licensed Wikimedia Commons photo, shown with its credit.
        if (ChurchImage::isCommons($url)) {
            return $url;
        }

        // A local path is used only when the file is really there; seeded
        // rows may name a file that was never shipped.
        if ($url && ! str_starts_with($url, 'http') && file_exists(public_path(ltrim($url, '/')))) {
            return asset($url);
        }

        $slug = \Illuminate\Support\Str::slug($this->name);

        // PNG first: SVG is for icons, photographs belong in a raster format.
        // {slug}-{id} first: that is the name a photo gets when another
        // destination shares this one's slug (see ChurchController::photoBasename).
        foreach (["{$slug}-{$this->id}", $slug] as $base) {
            foreach (['png', 'jpg', 'webp', 'svg'] as $ext) {
                if (file_exists(public_path("images/churches/{$base}.{$ext}"))) {
                    return asset("images/churches/{$base}.{$ext}");
                }
            }
        }

        return asset('images/churches/placeholder.svg');
    }

    /** "Photo: Author, CC BY-SA 4.0" and its link, for a Commons photo; null otherwise. */
    public function photoCredit(): ?array
    {
        $image = $this->primaryImage ?? $this->images->first();

        return $image && $image->credit && ChurchImage::isCommons($image->image_url)
            ? ['text' => $image->credit, 'url' => $image->credit_url]
            : null;
    }

    /** Has the signed-in devotee saved this destination? */
    public function isFavorited(): bool
    {
        static $ids = null;

        if (! auth()->check()) {
            return false;
        }

        if ($ids === null) {
            $ids = Favorite::where('user_id', auth()->id())
                ->where('is_active', true)
                ->pluck('church_id')
                ->flip()
                ->all();
        }

        return isset($ids[$this->id]);
    }
}
