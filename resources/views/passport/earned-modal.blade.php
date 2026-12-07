{{--
    "You earned this stamp": shown once, on the next page a pilgrim opens
    after a church stamp is approved or a passport event is finished. The
    bell has the same news. Shown stamps are marked seen at once, so a
    reload does not show them again.
--}}
@php
    $earned = collect();
    if (auth()->check() && \App\Support\PassportBook::ready()
        && ! request()->routeIs('plan.quests.stamp', 'passport.page', 'passport.event')
        && ! (request()->routeIs('plan.show') && request()->boolean('rate'))) {
        try {
            $stamps = \App\Models\ChurchStamp::with('church')->where('user_id', auth()->id())->whereNull('seen_at')->get();
            $events = \App\Support\PassportEvents::ready()
                ? \App\Models\PassportEventCompletion::with('event.church')->approved()->where('user_id', auth()->id())->whereNull('seen_at')->get()
                : collect();

            foreach ($stamps as $s) {
                if ($s->church) {
                    $earned->push(['title' => $s->church->name, 'place' => $s->church->municipality ?: 'Cebu', 'date' => $s->stamped_at,
                        'glyph' => 'cross', 'url' => route('passport.page', $s->church), 'reward' => null]);
                }
            }
            foreach ($events as $c) {
                if ($c->event) {
                    $earned->push(['title' => $c->event->title, 'place' => $c->event->church->name ?? __('giya.events.any_place'), 'date' => $c->completed_at,
                        'glyph' => 'star', 'url' => route('passport.event', $c->event), 'reward' => $c->event->rewardLabel()]);
                }
            }

            \App\Models\ChurchStamp::whereIn('id', $stamps->pluck('id'))->update(['seen_at' => now()]);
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
                            @include('passport.seal', ['title' => $e['title'], 'place' => $e['place'], 'date' => $e['date'], 'glyph' => $e['glyph'], 'size' => $earned->count() > 1 ? 112 : 150, 'id' => 'earned'.$i])
                        </span>
                    @endforeach
                </div>
                <h2 class="earned-title" id="earnedTitle">{{ trans_choice('giya.book.earned_title', $earned->count(), ['count' => $earned->count()]) }}</h2>
                <p class="earned-lead">
                    @if ($earned->count() === 1)
                        {{ __('giya.book.earned_one', ['name' => $earned[0]['title']]) }}
                    @else
                        {{ $earned->pluck('title')->join(', ', ' '.__('giya.book.and').' ') }}
                    @endif
                </p>
                @foreach ($earned->whereNotNull('reward') as $e)
                    <p class="earned-reward"><i class="bi bi-gift" aria-hidden="true"></i> {{ __('giya.events.you_got', ['reward' => $e['reward']]) }}</p>
                @endforeach
                <div class="earned-actions">
                    <a class="btn btn-primary" href="{{ $earned->count() === 1 ? $earned[0]['url'] : route('profile').'#passport' }}">{{ __('giya.book.see_passport') }}</a>
                    <button type="button" class="btn btn-ghost" data-modal-close>{{ __('giya.common.close') }}</button>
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
