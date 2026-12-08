{{--
    Drawn icons for a church's guidelines, in the same hand as the
    services: a brown line drawing over a gold spot set slightly off.
    $kind: modest, quiet, photos, time, food, praying or offerings.
--}}
<svg class="svc-art" viewBox="0 0 48 48" aria-hidden="true" focusable="false">
@switch($kind)
    @case('modest')
        {{-- A dress with sleeves, below the knee, on its hanger. --}}
        <path class="svc-spot" d="M17 24c4-3 12-3 15 1s2 12-1 15-13 2-15-2-2-11 1-14z"/>
        <path d="M24 10.5V9a2.4 2.4 0 1 0-2.4-2.4"/>
        <path d="M24 10.5L11 16.5h26z"/>
        <path d="M19 16.5l-5 5.5 3.4 2.4 2.2-2.4-.6 6.2L14.5 41.5h19l-4.5-13.3-.6-6.2 2.2 2.4 3.4-2.4-5-5.5"/>
        <path d="M21 16.5c.6 1.8 1.6 2.6 3 2.6s2.4-.8 3-2.6"/>
        <path d="M19 28.2h10"/>
        @break
    @case('quiet')
        {{-- A phone set to silent. --}}
        <path class="svc-spot" d="M15 14c5-3 14-3 17 1s2 14-2 17-13 2-15-2-4-13 0-16z"/>
        <rect x="14.5" y="5.5" width="19" height="37" rx="3.4"/>
        <path d="M21.5 9h5M22.5 38.5h3"/>
        <path d="M19.8 27.5c1-1 1.2-2.4 1.2-4.2a3 3 0 0 1 6 0c0 1.8.2 3.2 1.2 4.2z"/>
        <path d="M23 29.6a1.2 1.2 0 0 0 2 0"/>
        <path d="M18.5 17.5l11 14"/>
        @break
    @case('photos')
        {{-- A camera, its flash turned off. --}}
        <path class="svc-spot" d="M17 20c4-3 12-3 15 1s1 13-3 15-12 1-14-3-2-10 2-13z"/>
        <path d="M6.5 17.5h9l3-5h11l3 5h9v21h-35z"/>
        <circle cx="24" cy="27" r="7"/>
        <circle cx="24" cy="27" r="3"/>
        <path d="M37 22.5h.01"/>
        <path d="M39.5 4.5l-3 5h3.4l-2.6 4.6"/>
        <path d="M34.5 4.5l8.5 9.5"/>
        @break
    @case('time')
        {{-- A church tower clock, a few minutes before the hour. --}}
        <circle class="svc-spot" cx="26" cy="28" r="10"/>
        <path d="M14 42V18l10-9 10 9v24"/>
        <path d="M24 4v5M22 6h4"/>
        <circle cx="24" cy="26" r="7"/>
        <path d="M24 21.5v4.5l-2.6-2.4"/>
        <path d="M24 19.6v.01M30.4 26h-.01M24 32.4v-.01M17.6 26h.01"/>
        <path d="M20.5 42v-4.5a3.5 3.5 0 0 1 7 0V42"/>
        <path d="M10 42h28"/>
        @break
    @case('food')
        {{-- A cup with a straw: drinks stay outside. --}}
        <path class="svc-spot" d="M17 24c3-4 11-4 14 0s2 12-2 14-11 1-13-3-2-8 1-11z"/>
        <path d="M15.5 17.5h17l-2.2 24H17.7z"/>
        <path d="M14 13.5h20v4H14z"/>
        <path d="M25.5 13.5l2.4-8.5 3.6-1"/>
        <path d="M16.4 26h15.2"/>
        <path d="M9 41L39 9"/>
        @break
    @case('praying')
        {{-- Hands joined in prayer, a rosary hanging from them. --}}
        <path class="svc-spot" d="M17 12c4-4 11-3 13 2s2 13-2 16-11 2-13-3-2-11 2-15z"/>
        <path d="M24 34.5V12.5c0-3 1.4-5 3-5s2.6 1.6 2.6 4.4l.6 11.6 4.4 5.6c.8 1 .8 2.4-.2 3.2l-3.6 3.4H24"/>
        <path d="M24 34.5V12.5c0-3-1.4-5-3-5s-2.6 1.6-2.6 4.4l-.6 11.6-4.4 5.6c-.8 1-.8 2.4.2 3.2l3.6 3.4H24"/>
        <path d="M17.2 35.2l-2.6 6.3h18.8l-2.6-6.3"/>
        <path d="M27.6 20c1 1.6 1.6 3.6 1.6 6M20.4 20c-1 1.6-1.6 3.6-1.6 6"/>
        <path d="M24 34.5v1.5"/>
        <circle cx="24" cy="44" r=".9"/>
        <path d="M21.6 41.5l2.4 1.6 2.4-1.6"/>
        @break
    @default
        {{-- Votive candles in their rack, and the offering box. --}}
        <path class="svc-spot" d="M8 18c3-4 10-4 13-1s3 10 0 12-10 2-12-1-3-7-1-10z"/>
        <path d="M11 13.5c1.3 1.4 2 2.5 2 3.5a2 2 0 0 1-4 0c0-1 .7-2.1 2-3.5zM19 13.5c1.3 1.4 2 2.5 2 3.5a2 2 0 0 1-4 0c0-1 .7-2.1 2-3.5z"/>
        <path d="M8.5 21.5h5v6h-5zM16.5 21.5h5v6h-5z"/>
        <path d="M5 27.5h20M7 27.5v14M23 27.5v14M5 41.5h20"/>
        <path d="M29.5 26.5h13v15h-13z"/>
        <path d="M33 30.5h6"/>
        <path d="M36 35v3M34.5 36.5h3"/>
        <circle cx="36" cy="17" r="3"/>
        <path d="M36 14.2v5.6M31.5 13l-1.6-1.6M40.5 13l1.6-1.6M36 22v2"/>
@endswitch
</svg>
