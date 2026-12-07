{{--
    The Pilgrim Passport (profile tab): a stamp for every church visited,
    badges for milestones, and the visit photos. PilgrimPassport works it
    all out from the visits and quests, so it can never disagree with them.
--}}
<div class="pp">
    <div class="pp-head">
        <h2 class="pp-title">{{ __('giya.passport.title') }}</h2>
        <p class="pp-intro">{{ __('giya.passport.intro') }}</p>
    </div>

    <div class="pp-stats">
        <div class="pp-stat"><b>{{ $passport['stats']['stamps'] }}</b><span>{{ __('giya.passport.stamps') }}</span></div>
        <div class="pp-stat"><b>{{ $passport['stats']['badges'] }}</b><span>{{ __('giya.passport.badges') }}</span></div>
        <div class="pp-stat"><b>{{ $passport['stats']['quests'] }}</b><span>{{ __('giya.passport.quests') }}</span></div>
    </div>

    <section class="pp-section" aria-labelledby="ppBadges">
        <h3 class="pp-h" id="ppBadges">{{ __('giya.passport.badges') }}</h3>
        <ul class="pp-badges">
            @foreach ($passport['badges'] as $b)
                <li @class(['pp-badge', 'is-earned' => $b['earned']])>
                    <span class="pp-badge-icon" aria-hidden="true"><i class="bi bi-{{ $b['earned'] ? $b['icon'] : 'lock-fill' }}"></i></span>
                    <span class="pp-badge-name">{{ __('giya.badge.'.$b['key'].'_t') }}</span>
                    <span class="pp-badge-sub">
                        @if ($b['earned'])
                            {{ __('giya.badge.'.$b['key'].'_b') }}
                        @else
                            {{ __('giya.passport.progress', ['have' => $b['have'], 'goal' => $b['goal']]) }}
                        @endif
                    </span>
                    @unless ($b['earned'])
                        <span class="pp-badge-bar" aria-hidden="true"><span style="width: {{ round($b['have'] / max(1, $b['goal']) * 100) }}%"></span></span>
                    @endunless
                </li>
            @endforeach
        </ul>
    </section>

    @if ($passport['events']->isNotEmpty() || $passport['eventsDone']->isNotEmpty())
        <section class="pp-section" aria-labelledby="ppEvents">
            <h3 class="pp-h" id="ppEvents">{{ __('giya.events.title') }}</h3>
            <ul class="pb-grid">
                @foreach ($passport['events'] as $e)
                    @continue($e['finished'])
                    <li>
                        <a class="pb-card is-event" href="{{ route('passport.event', $e['event']) }}">
                            <span class="pb-card-body">
                                <span class="pb-card-name">{{ $e['event']->title }}</span>
                                <span class="pb-card-sub">{{ __('giya.events.got_of', ['got' => $e['got'], 'need' => $e['need']]) }} · {{ __('giya.events.until', ['date' => $e['event']->ends_on->translatedFormat('M j')]) }}</span>
                                <span class="pb-bar" aria-hidden="true"><span style="width: {{ round($e['got'] / max(1, $e['need']) * 100) }}%"></span></span>
                            </span>
                            <span class="pb-card-seal">
                                @include('passport.seal', ['title' => $e['event']->title, 'place' => $e['event']->church->name ?? __('giya.events.any_place'), 'date' => null, 'glyph' => 'star', 'size' => 64, 'id' => 'pe'.$e['event']->id])
                            </span>
                        </a>
                    </li>
                @endforeach
                @foreach ($passport['eventsDone'] as $c)
                    <li>
                        <a class="pb-card is-event is-approved" href="{{ route('passport.event', $c->event) }}">
                            <span class="pb-card-body">
                                <span class="pb-card-name">{{ $c->event->title }}</span>
                                <span class="pb-card-sub">{{ __('giya.book.approved_on', ['date' => $c->completed_at->translatedFormat('M j, Y')]) }}</span>
                            </span>
                            <span class="pb-card-seal" style="transform: rotate(-7deg)">
                                @include('passport.seal', ['title' => $c->event->title, 'place' => $c->event->church->name ?? __('giya.events.any_place'), 'date' => $c->completed_at, 'glyph' => 'star', 'size' => 64, 'id' => 'pd'.$c->id])
                            </span>
                        </a>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <section class="pp-section" aria-labelledby="ppStamps">
        <div class="pp-h-row">
            <h3 class="pp-h" id="ppStamps">{{ __('giya.book.pages') }}</h3>
            <span class="pp-h-note">{{ __('giya.book.stamped_of', ['n' => $passport['stats']['stamps'], 'total' => $passport['pages']->count()]) }}</span>
        </div>
        <p class="pp-intro">{{ __('giya.book.pages_intro') }}</p>

        @if ($passport['pages']->isEmpty())
            <p class="pp-empty"><i class="bi bi-giya-pilgrim" aria-hidden="true"></i> {{ __('giya.passport.empty') }}</p>
        @else
            <ul class="pb-grid">
                @foreach ($passport['pages'] as $i => $p)
                    <li>
                        <a @class(['pb-card', 'is-approved' => $p['stamp']]) href="{{ route('passport.page', $p['church']) }}">
                            <img class="pb-card-photo" src="{{ $p['church']->imagePath() }}" alt="" loading="lazy">
                            <span class="pb-card-body">
                                <span class="pb-card-name">{{ $p['church']->name }}</span>
                                <span class="pb-card-sub">
                                    @if ($p['stamp'])
                                        {{ __('giya.book.approved_on', ['date' => $p['stamp']->stamped_at->translatedFormat('M j, Y')]) }}
                                    @else
                                        {{ __('giya.book.got_of', ['got' => $p['got'], 'need' => $p['need']]) }}
                                    @endif
                                </span>
                                @unless ($p['stamp'])
                                    <span class="pb-bar" aria-hidden="true"><span style="width: {{ round($p['got'] / max(1, $p['need']) * 100) }}%"></span></span>
                                @endunless
                            </span>
                            <span class="pb-card-seal" style="transform: rotate({{ [-10, 7, -5, 9, -8, 4][$i % 6] }}deg)">
                                @include('passport.seal', ['church' => $p['church'], 'stamp' => $p['stamp'], 'size' => 64, 'id' => 'g'.$p['church']->id])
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
