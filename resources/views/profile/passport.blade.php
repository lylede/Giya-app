{{--
    The Pilgrim Passport on Profile Overview: one list of stamps (church
    pages and events, earned first) and the visit photos. The counts are in
    the profile header. The milestone badges are in
    Pilgrim Achievements. PilgrimPassport works it
    all out from the visits and quests, so it can never disagree with them.
--}}
<div class="pp">
    <div class="pp-head">
        <h2 class="pp-title">{{ __('giya.passport.title') }}</h2>
        <p class="pp-intro">{{ __('giya.passport.intro') }}</p>
    </div>

    @php
        /* Church pages and events in one list: every stamp the pilgrim has
           earned first (newest first), then the ones still in progress. */
        $tilts = [-10, 7, -5, 9, -8, 4];
        $items = collect();
        foreach ($passport['pages'] as $p) {
            $items->push([
                'kind'   => 'church',
                'url'    => route('passport.page', $p['church']),
                'name'   => $p['church']->name,
                'photo'  => $p['church']->imagePath(),
                'earned' => $p['stamp'] ? $p['stamp']->stamped_at : null,
                'sub'    => __('giya.book.got_of', ['got' => $p['got'], 'need' => $p['need']]),
                'pct'    => round($p['got'] / max(1, $p['need']) * 100),
                'seal'   => ['church' => $p['church'], 'stamp' => $p['stamp'], 'id' => 'g'.$p['church']->id],
            ]);
        }
        foreach ($passport['events'] as $e) {
            if ($e['finished']) continue;
            $items->push([
                'kind'   => 'event',
                'url'    => route('passport.event', $e['event']),
                'name'   => $e['event']->title,
                'photo'  => null,
                'earned' => null,
                'sub'    => __('giya.events.got_of', ['got' => $e['got'], 'need' => $e['need']]).', '.__('giya.events.until', ['date' => $e['event']->ends_on->translatedFormat('M j')]),
                'pct'    => round($e['got'] / max(1, $e['need']) * 100),
                'seal'   => ['title' => $e['event']->title, 'place' => $e['event']->church->name ?? __('giya.events.any_place'), 'date' => null, 'glyph' => 'star', 'id' => 'pe'.$e['event']->id],
            ]);
        }
        foreach ($passport['eventsDone'] as $c) {
            $items->push([
                'kind'   => 'event',
                'url'    => route('passport.event', $c->event),
                'name'   => $c->event->title,
                'photo'  => null,
                'earned' => $c->completed_at,
                'sub'    => '',
                'pct'    => 100,
                'seal'   => ['title' => $c->event->title, 'place' => $c->event->church->name ?? __('giya.events.any_place'), 'date' => $c->completed_at, 'glyph' => 'star', 'id' => 'pd'.$c->id],
            ]);
        }
        $earnedCount = $items->whereNotNull('earned')->count();
        $items = $items->whereNotNull('earned')->sortByDesc(fn ($i) => $i['earned']->timestamp)
            ->concat($items->whereNull('earned'))->values();
    @endphp

    <section class="pp-section" aria-labelledby="ppStamps">
        <div class="pp-h-row">
            <h3 class="pp-h" id="ppStamps">{{ __('giya.book.my_stamps') }}</h3>
            @if ($items->isNotEmpty())
                <span class="pp-h-note">{{ __('giya.book.earned_of', ['n' => $earnedCount, 'total' => $items->count()]) }}</span>
            @endif
        </div>

        @if ($items->isEmpty())
            <p class="pp-empty"><i class="bi bi-giya-pilgrim" aria-hidden="true"></i> {{ __('giya.passport.empty') }}</p>
        @else
            <ul class="pb-grid">
                @foreach ($items as $i => $it)
                    <li>
                        <a @class(['pb-card', 'is-event' => $it['kind'] === 'event', 'is-approved' => $it['earned']]) href="{{ $it['url'] }}">
                            @if ($it['photo'])
                                <img class="pb-card-photo" src="{{ $it['photo'] }}" alt="" loading="lazy">
                            @else
                                <span class="pb-card-icon" aria-hidden="true"><i class="bi bi-star-fill"></i></span>
                            @endif
                            <span class="pb-card-body">
                                <span class="pb-card-kind">{{ __($it['kind'] === 'event' ? 'giya.book.kind_event' : 'giya.book.kind_church') }}</span>
                                <span class="pb-card-name">{{ $it['name'] }}</span>
                                @if ($it['earned'])
                                    <span class="pb-earned"><i class="bi bi-check-circle-fill" aria-hidden="true"></i> {{ __('giya.book.earned_on', ['date' => $it['earned']->translatedFormat('M j, Y')]) }}</span>
                                @else
                                    <span class="pb-card-sub">{{ $it['sub'] }}</span>
                                    <span class="pb-bar" aria-hidden="true"><span style="width: {{ $it['pct'] }}%"></span></span>
                                @endif
                            </span>
                            <span class="pb-card-seal" style="transform: rotate({{ $tilts[$i % 6] }}deg)">
                                @include('passport.seal', $it['seal'] + ['size' => 64])
                            </span>
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    @if ($passport['photos']->isNotEmpty())
        <section class="pp-section" aria-labelledby="ppPhotos">
            <h3 class="pp-h" id="ppPhotos">{{ __('giya.passport.photos') }}</h3>
            <ul class="pp-photos">
                @foreach ($passport['photos'] as $p)
                    <li><img src="{{ $p->photo() }}" alt="{{ $p->church?->name }}" loading="lazy"><span>{{ $p->church?->name }}</span></li>
                @endforeach
            </ul>
        </section>
    @endif
</div>
