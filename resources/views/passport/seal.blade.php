{{--
    An official stamp, like a visa stamp: a name and place around the ring,
    a mark in the middle (a cross for a church, a star for an event), the
    date it was approved. Without a date it is a dashed outline waiting.

    The outer edge is scalloped (the curly line), like a rubber stamp.

    Params: $church (or $title and $place), $stamp (ChurchStamp or null) or
    $date, $glyph ('cross', 'star' or 'route'), $sealWord (middle word, default
    "Approved"), $size (px), $sealFill (true: no size, fills its box), $id (unique on the page)
--}}
@php
    $sealId = 'seal'.($id ?? ($church->id ?? uniqid()));
    $sealTitle = $title ?? $church->name;
    $sealPlace = $place ?? ($church->municipality ?? null) ?: 'Cebu';
    $sealDate = $date ?? ($stamp ?? null)?->stamped_at;
    $ring = mb_strtoupper(\Illuminate\Support\Str::limit($sealTitle, 32, '')).' · '.mb_strtoupper($sealPlace).' ·';
    $glyph = $glyph ?? 'cross';
    $sealLabel = $sealWord ?? __('giya.book.approved');
    // The curly edge: 32 little arcs bulging out around a circle of r 90.
    static $scallop = null;
    if ($scallop === null) {
        $n = 32; $r = 90; $bulge = 6.5; $d = '';
        for ($k = 0; $k < $n; $k++) {
            $a0 = 2 * M_PI * $k / $n; $am = 2 * M_PI * ($k + .5) / $n; $a1 = 2 * M_PI * ($k + 1) / $n;
            if ($k === 0) $d .= sprintf('M%.1f %.1f', 100 + $r * cos($a0), 100 + $r * sin($a0));
            $d .= sprintf('Q%.1f %.1f %.1f %.1f', 100 + ($r + $bulge * 2) * cos($am), 100 + ($r + $bulge * 2) * sin($am), 100 + $r * cos($a1), 100 + $r * sin($a1));
        }
        $scallop = $d.'Z';
    }
@endphp
<svg @class(['pb-seal', 'is-pending' => ! $sealDate, 'is-event' => $glyph === 'star']) viewBox="0 0 200 200" @unless ($sealFill ?? false) width="{{ $size ?? 160 }}" height="{{ $size ?? 160 }}" @endunless role="img"
     aria-label="{{ $sealDate ? __('giya.book.seal_aria', ['church' => $sealTitle, 'date' => $sealDate->translatedFormat('j F Y')]) : __('giya.book.seal_pending_aria', ['church' => $sealTitle]) }}">
    <defs><path id="{{ $sealId }}" d="M100 100 m-74 0 a74 74 0 1 1 148 0 a74 74 0 1 1 -148 0"/></defs>
    <path d="{{ $scallop }}" fill="none" stroke="currentColor" stroke-width="3.5" stroke-linejoin="round" @if (! $sealDate) stroke-dasharray="7 7" @endif/>
    <circle cx="100" cy="100" r="86" fill="none" stroke="currentColor" stroke-width="1.5"/>
    <circle cx="100" cy="100" r="58" class="pb-seal-fill" stroke="currentColor" stroke-width="1.5"/>
    <text font-size="12.5" font-weight="800" fill="currentColor" letter-spacing="1.6"><textPath href="#{{ $sealId }}" textLength="460">{{ $ring }}</textPath></text>
    @if ($glyph === 'star')
        <path d="M100 60l6.5 13.2 14.5 2.1-10.5 10.2 2.5 14.5L100 93.2l-13 6.8 2.5-14.5L79 75.3l14.5-2.1z" fill="currentColor"/>
    @elseif ($glyph === 'route')
        <path d="M80 94c6-20 18-4 24-16s10-14 16-14" fill="none" stroke="currentColor" stroke-width="5" stroke-linecap="round" stroke-dasharray="1 8"/>
        <circle cx="80" cy="94" r="5" fill="currentColor"/><circle cx="121" cy="64" r="7" fill="none" stroke="currentColor" stroke-width="4"/>
    @else
        <path d="M100 62v36M87 75h26" stroke="currentColor" stroke-width="6" stroke-linecap="round"/>
    @endif
    @if ($sealDate)
        <text x="100" y="121" text-anchor="middle" font-size="15" font-weight="900" fill="currentColor" letter-spacing="1">{{ mb_strtoupper($sealLabel) }}</text>
        <text x="100" y="139" text-anchor="middle" font-size="11" font-weight="800" fill="currentColor">{{ mb_strtoupper($sealDate->translatedFormat('j M Y')) }}</text>
    @else
        <text x="100" y="126" text-anchor="middle" font-size="12" font-weight="800" fill="currentColor">{{ mb_strtoupper(__('giya.book.pending')) }}</text>
    @endif
</svg>
