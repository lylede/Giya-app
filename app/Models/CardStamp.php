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

    protected $fillable = ['user_id', 'source', 'source_id', 'seq', 'period', 'church_id', 'photo_url', 'earned_at', 'revoked_at', 'revoked_reason', 'schedule_id', 'reviewed_at', 'note', 'changed_by', 'seen_at'];

    protected function casts(): array
    {
        return ['earned_at' => 'datetime', 'revoked_at' => 'datetime', 'reviewed_at' => 'datetime', 'seen_at' => 'datetime', 'seq' => 'integer'];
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

    /**
     * What this stamp is for, for drawing its seal and its line in My stamps:
     * a trip stamp is named after the itinerary (not a church), an event
     * stamp after the event, a Mass stamp after the church.
     *
     * @return array{kind: string, title: string, place: string, glyph: string, url: ?string}
     */
    public function what(): array
    {
        if ($this->source === 'trip') {
            $trip = Itinerary::withTrashed()->with('itineraryType')->find($this->source_id);
            $visita = $trip?->type === 'Visita Iglesia';

            return [
                'kind'  => $visita ? 'visita' : 'trip',
                'title' => $trip?->name ?? __('giya.ledger.src_trip'),
                'place' => __($visita ? 'giya.book.kind_visita' : 'giya.book.kind_trip'),
                'glyph' => 'route',
                'url'   => $trip && ! $trip->trashed() ? route('plan.show', $trip) : null,
            ];
        }

        if ($this->source === 'event') {
            // A removed event keeps its name on stamps already earned.
            $event = PassportEvent::withTrashed()->with('church')->find($this->source_id);

            return [
                'kind'  => $event?->isFeast() ? 'feast' : 'event',
                'title' => $event?->title ?? __('giya.ledger.src_event'),
                'place' => $event?->isFeast() && $event->municipality
                    ? __('giya.events.feast_of', ['town' => $event->municipality])
                    : ($event?->church?->name ?? __('giya.events.any_place')),
                'glyph' => 'star',
                'url'   => $event && ! $event->trashed() ? route('passport.event', $event) : null,
            ];
        }

        if ($this->source === 'admin') {
            return [
                'kind'  => 'admin',
                'title' => $this->note ?: __('giya.ledger.src_admin'),
                'place' => 'GIYA',
                'glyph' => 'star',
                'url'   => null,
            ];
        }

        return [
            'kind'  => 'mass',
            'title' => __('giya.book.kind_mass'),
            'place' => $this->church?->name ?? 'GIYA',
            'glyph' => 'cross',
            'url'   => $this->church ? route('churches.show', $this->church) : null,
        ];
    }
}
