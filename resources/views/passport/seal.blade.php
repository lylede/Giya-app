{{--
    A church's official stamp, like a visa stamp: the church and its town
    around the ring, a cross, the date it was approved. Without a stamp yet
    it is a dashed outline waiting to be filled.
    Params: $church, $stamp (ChurchStamp or null), $size (px), $id (unique)
--}}
@php
    $sealId = 'seal'.($id ?? $church->id);
    $ring = mb_strtoupper(\Illuminate\Support\Str::limit($church->name, 32, '')).' · '.mb_strtoupper((string) ($church->municipality ?: 'Cebu')).' ·';
    $date = $stamp?->stamped_at;
@endphp
<svg @class(['pb-seal', 'is-pending' => ! $stamp]) viewBox="0 0 200 200" width="{{ $size ?? 160 }}" height="{{ $size ?? 160 }}" role="img"
     aria-label="{{ $stamp ? __('giya.book.seal_aria', ['church' => $church->name, 'date' => $date->translatedFormat('j F Y')]) : __('giya.book.seal_pending_aria', ['church' => $church->name]) }}">
    <defs><path id="{{ $sealId }}" d="M100 100 m-74 0 a74 74 0 1 1 148 0 a74 74 0 1 1 -148 0"/></defs>
    <circle cx="100" cy="100" r="94" fill="none" stroke="currentColor" stroke-width="4" @if (! $stamp) stroke-dasharray="7 7" @endif/>
    <circle cx="100" cy="100" r="86" fill="none" stroke="currentColor" stroke-width="1.5"/>
    <circle cx="100" cy="100" r="58" class="pb-seal-fill" stroke="currentColor" stroke-width="1.5"/>
    <text font-size="12.5" font-weight="800" fill="currentColor" letter-spacing="1.6"><textPath href="#{{ $sealId }}" textLength="460">{{ $ring }}</textPath></text>
    <path d="M100 62v36M87 75h26" stroke="currentColor" stroke-width="6" stroke-linecap="round"/>
    @if ($stamp)
        <text x="100" y="121" text-anchor="middle" font-size="15" font-weight="900" fill="currentColor" letter-spacing="1">{{ mb_strtoupper(__('giya.book.approved')) }}</text>
        <text x="100" y="139" text-anchor="middle" font-size="11" font-weight="800" fill="currentColor">{{ mb_strtoupper($date->translatedFormat('j M Y')) }}</text>
    @else
        <text x="100" y="126" text-anchor="middle" font-size="12" font-weight="800" fill="currentColor">{{ mb_strtoupper(__('giya.book.pending')) }}</text>
    @endif
</svg>
