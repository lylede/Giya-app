{{--
    A wax seal for a stamp's kind, on the Stamps page cards: the seal's
    ink (violet trip, green Mass, gold event) with the mark pressed into it.
    $kind: trip, visita, mass, event, feast or admin.
--}}
@php $wk = match ($kind) { 'trip', 'visita' => 'trip', 'mass' => 'mass', 'feast' => 'feast', 'admin' => 'admin', default => 'event' }; @endphp
<svg class="wax-seal is-{{ $wk }}" viewBox="-30 -30 60 60" aria-hidden="true" focusable="false">
    <path class="wax-body" d="M0.0 -23.5Q6.7 -29.2 10.5 -21.7Q19.0 -23.8 18.1 -14.4Q26.6 -12.8 23.2 -5.3Q30.2 0.0 22.3 5.1Q26.4 12.7 18.8 15.0Q19.0 23.8 10.2 21.2Q6.7 29.2 0.0 23.2Q-6.6 28.9 -10.5 21.7Q-19.0 23.8 -18.0 14.3Q-26.5 12.8 -23.1 5.3Q-30.1 0.0 -23.3 -5.3Q-27.3 -13.1 -18.1 -14.4Q-18.4 -23.1 -10.2 -21.3Q-6.7 -29.2 -0.0 -23.5Z"/>
    <circle class="wax-ring" r="18"/>
    @switch($wk)
        @case('trip')
            <path class="wax-mark-line" stroke-width="2.4" d="M-7.5 8.5c0-3.4 3.4-4.6 7-4.6s7-1.8 7-5.2-3.4-4.6-6.4-4.6"/>
            <circle class="wax-mark" cx="-7.5" cy="8.5" r="2.3"/>
            <path class="wax-mark" d="M.6-13a4.2 4.2 0 0 1 4.2 4.2c0 3.1-4.2 6.8-4.2 6.8s-4.2-3.7-4.2-6.8A4.2 4.2 0 0 1 .6-13z"/>
            @break
        @case('mass')
            <circle class="wax-mark" cx="0" cy="-9" r="4.2"/>
            <path class="wax-mark-line" stroke="var(--wax)" style="stroke: var(--wax)" stroke-width="1.3" d="M0-11.4v4.8M-2.4-9h4.8"/>
            <path class="wax-mark" d="M-7.6-2.6H7.6c0 5.4-3.4 8.6-7.6 8.6s-7.6-3.2-7.6-8.6z"/>
            <path class="wax-mark" d="M-.9 5.4H.9v4.4H-.9z"/>
            <path class="wax-mark" d="M-5.4 12.8c1.4-1.8 3.3-2.8 5.4-2.8s4 1 5.4 2.8z"/>
            @break
        @case('feast')
            <path class="wax-mark" d="M0-14.5c2.6 2.8 3.9 4.9 3.9 6.8a3.9 3.9 0 0 1-7.8 0c0-1.9 1.3-4 3.9-6.8z"/>
            <path class="wax-mark" d="M-3.4-1.6h6.8v13h-6.8z"/>
            <path class="wax-mark" d="M-7 11.4h14v2.2H-7z"/>
            @break
        @default
            <path class="wax-mark" d="M0-14l3.3 7.6 8.2.7-6.2 5.4 1.9 8.1L0 3.5l-7.2 4.3 1.9-8.1-6.2-5.4 8.2-.7z"/>
    @endswitch
</svg>
