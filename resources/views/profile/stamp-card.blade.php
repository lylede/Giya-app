{{--
    The pilgrim stamp card (App\Support\StampCard), drawn like a café loyalty
    card. Stamps come from StampLedger: 2 for a finished trip with its
    quests, 1 for each passport event, 1 a day for Mass with a photo.
    Seven to a card; the seventh circle is the reward the admin set. A line
    from the Gospels goes with the latest Mass.
--}}
@php
    $sc = $stampCard;
    // A real rubber stamp never lands straight. Fixed per circle so the card
    // looks the same on every visit.
    $tilt = [-9, 6, -4, 10, -7, 3, -5];
    // Each stamp shows where it came from.
@endphp
<section class="stampcard" aria-labelledby="stampCardTitle">
    <div class="stampcard-head">
        <img src="{{ asset('images/logo/giya-logo.svg') }}" alt="" width="34" height="34">
        <div>
            <h2 class="stampcard-title" id="stampCardTitle">{{ __('giya.stamps.title') }}</h2>
            <p class="stampcard-how">{{ __('giya.stamps.how') }}</p>
        </div>
        <span class="stampcard-no">{{ __('giya.stamps.card_n', ['n' => $sc['card']]) }}</span>
    </div>

    <ol class="stampcard-row">
        @for ($i = 1; $i <= $sc['per_card']; $i++)
            @php
                $week = $sc['stamps'][$i - 1] ?? null;   // a CardStamp
                $isReward = $i === $sc['per_card'];
                $isNext = ! $week && $i === $sc['filled'] + 1;
            @endphp
            <li @class(['stampcard-slot', 'is-stamped' => $week, 'is-reward' => $isReward, 'is-next' => $isNext])>
                <span class="stampcard-circle"
                      @if ($week) title="{{ $week->what()['title'] }}, {{ $week->earned_at?->translatedFormat('M j') }}" @endif>
                    @if ($week)
                        {{-- The same seal as a church page, with the curly edge. A trip
                             stamp carries the itinerary's name, not a church's. --}}
                        @php $w = $week->what(); @endphp
                        <span class="stampcard-seal" style="transform:rotate({{ $tilt[$i - 1] }}deg)" aria-hidden="true">
                            @include('passport.seal', [
                                'title' => $w['title'],
                                'place' => $w['place'],
                                'date'  => $week->earned_at ?? now(),
                                'glyph' => $w['glyph'],
                                'sealWord' => __('giya.ledger.seal_'.$week->source),
                                'sealFill' => true,
                                'id'    => 'sc'.$week->id,
                            ])
                        </span>
                        <span class="visually-hidden">{{ __('giya.ledger.stamp_aria', ['n' => $i, 'what' => __('giya.ledger.src_'.$week->source), 'date' => $week->earned_at?->translatedFormat('M j')]) }}</span>
                    @elseif ($isReward)
                        <i class="bi bi-gift" aria-hidden="true"></i>
                        <span class="visually-hidden">{{ __('giya.stamps.empty_aria', ['n' => $i]) }}</span>
                    @else
                        <span class="visually-hidden">{{ __('giya.stamps.empty_aria', ['n' => $i]) }}</span>
                    @endif
                </span>
                @if ($isReward)
                    <span class="stampcard-label is-reward">{{ __('giya.stamps.reward') }}<br>{{ $sc['reward'] }}</span>
                @else
                    <span class="stampcard-label">{{ $i }}</span>
                @endif
            </li>
        @endfor
    </ol>

    {{-- How to earn: the three ways, each with what is done this week. --}}
    <ul class="stampcard-ways">
        <li @class(['sw-trip', 'is-done' => $sc['trip_done']])><i class="bi bi-giya-route" aria-hidden="true"></i> {{ __('giya.ledger.way_trip') }}</li>
        <li class="sw-event"><i class="bi bi-star-fill" aria-hidden="true"></i> {{ __('giya.ledger.way_event') }}</li>
        <li @class(['sw-mass', 'is-done' => $sc['stamped_now']])><i class="bi bi-giya-spires" aria-hidden="true"></i> {{ __('giya.ledger.way_mass') }}</li>
    </ul>

    <blockquote class="stampcard-verse">
        <p>{{ $sc['verse'][1] }}</p>
        <cite>{{ $sc['verse'][0] }}</cite>
    </blockquote>

    <div class="stampcard-foot">
        @if ($sc['given'] && $sc['filled'] === $sc['per_card'])
            <span class="stampcard-status is-done"><i class="bi bi-check-circle-fill" aria-hidden="true"></i> {{ __('giya.stamps.full', ['reward' => $sc['given']->label()]) }}</span>
        @elseif ($sc['stamped_now'])
            <span class="stampcard-status is-done"><i class="bi bi-check-circle-fill" aria-hidden="true"></i> {{ __('giya.stamps.stamped_week') }}</span>
        @elseif ($massOpen = \App\Models\MassCheckIn::open((int) auth()->id()))
            {{-- Checked in: collect when Mass ends. --}}
            @if ($massOpen->state() === 'collect')
                <a class="btn btn-primary btn-sm stampcard-mass" href="{{ route('mass.show') }}"><i class="bi bi-check-circle-fill" aria-hidden="true"></i> {{ __('giya.mass.collect_btn') }}</a>
            @else
                <a class="stampcard-status" href="{{ route('mass.show') }}"><i class="bi bi-hourglass-split" aria-hidden="true"></i> {{ __('giya.mass.wait_note', ['church' => $massOpen->church->name, 'time' => $massOpen->ends_at->timezone(config('app.timezone'))->format('g:i A')]) }}</a>
            @endif
        @else
            <a class="btn btn-primary btn-sm stampcard-mass" href="{{ route('mass.show') }}"><i class="bi bi-camera-fill" aria-hidden="true"></i> {{ __('giya.mass.button') }}</a>
        @endif
        <span class="stampcard-facts">
            <a class="stampcard-more" href="{{ route('profile.stamps') }}" onclick="if (window.GiyaProfile) { event.preventDefault(); GiyaProfile.show('stamps', document.querySelector('[data-tab=stamps]')); window.scrollTo({ top: 0, behavior: 'smooth' }); }">{{ __('giya.book.see_card') }} <i class="bi bi-chevron-right" aria-hidden="true"></i></a>
            @if ($sc['streak'] > 0)
                <span><i class="bi bi-giya-candle" aria-hidden="true"></i> {{ trans_choice('giya.stamps.streak', $sc['streak'], ['count' => $sc['streak']]) }}</span>
            @endif
            @if ($sc['completed'] > 0)
                <span><i class="bi bi-giya-tally" aria-hidden="true"></i> {{ trans_choice('giya.stamps.filled', $sc['completed'], ['count' => $sc['completed']]) }}</span>
            @endif
        </span>
    </div>
</section>
