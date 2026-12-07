{{--
    The pilgrim stamp card (App\Support\StampCard), drawn like a café loyalty
    card: one stamp for each weekend at Sunday Mass, seven to a card, the
    seventh circle is the reward the admin set. A line from the Gospels
    goes with the latest stamp.
--}}
@php
    $sc = $stampCard;
    // A real rubber stamp never lands straight. Fixed per circle so the card
    // looks the same on every visit.
    $tilt = [-9, 6, -4, 10, -7, 3, -5];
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
                $week = $sc['stamps'][$i - 1] ?? null;
                $isReward = $i === $sc['per_card'];
                $isNext = ! $week && $i === $sc['filled'] + 1 && ! $sc['stamped_now'];
            @endphp
            <li @class(['stampcard-slot', 'is-stamped' => $week, 'is-reward' => $isReward, 'is-next' => $isNext])>
                <span class="stampcard-circle"
                      @if ($week) title="{{ __('giya.stamps.week_of', ['date' => $week->format('M j')]) }}" @endif>
                    @if ($week)
                        <i class="bi bi-giya-spires" style="transform:rotate({{ $tilt[$i - 1] }}deg)" aria-hidden="true"></i>
                        <span class="visually-hidden">{{ __('giya.stamps.stamp_aria', ['n' => $i, 'date' => $week->format('M j')]) }}</span>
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

    <blockquote class="stampcard-verse">
        <p>{{ $sc['verse'][1] }}</p>
        <cite>{{ $sc['verse'][0] }}</cite>
    </blockquote>

    <div class="stampcard-foot">
        @if ($sc['given'] && $sc['filled'] === $sc['per_card'])
            <span class="stampcard-status is-done"><i class="bi bi-check-circle-fill" aria-hidden="true"></i> {{ __('giya.stamps.full', ['reward' => $sc['given']->label()]) }}</span>
        @elseif ($sc['stamped_now'])
            <span class="stampcard-status is-done"><i class="bi bi-check-circle-fill" aria-hidden="true"></i> {{ __('giya.stamps.stamped_week') }}</span>
        @else
            <span class="stampcard-status">{{ __('giya.stamps.need_week', ['day' => $sc['ends']->translatedFormat('l, M j')]) }}</span>
        @endif
        <span class="stampcard-facts">
            @if ($sc['streak'] > 0)
                <span><i class="bi bi-giya-candle" aria-hidden="true"></i> {{ trans_choice('giya.stamps.streak', $sc['streak'], ['count' => $sc['streak']]) }}</span>
            @endif
            @if ($sc['completed'] > 0)
                <span><i class="bi bi-giya-tally" aria-hidden="true"></i> {{ trans_choice('giya.stamps.filled', $sc['completed'], ['count' => $sc['completed']]) }}</span>
            @endif
        </span>
    </div>
</section>
