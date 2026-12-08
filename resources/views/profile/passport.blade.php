{{--
    The Pilgrim Passport on Profile Overview: one list of stamps (each
    itinerary or Visita Iglesia by its name, each event, each Mass;
    earned first) and the visit photos. The counts are in
    the profile header. The milestone badges are in
    Pilgrim Achievements. PilgrimPassport works it
    all out from the visits and quests, so it can never disagree with them.
--}}
<div class="pp">
    <div class="pp-head">
        <h2 class="pp-title">{{ __('giya.profile.my_stamps') }}</h2>
        <p class="pp-intro">{{ __('giya.book.stamps_intro') }}</p>
    </div>

    @php
        /* One list of what earned stamps: each itinerary or Visita Iglesia
           (named after the trip, never per church), each event and each
           Mass. Earned first, newest first; then what is under way. */
        $tilts = [-10, 7, -5, 9, -8, 4];
        $items = collect();
        foreach ($passport['ledger']->groupBy(fn ($s) => $s->source === 'mass' ? 'mass'.$s->id : $s->source.$s->source_id) as $group) {
            $first = $group->first();
            $w = $first->what();
            $items->push([
                'kind'   => $w['kind'],
                'url'    => $w['url'],
                'name'   => $first->source === 'mass' ? $w['place'] : $w['title'],
                'earned' => $group->max('earned_at'),
                'count'  => $group->count(),
                'sub'    => '',
                'pct'    => 100,
                'seal'   => ['title' => $w['title'], 'place' => $w['place'], 'date' => $first->earned_at, 'glyph' => $w['glyph'], 'sealWord' => __('giya.ledger.seal_'.$first->source), 'id' => 'ms'.$first->id],
            ]);
        }
        foreach ($passport['trips'] as $t) {
            $need = max(\App\Support\StampLedger::TRIP_MIN_CHURCHES, $t['status']['churches']);
            $done = $t['status']['churches'] - count($t['status']['missing']);
            $visita = $t['trip']->type === 'Visita Iglesia';
            $items->push([
                'kind'   => $visita ? 'visita' : 'trip',
                'url'    => route('plan.show', $t['trip']),
                'name'   => $t['trip']->name,
                'earned' => null,
                'count'  => 0,
                'sub'    => __('giya.book.trip_progress', ['done' => $done, 'need' => $need]),
                'pct'    => round($done / max(1, $need) * 100),
                'seal'   => ['title' => $t['trip']->name, 'place' => __($visita ? 'giya.book.kind_visita' : 'giya.book.kind_trip'), 'date' => null, 'glyph' => 'route', 'id' => 'mt'.$t['trip']->id],
            ]);
        }
        foreach ($passport['events'] as $e) {
            if ($e['finished']) continue;   // waiting or sent back: listed under "Waiting and sent back"
            $items->push([
                'kind'   => $e['event']->isFeast() ? 'feast' : 'event',
                'url'    => route('passport.event', $e['event']),
                'name'   => $e['event']->title,
                'earned' => null,
                'count'  => 0,
                'sub'    => __('giya.events.got_of', ['got' => $e['got'], 'need' => $e['need']]).', '.__('giya.events.until', ['date' => $e['event']->ends_on->translatedFormat('M j')]),
                'pct'    => round($e['got'] / max(1, $e['need']) * 100),
                'seal'   => ['title' => $e['event']->title, 'place' => $e['event']->church->name ?? __('giya.events.any_place'), 'date' => null, 'glyph' => 'star', 'id' => 'pe'.$e['event']->id],
            ]);
        }
        $earnedCount = $passport['ledger']->count();
        $items = $items->whereNotNull('earned')->sortByDesc(fn ($i) => $i['earned']->timestamp)
            ->concat($items->whereNull('earned'))->values();
        $icon = ['trip' => 'giya-route', 'visita' => 'giya-route', 'event' => 'star-fill', 'feast' => 'giya-candle', 'mass' => 'giya-spires', 'admin' => 'gift'];
        $kindLabel = ['trip' => 'giya.book.kind_trip', 'visita' => 'giya.book.kind_visita', 'event' => 'giya.book.kind_event', 'feast' => 'giya.book.kind_feast', 'mass' => 'giya.book.kind_mass', 'admin' => 'giya.book.kind_admin'];
    @endphp

    <section class="pp-section" aria-labelledby="ppStamps">
        <div class="pp-h-row">
            <h3 class="pp-h" id="ppStamps">{{ __('giya.book.my_stamps') }}</h3>
            @if ($items->isNotEmpty())
                <span class="pp-h-note">{{ trans_choice('giya.book.trip_stamps', $earnedCount, ['count' => $earnedCount]) }}</span>
            @endif
        </div>

        @if ($items->isEmpty())
            <p class="pp-empty"><i class="bi bi-giya-pilgrim" aria-hidden="true"></i> {{ __('giya.passport.empty') }}</p>
        @else
            <ul class="pb-grid">
                @foreach ($items as $i => $it)
                    <li>
                        <a @class(['pb-card', 'is-event' => $it['kind'] === 'event', 'is-approved' => $it['earned']]) @if ($it['url']) href="{{ $it['url'] }}" @endif>
                            <span class="pb-card-icon is-wax" aria-hidden="true">@include('passport.wax', ['kind' => $it['kind']])</span>
                            <span class="pb-card-body">
                                <span class="pb-card-kind">{{ __($kindLabel[$it['kind']]) }}@if ($it['count'] > 1), {{ trans_choice('giya.book.trip_stamps', $it['count'], ['count' => $it['count']]) }}@endif</span>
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

    {{-- What full cards gave: a certificate to print, a title, Premium. --}}
    @php
        $me = auth()->user();
        $frames = \App\Support\PilgrimFrame::earned($me->id);
        $shown = \App\Support\PilgrimFrame::for($me);
        $goldCard = \App\Support\PilgrimFrame::goldCard();
    @endphp
    <section class="pp-section" aria-labelledby="myRewards">
        <h3 class="pp-h" id="myRewards">{{ __('giya.book.rewards') }}</h3>

        {{-- The three frames for the profile photo: which are earned, and how to earn the rest. --}}
        <ul class="pf-frames" aria-label="{{ __('giya.frames.title') }}">
            @foreach (\App\Support\PilgrimFrame::FINISHES as $finish)
                <li @class(['pf-frame', 'is-earned' => $frames[$finish], 'is-shown' => $shown === $finish])>
                    @include('profile.gold-frame', ['user' => $me, 'finish' => $finish, 'mini' => true, 'fid' => 'gfR'])
                    <b>{{ __('giya.frames.'.$finish) }}</b>
                    <span>
                        @if ($shown === $finish)
                            {{ __('giya.frames.on_photo') }}
                        @elseif ($frames[$finish])
                            {{ __('giya.frames.earned') }}
                        @else
                            {{ match ($finish) {
                                'silver'  => __('giya.frames.silver_how', ['n' => \App\Support\PilgrimFrame::SILVER_CARDS]),
                                'gold'    => $goldCard ? __('giya.frames.gold_how', ['n' => $goldCard]) : __('giya.frames.gold_how_any'),
                                'jubilee' => __('giya.frames.jubilee_how'),
                            } }}
                        @endif
                    </span>
                </li>
            @endforeach
        </ul>

        @if ($passport['rewards']->isNotEmpty())
            <ul class="sh-list">
                @foreach ($passport['rewards'] as $r)
                    <li class="sh-row is-reward">
                        @if ($r->type === 'frame')
                            <span class="sh-icon is-frame" aria-hidden="true">@include('profile.gold-frame', ['user' => $me, 'finish' => 'gold', 'mini' => true, 'fid' => 'gfRw'.$r->id])</span>
                        @else
                        <span class="sh-icon" aria-hidden="true"><i class="bi bi-{{ ['certificate' => 'award-fill', 'itinerary' => 'giya-route', 'discount' => 'giya-payment'][$r->type] ?? 'gem' }}"></i></span>
                        @endif
                        <span class="sh-text">
                            <b>{{ $r->label() }}</b>
                            <span>{{ __('giya.stamps.card_n', ['n' => $r->card_number]) }}, {{ $r->granted_at?->translatedFormat('M j, Y') }}</span>
                        </span>
                        @if ($r->type === 'certificate')
                            <a class="btn btn-outline btn-sm" href="{{ route('rewards.certificate', $r) }}">{{ __('giya.book.reward_view') }}</a>
                        @elseif ($r->type === 'frame')
                            <span class="sh-note">{{ __('giya.book.reward_title') }}</span>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    {{-- What is waiting for an administrator, or came back with a note. --}}
    @if ($passport['submissions']->isNotEmpty())
        <section class="pp-section" aria-labelledby="ppSubs">
            <h3 class="pp-h" id="ppSubs">{{ __('giya.book.submissions') }}</h3>
            <ul class="sh-list">
                @foreach ($passport['submissions'] as $sub)
                    <li @class(['sh-row', 'is-no' => $sub['state'] === 'Rejected'])>
                        <span class="sh-icon" aria-hidden="true"><i class="bi {{ $sub['state'] === 'Rejected' ? 'bi-arrow-counterclockwise' : 'bi-hourglass-split' }}"></i></span>
                        <a class="sh-text" href="{{ $sub['url'] }}">
                            <b>{{ $sub['title'] }}</b>
                            <span>
                                @if ($sub['kind'] === 'event')
                                    {{ $sub['state'] === 'Pending' ? __('giya.book.sub_event_wait') : __('giya.book.sub_event_no', ['note' => $sub['note'] ?: __('giya.events.rejected_how')]) }}
                                @else
                                    {{ $sub['state'] === 'Pending' ? __('giya.book.sub_story_wait') : __('giya.book.sub_story_no') }}
                                @endif
                            </span>
                        </a>
                        <i class="bi bi-chevron-right sh-go" aria-hidden="true"></i>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    {{-- Every card stamp, newest first: earned, given by hand, or removed (with why). --}}
    <section class="pp-section" aria-labelledby="stampHistory" id="stampHistoryBox">
        <div class="pp-h-row">
            <h3 class="pp-h" id="stampHistory">{{ __('giya.book.history') }}</h3>
            @if ($passport['history']->isNotEmpty())
                <span class="pp-h-note">{{ trans_choice('giya.book.trip_stamps', $passport['history']->whereNull('revoked_at')->count(), ['count' => $passport['history']->whereNull('revoked_at')->count()]) }}</span>
            @endif
        </div>
        @if ($passport['history']->isEmpty())
            <p class="pp-empty">{{ __('giya.book.history_empty') }}</p>
        @else
            <ul class="sh-list">
                @foreach ($passport['history'] as $n => $h)
                    @php $w = $h->what(); @endphp
                    <li @class(['sh-row', 'is-removed' => $h->revoked_at, 'is-extra' => $n >= 8])>
                        <span class="sh-icon" aria-hidden="true"><i class="bi bi-{{ $icon[$w['kind']] ?? 'star-fill' }}"></i></span>
                        <span class="sh-text">
                            <b>{{ $h->source === 'mass' ? $w['place'] : $w['title'] }}</b>
                            <span>
                                {{ __($kindLabel[$w['kind']] ?? 'giya.book.kind_event') }}, {{ $h->earned_at?->translatedFormat('M j, Y') }}
                            </span>
                            @if ($h->revoked_at)<span class="sh-why">{{ __('giya.book.removed', ['reason' => $h->revoked_reason]) }}</span>@endif
                        </span>
                        <span class="sh-amount">{{ $h->revoked_at ? '0' : '+1' }}</span>
                    </li>
                @endforeach
            </ul>
            @if ($passport['history']->count() > 8)
                <button type="button" class="pp-more" onclick="this.previousElementSibling.classList.add('is-all'); this.remove()">{{ __('giya.book.history_more', ['count' => $passport['history']->count()]) }}</button>
            @endif
        @endif
    </section>

    @if ($passport['photos']->isNotEmpty())
        <section class="pp-section" aria-labelledby="ppPhotos">
            <div class="pp-h-row">
                <h3 class="pp-h" id="ppPhotos">{{ __('giya.passport.photos') }}</h3>
                <span class="pp-h-note">{{ trans_choice('giya.photos.count', $passport['photos']->count(), ['count' => $passport['photos']->count()]) }}</span>
            </div>
            {{-- The pilgrim's own photos: open one full size, or remove it (the quest stays done). --}}
            <ul class="pp-photos" id="ppPhotoList">
                @foreach ($passport['photos'] as $n => $p)
                    <li @class(['is-extra' => $n >= 12])>
                        <a href="{{ $p->photo() }}" target="_blank" rel="noopener"><img src="{{ $p->photo() }}" alt="{{ $p->church?->name }}" loading="lazy"></a>
                        <span>{{ $p->church?->name }}</span>
                        <form method="POST" action="{{ route('profile.photos.remove', $p) }}" class="pp-photo-del"
                              data-confirm-title="{{ __('giya.photos.remove_q') }}" data-confirm="{{ __('giya.photos.remove_body') }}" data-confirm-ok="{{ __('giya.photos.remove') }}">
                            @csrf @method('DELETE')
                            <button type="submit" aria-label="{{ __('giya.photos.remove') }}: {{ $p->church?->name }}" title="{{ __('giya.photos.remove') }}"><i class="bi bi-trash3" aria-hidden="true"></i></button>
                        </form>
                    </li>
                @endforeach
            </ul>
            @if ($passport['photos']->count() > 12)
                <button type="button" class="pp-more" onclick="document.getElementById('ppPhotoList').classList.add('is-all'); this.remove()">{{ __('giya.book.history_more', ['count' => $passport['photos']->count()]) }}</button>
            @endif
        </section>
    @endif
</div>
