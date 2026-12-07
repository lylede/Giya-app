@extends('layouts.app')
@section('title', __('giya.stamp.title'))

{{--
    After Mark visited (QuestController@stamp): the church is visited and how
    far the trip is. Single churches give no stamp: the last church shows the
    trip's 2 stamps (named after the trip), or why it has none. Then any
    badge just earned, the next badge, and the way on.
--}}
@section('content')
@php
    $last = ! $next;
@endphp
<div class="vq-page is-stamp">
    <div class="vq-stamp-card">
        @if (! $last)
            {{-- One church done: no stamp for a single church. Stamps come from the whole trip. --}}
            <div class="vq-visited-mark" aria-hidden="true"><i class="bi bi-check-lg"></i></div>
            <h1>{{ __('giya.stamp.visited_title') }}</h1>
            <p class="vq-lead">{{ __('giya.stamp.visited_body', ['church' => $church->name, 'done' => $visited, 'total' => $total]) }}</p>
            <div class="vq-trip-progress" role="img" aria-label="{{ __('giya.stamp.visited_body', ['church' => $church->name, 'done' => $visited, 'total' => $total]) }}">
                @for ($k = 1; $k <= $total; $k++)<span @class(['is-on' => $k <= $visited])></span>@endfor
            </div>
            <p class="vq-trip-hint"><i class="bi bi-giya-route" aria-hidden="true"></i> {{ trans_choice('giya.stamp.trip_hint', \App\Support\StampLedger::PER_TRIP, ['min' => \App\Support\StampLedger::TRIP_MIN_CHURCHES, 'count' => \App\Support\StampLedger::PER_TRIP]) }}</p>
        @elseif ($tripStamps->isNotEmpty())
            {{-- The last church: the trip's stamps, named after the trip. --}}
            <div class="vq-stamp-wrap is-pair">
                @foreach ($tripStamps->take(2) as $k => $ts)
                    <span class="earned-seal" style="--tilt: {{ [-8, 7][$k] }}deg; --delay: {{ $k * 180 }}ms">
                        @include('passport.seal', ['title' => $itinerary->name, 'place' => __($itinerary->type === 'Visita Iglesia' ? 'giya.book.kind_visita' : 'giya.book.kind_trip'),
                            'date' => $ts->earned_at, 'glyph' => 'route', 'sealWord' => __('giya.ledger.seal_trip'), 'size' => 140, 'id' => 'tp'.$ts->id])
                    </span>
                @endforeach
            </div>
            <h1>{{ trans_choice('giya.book.earned_title', $tripStamps->count(), ['count' => $tripStamps->count()]) }}</h1>
            <p class="vq-lead">{{ trans_choice('giya.book.earned_trip', $tripStamps->count(), ['name' => $itinerary->name, 'count' => $tripStamps->count()]) }}</p>
        @else
            {{-- The last church, but the trip gave no stamps: say why, and what to do. --}}
            <div class="vq-visited-mark" aria-hidden="true"><i class="bi bi-check-lg"></i></div>
            <h1>{{ __('giya.stamp.trip_done_title') }}</h1>
            <p class="vq-lead">
                @if ($trip['churches'] < \App\Support\StampLedger::TRIP_MIN_CHURCHES)
                    {{ __('giya.book.trip_no_min', ['min' => \App\Support\StampLedger::TRIP_MIN_CHURCHES]) }}
                @elseif ($trip['missing'])
                    {{ trans_choice('giya.book.trip_no_quests', count($trip['missing']), ['count' => count($trip['missing'])]) }}
                @else
                    {{ __('giya.book.trip_week_used') }}
                @endif
            </p>
            @if ($trip['churches'] >= \App\Support\StampLedger::TRIP_MIN_CHURCHES && $trip['missing_stops'])
                @php $questName = ['pray' => __('giya.quest.pray_plain'), 'candle' => __('giya.quest.candle_t'), 'photo' => __('giya.quest.photo_t')]; @endphp
                <ul class="rate-missing">
                    @foreach ($trip['missing_stops'] as $stopId => $m)
                        <li><a href="{{ route('plan.quests', ['itinerary' => $itinerary->id, 'stop' => $stopId]) }}">
                            <b>{{ $m['name'] }}</b>
                            <span>{{ collect($m['left'])->map(fn ($q) => $questName[$q] ?? $q)->implode(', ') }}</span>
                            <i class="bi bi-chevron-right" aria-hidden="true"></i>
                        </a></li>
                    @endforeach
                </ul>
            @endif
        @endif
        @foreach ($newBadges as $b)
            <div class="vq-badge-new" role="status">
                <span class="vq-badge-medal" aria-hidden="true"><i class="bi bi-{{ $b['icon'] }}"></i></span>
                <div>
                    <small>{{ __('giya.stamp.new_badge') }}</small>
                    <b>{{ __('giya.badge.'.$b['key'].'_t') }}</b>
                    <span>{{ __('giya.badge.'.$b['key'].'_b') }}</span>
                </div>
            </div>
        @endforeach

        @if ($nextBadge)
            <div class="vq-next-badge">
                <div class="vq-progress-top">
                    <b>{{ __('giya.stamp.next_badge', ['badge' => __('giya.badge.'.$nextBadge['key'].'_t')]) }}</b>
                    <span>{{ __('giya.passport.progress', ['have' => $nextBadge['have'], 'goal' => $nextBadge['goal']]) }}</span>
                </div>
                <div class="vq-bar is-gold"><span style="width: {{ round($nextBadge['have'] / max(1, $nextBadge['goal']) * 100) }}%"></span></div>
            </div>
        @endif

        <div class="vq-stamp-actions">
            @if ($last)
                <a class="btn btn-primary vq-mark" href="{{ route('plan.show', ['itinerary' => $itinerary->id, 'rate' => 1]) }}">{{ __('giya.stamp.finish') }}</a>
            @else
                <a class="btn btn-primary vq-mark" href="{{ route('plan.show', $itinerary) }}">{{ __('giya.stamp.next_stop', ['church' => $next->church?->name]) }}</a>
            @endif
            <a class="vq-link" href="{{ route('profile').'#passport' }}">{{ __('giya.book.see_card') }}</a>
        </div>
    </div>
</div>
@endsection
