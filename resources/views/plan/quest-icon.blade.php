{{--
    Drawn icons for the visit quests, in the same hand as the church
    page: a brown line drawing over a gold spot set slightly off.
    $kind: pray, candle, highlight, photo, flag (a church's own quest)
    or done (a brush-stroke check).
--}}
<svg class="svc-art quest-art" viewBox="0 0 48 48" aria-hidden="true" focusable="false">
@switch($kind)
    @case('pray')
        {{-- A rosary: a loop of beads, the centre medal and the cross. --}}
        <path class="svc-spot" d="M14 10c5-4 15-4 19 1s2 13-3 15-14 1-17-4-3-9 1-12z"/>
        @foreach ([[24,5],[29.4,6.2],[33.6,9.6],[35.4,14.6],[34,19.6],[30.2,23.4],[17.8,23.4],[14,19.6],[12.6,14.6],[14.4,9.6],[18.6,6.2]] as [$x, $y])
            <circle cx="{{ $x }}" cy="{{ $y }}" r="1.7"/>
        @endforeach
        <path d="M26 25.6c-.6.3-1.3.4-2 .4s-1.4-.1-2-.4"/>
        <circle cx="24" cy="28.4" r="2.2"/>
        <circle cx="24" cy="33.2" r="1.4"/>
        <path d="M24 35.6V45M20.4 39h7.2"/>
        @break
    @case('candle')
        {{-- A taper candle burning, wax running down one side. --}}
        <path class="svc-spot" d="M22 4c4 2 7 6 6 10s-4 6-7 5-4-4-3-8 2-6 4-7z"/>
        <path d="M24 5.5c2.6 2.8 4 5 4 7a4 4 0 0 1-8 0c0-2 1.4-4.2 4-7z"/>
        <path d="M24 12.5v2"/>
        <path d="M24 16.5v3"/>
        <path d="M19 19.5h10v19H19z"/>
        <path d="M19 22.5c1.6 0 1.6 4.4 3.2 4.4s1.4-4.4 2.8-4.4"/>
        <path d="M13.5 38.5h21c0 2.6-4.6 4.5-10.5 4.5s-10.5-1.9-10.5-4.5z"/>
        <path d="M33 31.5c2.4 0 4.4 1.4 4.4 3.2"/>
        @break
    @case('highlight')
        {{-- A glass held up to a church window. --}}
        <path class="svc-spot" d="M12 12c4-4 12-4 15 0s2 12-2 14-12 1-14-3-2-8 1-11z"/>
        <path d="M11 24V12a7 7 0 0 1 14 0v12z"/>
        <path d="M18 5v19M11 14.5h14"/>
        <circle cx="29" cy="28" r="8"/>
        <path d="M34.8 33.8L43 42"/>
        <path d="M25.4 25.2a4.4 4.4 0 0 1 3.8-1.8"/>
        @break
    @case('photo')
        {{-- A camera, with a little light from its lens. --}}
        <path class="svc-spot" d="M17 20c4-3 12-3 15 1s1 13-3 15-12 1-14-3-2-10 2-13z"/>
        <path d="M6.5 17.5h9l3-5h11l3 5h9v21h-35z"/>
        <circle cx="24" cy="27" r="7"/>
        <path d="M21 24.6a3.6 3.6 0 0 1 3-1.4"/>
        <path d="M36.5 22h2"/>
        @break
    @case('star')
        {{-- The star over Bethlehem: four long rays, four short. --}}
        <circle class="svc-spot" cx="26" cy="23" r="9"/>
        <path d="M24 4l2.6 15.4L40 22l-13.4 2.6L24 44l-2.6-19.4L8 22l13.4-2.6z"/>
        <path d="M17 15l3 3M31 15l-3 3M17 29l3-3M31 29l-3-3"/>
        @break
    @case('cross')
        {{-- A wooden cross standing on its mound. --}}
        <path class="svc-spot" d="M14 12c4-3 14-3 18 0s3 10-1 12-14 2-17-2-3-7 0-10z"/>
        <path d="M21.5 4.5h5v8h8v5h-8v22h-5v-22h-8v-5h8z"/>
        <path d="M24 7.5v3M23.4 20.5v6M24.6 30v5"/>
        <path d="M9 44c4-3.6 9-5 15-5s11 1.4 15 5"/>
        @break
    @case('priest')
        {{-- A priest, his collar and stole. --}}
        <circle class="svc-spot" cx="26" cy="15" r="8"/>
        <circle cx="24" cy="14" r="6.4"/>
        <path d="M9.5 43c0-10 6.4-17.4 14.5-17.4S38.5 33 38.5 43"/>
        <path d="M22.4 25.8h3.2v3.2h-3.2z"/>
        <path d="M19.6 27l-2.4 16M28.4 27l2.4 16"/>
        <path d="M17.8 37.5h2.4M19 36.3v2.4M27.8 37.5h2.4M29 36.3v2.4"/>
        @break
    @case('bell')
        {{-- A church bell ringing. --}}
        <path class="svc-spot" d="M16 18c3-5 12-6 16-2s3 14-1 17-13 2-15-3-2-8 0-12z"/>
        <path d="M18 9.5h12M24 9.5v4"/>
        <path d="M13.5 34.5c2-2.2 2.6-5.6 2.6-11.5a7.9 7.9 0 0 1 15.8 0c0 5.9.6 9.3 2.6 11.5z"/>
        <path d="M11.5 34.5h25"/>
        <circle cx="24" cy="38.4" r="2.4"/>
        <path d="M8.6 19c-2.4 3.6-2.4 8.4 0 12M39.4 19c2.4 3.6 2.4 8.4 0 12"/>
        @break
    @case('done')
        {{-- A brush-stroke check. --}}
        <path class="svc-spot" d="M10 22c3-6 11-9 18-7s12 8 10 14-9 9-16 8-15-8-12-15z"/>
        <path class="quest-check" d="M9.6 25.6c1.8-.9 3.8-.4 5.6 1.4 1.4 1.4 2.6 3 3.6 4.8 4.4-8 10.6-15.4 19-21.2 1.2-.8 2.2.4 1.4 1.4-7 7.2-12.6 15.4-16.6 24.6-.8 1.8-3 1.8-4 .2-2-3.2-4.6-6.6-8.4-8.6-1-.6-1.2-2.2-.6-2.6z"/>
        @break
    @default
        {{-- A pilgrim's staff with its pennant, for a church's own quest. --}}
        <path class="svc-spot" d="M16 8c5-3 15-2 18 2s0 11-5 12-13 0-15-4-2-8 2-10z"/>
        <path d="M16 6v38"/>
        <path d="M16 8c4-1.6 8-1.6 12 .8s8 2.4 12 .8v11.6c-4 1.6-8 1.6-12-.8s-8-2.4-12-.8"/>
        <path d="M27 11.5v4M25 13.5h4"/>
        <path d="M13 44h6"/>
@endswitch
</svg>
