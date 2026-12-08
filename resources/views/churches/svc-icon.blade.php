{{--
    Drawn icons for the sacraments and services, one per kind: a brown line
    drawing over a gold spot set slightly off, like a two-colour print.
    $kind (baptism, confirmation, wedding, ...), $uid (unique on the page).
--}}
@php $uid = $uid ?? $kind; @endphp
<svg class="svc-art" viewBox="0 0 48 48" aria-hidden="true" focusable="false">
@switch($kind)
    @case('baptism')
        {{-- A scallop shell tipped to pour, three drops falling. --}}
        <path class="svc-spot" d="M27 30c6-1 12 3 12 9s-6 7-11 6-9-4-8-9 2-5 7-6z"/>
        <g transform="rotate(-16 24 24) translate(-2 -1)">
            <path d="M20.0 32.0 L6.1 24.5 Q5.1 19.3 10.2 18.0 Q11.3 12.8 16.5 13.6 Q19.5 9.3 24.0 12.0 Q28.5 9.3 31.5 13.6 Q36.7 12.8 37.8 18.0 Q42.9 19.3 41.9 24.5 L28.0 32.0 Z"/>
            <path d="M21.4 29.4 L10.8 22.9 M22.3 28.5 L15.1 18.3 M23.4 28.1 L20.9 15.8 M24.6 28.1 L27.1 15.8 M25.7 28.5 L32.9 18.3 M26.6 29.4 L37.2 22.9"/>
            <path d="M20 32 L28 32 L26.5 35 L21.5 35 Z"/>
        </g>
        <path d="M36.5 29.5c1.2 1.7 2 2.9 2 3.9a2 2 0 0 1-4 0c0-1 .8-2.2 2-3.9z"/>
        <path d="M32 36.5c1 1.4 1.6 2.4 1.6 3.2a1.6 1.6 0 0 1-3.2 0c0-.8.6-1.8 1.6-3.2z"/>
        <path d="M39 38.5c.8 1.1 1.3 1.9 1.3 2.5a1.3 1.3 0 0 1-2.6 0c0-.6.5-1.4 1.3-2.5z"/>
        @break
    @case('confirmation')
        {{-- The dove of the Holy Spirit, coming down with a ray of light. --}}
        <path class="svc-spot" d="M10 30c2-6 9-9 16-8s12 6 11 11-7 8-14 7-15-4-13-10z"/>
        <path d="M8.5 27.5l3.6-1.2c.8-2.8 3.6-4 6-2.6 4 2.4 9.4 3.6 15.4 3.2l6.5-2.4-1.6 5 2.6 3.8-8.2-1.4c-6 .4-13.6-.6-17.4-3.6l-3.6 1.4z"/>
        <path d="M18.5 24.6c.4-7.4 5.4-13.6 14.6-16.6-1 2.6-1.2 5-.6 7.4-2.4 1.6-3.8 4.6-3.8 9.4"/>
        <path d="M21.6 21.6c2-4.6 5.4-7.6 9.6-9.4M24.6 25.2c1-3.4 2.6-5.8 5-7.4"/>
        <path d="M14.6 25.2h.01"/>
        <path d="M6 6l5.5 6.5M4 13l5 3"/>
        @break
    @case('first_communion')
        {{-- A chalice with the host above it. --}}
        <circle class="svc-spot" cx="26" cy="13" r="8.5"/>
        <circle cx="24" cy="11.5" r="6"/>
        <path d="M24 8.5v6M21 11.5h6"/>
        <path d="M13.5 21h21c0 6.4-4.6 11-10.5 11s-10.5-4.6-10.5-11z"/>
        <path d="M24 32v6.5M17 42c1.6-2.4 4-3.5 7-3.5s5.4 1.1 7 3.5z"/>
        <path d="M17.5 24.5c.8 2.4 2.6 4 4.6 4.6"/>
        @break
    @case('wedding')
        {{-- Two rings linked, a small stone on one. --}}
        <mask id="svcRingA{{ $uid }}"><rect width="48" height="48" fill="#fff"/><circle cx="24" cy="36" r="2.6" fill="#000"/></mask>
        <mask id="svcRingB{{ $uid }}"><rect width="48" height="48" fill="#fff"/><circle cx="24" cy="20" r="2.6" fill="#000"/></mask>
        <path class="svc-spot" d="M10 26c0-7 6-11 13-10s10 6 9 12-6 10-12 9-10-5-10-11z"/>
        <circle cx="18" cy="28" r="10" mask="url(#svcRingA{{ $uid }})"/>
        <circle cx="30" cy="28" r="10" mask="url(#svcRingB{{ $uid }})"/>
        <path d="M15.4 18.4l2.6-4.4 2.6 4.4M16 14h4"/>
        <path d="M37 10.5v4M35 12.5h4M41 17v2.4M39.8 18.2h2.4"/>
        @break
    @case('funeral')
        {{-- A vigil candle with a cross, its flame giving light. --}}
        <path class="svc-spot" d="M24 3c4 2 7 6 6 10s-4 6-7 5-4-4-3-8 2-6 4-7z"/>
        <path d="M24 6.5c2.4 2.6 3.6 4.6 3.6 6.4a3.6 3.6 0 0 1-7.2 0c0-1.8 1.2-3.8 3.6-6.4z"/>
        <path d="M24 16.5v3"/>
        <path d="M17 19.5h14v20H17z"/>
        <path d="M17 22.5c1.6 0 1.8 3 3.4 3s1.4-3 3-3"/>
        <path d="M24 28v7M21.5 30.5h5"/>
        <path d="M12.5 39.5h23l-2.5 3.5H15z"/>
        <path d="M13 10.5l3 1.6M35 10.5l-3 1.6M12.5 17h3M35.5 17h-3"/>
        @break
    @case('mass_intention')
        {{-- An open missal with its ribbon. --}}
        <path class="svc-spot" d="M9 18c5-3 11-2 15 1v16c-5-2-10-2-15 0z"/>
        <path d="M6 14.5c6-2.4 12-1.8 18 1.5 6-3.3 12-3.9 18-1.5v21c-6-2.4-12-1.8-18 1.5-6-3.3-12-3.9-18-1.5z"/>
        <path d="M24 16v21"/>
        <path d="M10 20.5c3-.8 6-.6 9.5.6M10 25c3-.8 6-.6 9.5.6M10 29.5c3-.8 5-.6 7 .2"/>
        <path d="M33 19.5v6M30 22.5h6"/>
        <path d="M28.5 36.2v6.8l2-1.6 2 1.6v-7.8"/>
        @break
    @case('blessing')
        {{-- A house, holy water sprinkled over its roof. --}}
        <path class="svc-spot" d="M14 26c3-4 9-5 14-4s9 5 8 10-6 8-12 8-11-2-12-6 0-5 2-8z"/>
        <path d="M9 25.5L24 13l15 12.5"/>
        <path d="M12.5 22.5V41h23V22.5"/>
        <path d="M21 41v-8.5h6V41"/>
        <path d="M24 18.5v5M21.6 21h4.8"/>
        <path d="M14.5 6.5c1 1.4 1.6 2.4 1.6 3.2a1.6 1.6 0 0 1-3.2 0c0-.8.6-1.8 1.6-3.2zM24 3.5c1 1.4 1.6 2.4 1.6 3.2a1.6 1.6 0 0 1-3.2 0c0-.8.6-1.8 1.6-3.2zM33.5 6.5c1 1.4 1.6 2.4 1.6 3.2a1.6 1.6 0 0 1-3.2 0c0-.8.6-1.8 1.6-3.2z"/>
        @break
    @case('certificate')
        {{-- A parish record with its seal and ribbons. --}}
        <circle class="svc-spot" cx="33" cy="32" r="8"/>
        <path d="M10 6.5h21l6 6V25M37 37.5V41H10V6.5"/>
        <path d="M31 6.5v6h6"/>
        <path d="M15 14h11M15 19h16M15 24h10"/>
        <circle cx="31" cy="31" r="6"/>
        <path d="M28 36.4L26.5 44l4.5-2.6 4.5 2.6-1.5-7.6"/>
        <path d="M31 28.5v5M28.5 31h5"/>
        @break
    @default
        {{-- A small parish church. --}}
        <path class="svc-spot" d="M12 28c2-4 8-6 14-5s10 5 10 10-4 8-11 8-12-2-13-6 0-5 0-7z"/>
        <path d="M24 4v6M21.5 6.5h5"/>
        <path d="M18.5 22V14.5L24 10l5.5 4.5V22"/>
        <path d="M10 41V27l8.5-5h11L38 27v14z"/>
        <path d="M21 41v-7a3 3 0 0 1 6 0v7"/>
        <path d="M24 15.5v2.5"/>
@endswitch
</svg>
