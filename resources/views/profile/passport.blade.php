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

    <section class="pp-section" aria-labelledby="ppStamps">
        <div class="pp-h-row">
            <h3 class="pp-h" id="ppStamps">{{ __('giya.passport.stamps') }}</h3>
            <span class="pp-h-note">{{ __('giya.passport.of_churches', ['n' => $passport['stamps']->count(), 'total' => $passport['stats']['churches']]) }}</span>
        </div>

        @if ($passport['stamps']->isEmpty())
            <p class="pp-empty"><i class="bi bi-giya-pilgrim" aria-hidden="true"></i> {{ __('giya.passport.empty') }}</p>
        @else
            <ul class="pp-stamps">
                @foreach ($passport['stamps'] as $i => $s)
                    <li class="pp-stamp">
                        <a href="{{ route('churches.show', $s['church']) }}">
                            <img src="{{ $s['church']->imagePath() }}" alt="" loading="lazy" style="transform: rotate({{ [-6, 4, -3, 5, -5, 3][$i % 6] }}deg)">
                            <span class="pp-stamp-name">{{ $s['church']->name }}</span>
                            <span class="pp-stamp-date">{{ $s['first']->translatedFormat('j M Y') }}</span>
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
