{{--
    "You earned a stamp!": shown once, on the next page a pilgrim opens after
    a trip of 4 or more churches gives its 2 stamps (on the trip's map, right
    after the last church, before the end-of-trip window), an event is
    approved, or an administrator gives stamps. Not for single churches. The
    bell has the same news. Shown stamps are marked seen at once, so a
    reload does not show them again.
--}}
@php
    $earned = collect();
    if (auth()->check() && \App\Support\PassportBook::ready()
        && ! request()->routeIs('plan.quests.stamp', 'passport.page', 'passport.event')) {
        try {
            /* Card stamps not seen yet: a finished trip's two (named after the
               trip, not its churches) and stamps given by hand. Church stamps
               no longer show this window. */
            $cards = \App\Support\StampLedger::ready()
                ? \App\Models\CardStamp::kept()->where('user_id', auth()->id())->whereNull('seen_at')
                    ->whereIn('source', ['trip', 'admin'])->orderBy('earned_at')->get()
                : collect();
            $events = \App\Support\PassportEvents::ready()
                ? \App\Models\PassportEventCompletion::with('event.church')->approved()->where('user_id', auth()->id())->whereNull('seen_at')->get()
                : collect();

            foreach ($cards->groupBy(fn ($c) => $c->source.$c->source_id) as $group) {
                $w = $group->first()->what();
                $earned->push(['title' => $w['title'], 'place' => $w['place'], 'date' => $group->first()->earned_at,
                    'glyph' => $w['glyph'], 'word' => __('giya.ledger.seal_'.$group->first()->source),
                    'url' => $w['url'] ?? route('profile.stamps'), 'reward' => null, 'count' => $group->count(), 'source' => $group->first()->source]);
            }
            foreach ($events as $c) {
                if ($c->event) {
                    $earned->push(['title' => $c->event->title, 'place' => $c->event->church->name ?? __('giya.events.any_place'), 'date' => $c->completed_at,
                        'glyph' => 'star', 'word' => null, 'url' => route('passport.event', $c->event), 'reward' => $c->event->rewardLabel(),
                        'count' => (int) ($c->event->stamps ?? 1), 'source' => 'event']);
                }
            }

            if ($cards->isNotEmpty()) {
                \App\Models\CardStamp::whereIn('id', $cards->pluck('id'))->update(['seen_at' => now()]);
            }
            if ($events->isNotEmpty()) {
                \App\Models\PassportEventCompletion::whereIn('id', $events->pluck('id'))->update(['seen_at' => now()]);
            }
        } catch (\Throwable $e) {
            report($e);
            $earned = collect();
        }
    }
@endphp
@if ($earned->isNotEmpty())
    <div class="modal" id="earnedModal" tabindex="-1" aria-hidden="true" aria-labelledby="earnedTitle">
        <div class="modal-dialog">
            <div class="modal-content earned-modal">
                <div class="earned-seals">
                    @foreach ($earned->take(3) as $i => $e)
                        <span class="earned-seal" style="--tilt: {{ [-9, 6, -4][$i] }}deg; --delay: {{ $i * 160 }}ms">
                            @include('passport.seal', ['title' => $e['title'], 'place' => $e['place'], 'date' => $e['date'], 'glyph' => $e['glyph'], 'sealWord' => $e['word'], 'size' => $earned->count() > 1 ? 112 : 150, 'id' => 'earned'.$i])
                        </span>
                    @endforeach
                </div>
                <h2 class="earned-title" id="earnedTitle">{{ trans_choice('giya.book.earned_title', $earned->sum('count'), ['count' => $earned->sum('count')]) }}</h2>
                <p class="earned-lead">
                    @if ($earned->count() === 1 && $earned[0]['source'] === 'trip')
                        {{ trans_choice('giya.book.earned_trip', $earned[0]['count'], ['name' => $earned[0]['title'], 'count' => $earned[0]['count']]) }}
                    @elseif ($earned->count() === 1)
                        {{ trans_choice('giya.book.earned_card', $earned[0]['count'], ['name' => $earned[0]['title'], 'count' => $earned[0]['count']]) }}
                    @else
                        {{ $earned->pluck('title')->join(', ', ' '.__('giya.book.and').' ') }}
                    @endif
                </p>
                @foreach ($earned->whereNotNull('reward') as $e)
                    <p class="earned-reward"><i class="bi bi-gift" aria-hidden="true"></i> {{ __('giya.events.you_got', ['reward' => $e['reward']]) }}</p>
                @endforeach
                <div class="earned-actions">
                    @if (request()->routeIs('plan.show'))
                        {{-- On the trip's map: carry on to the end-of-trip window. --}}
                        <button type="button" class="btn btn-primary" data-modal-close>{{ __('giya.hub.continue') }}</button>
                        <a class="btn btn-ghost" href="{{ route('profile.stamps') }}">{{ __('giya.book.see_card') }}</a>
                    @else
                        <a class="btn btn-primary" href="{{ route('profile.stamps') }}">{{ __('giya.book.see_card') }}</a>
                        <button type="button" class="btn btn-ghost" data-modal-close>{{ __('giya.common.close') }}</button>
                    @endif
                </div>
            </div>
        </div>
    </div>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            setTimeout(function () { if (window.GiyaUI) GiyaUI.Modal.open('earnedModal'); }, 400);
        });
    </script>
@endif
