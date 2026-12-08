{{--
    The gold frame a full stamp card gives: the photo in an arched niche, like
    a saint in the gilded retablo of an old Cebu church. A beaded gold band
    (the stamp seals' dotted ring) rings it, a small cross crowns it, and a
    ledge carries it. Drawn in SVG over the photo; one glint of light crosses
    it when the page opens.

    $user  whose photo or initials go in the niche
    $fid   a unique id for the gradients (more than one frame on a page)
--}}
@php $fid = $fid ?? 'gf'.$user->id; @endphp
<span class="gold-frame" role="img" aria-label="{{ $user->name }}">
    <span class="gold-frame-photo">
        @if ($user->avatarPath())
            <img src="{{ $user->avatarPath() }}" alt="">
        @else
            <span class="profile-avatar-initials">{{ $user->initials() }}</span>
        @endif
    </span>
    <svg class="gold-frame-art" viewBox="0 0 104 134" aria-hidden="true" focusable="false">
        <defs>
            <linearGradient id="{{ $fid }}-gold" x1="0" y1="0" x2="1" y2="1">
                <stop offset="0" stop-color="#FFF1C2"/>
                <stop offset=".22" stop-color="#E3B64F"/>
                <stop offset=".5" stop-color="#A9761C"/>
                <stop offset=".72" stop-color="#F2D27E"/>
                <stop offset="1" stop-color="#8A5A12"/>
            </linearGradient>
            <linearGradient id="{{ $fid }}-ledge" x1="0" y1="0" x2="0" y2="1">
                <stop offset="0" stop-color="#F2D27E"/>
                <stop offset="1" stop-color="#7A4E10"/>
            </linearGradient>
            <linearGradient id="{{ $fid }}-glint" x1="0" y1="0" x2="1" y2=".35">
                <stop offset=".38" stop-color="#fff" stop-opacity="0"/>
                <stop offset=".5" stop-color="#fff" stop-opacity=".85"/>
                <stop offset=".62" stop-color="#fff" stop-opacity="0"/>
                <animateTransform attributeName="gradientTransform" type="translate" from="-1.2 0" to="1.2 0" dur="1.8s" begin=".5s" fill="freeze"/>
            </linearGradient>
        </defs>

        {{-- Rays behind the cross, as on a monstrance. --}}
        <path d="{{ 'M59.00 9.00L63.50 9.00M58.06 12.50L60.23 13.75M55.50 15.06L57.75 18.96M52.00 16.00L52.00 18.50M48.50 15.06L46.25 18.96M45.94 12.50L43.77 13.75M45.00 9.00L40.50 9.00M45.94 5.50L43.77 4.25M48.50 2.94L46.25 -0.96M52.00 2.00L52.00 -0.50M55.50 2.94L57.75 -0.96M58.06 5.50L60.23 4.25' }}" stroke="#FFE7A3" stroke-opacity=".85" stroke-width="1.3" stroke-linecap="round"/>

        {{-- The arched band around the niche (outer arch less the window). --}}
        <path class="gold-frame-band" fill-rule="evenodd" fill="url(#{{ $fid }}-gold)" stroke="#5C3A08" stroke-opacity=".5" stroke-width=".7"
              d="M4 124V62a48 48 0 0 1 96 0v62H4ZM11.5 119V62a40.5 40.5 0 0 1 81 0v57h-81Z"/>
        {{-- Its beads, as on the stamp seals. --}}
        <path d="M7.75 120V62a44.25 44.25 0 0 1 88.5 0v58" fill="none" stroke="#FFF1C2" stroke-opacity=".9"
              stroke-width="2.4" stroke-linecap="round" stroke-dasharray="0 5.3"/>
        {{-- A fine dark line where the gold meets the photo. --}}
        <path d="M11.5 119V62a40.5 40.5 0 0 1 81 0v57" fill="none" stroke="#5C3A08" stroke-opacity=".55" stroke-width="1"/>

        {{-- The cross, over the top of the band. --}}
        <path d="M50 -1.5h4v6.5h6v4h-6v11h-4v-11h-6v-4h6Z" fill="url(#{{ $fid }}-gold)" stroke="#5C3A08" stroke-opacity=".55" stroke-width=".7" stroke-linejoin="round"/>

        {{-- The ledge, with a ball at each end. --}}
        <path d="M0 120h104v7a5 5 0 0 1-5 5H5a5 5 0 0 1-5-5v-7Z" fill="url(#{{ $fid }}-ledge)" stroke="#5C3A08" stroke-opacity=".5" stroke-width=".7"/>
        <path d="M2 121.2h100" stroke="#FFF1C2" stroke-opacity=".7" stroke-width="1"/>
        <circle cx="5.5" cy="117" r="3.6" fill="url(#{{ $fid }}-gold)" stroke="#5C3A08" stroke-opacity=".5" stroke-width=".6"/>
        <circle cx="98.5" cy="117" r="3.6" fill="url(#{{ $fid }}-gold)" stroke="#5C3A08" stroke-opacity=".5" stroke-width=".6"/>

        {{-- One glint of light across the gold. --}}
        <path class="gold-frame-glint" fill-rule="evenodd" fill="url(#{{ $fid }}-glint)"
              d="M4 124V62a48 48 0 0 1 96 0v62H4ZM11.5 119V62a40.5 40.5 0 0 1 81 0v57h-81Z"/>
    </svg>
</span>
