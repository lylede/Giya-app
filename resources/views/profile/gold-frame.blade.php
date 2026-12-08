{{--
    The frame a pilgrim earns (App\Support\PilgrimFrame): the photo in an
    arched niche, like a saint in the gilded retablo of an old Cebu church.
    A beaded band (the stamp seals' dotted ring) rings it, a cross in rays
    crowns it, and a ledge carries it. One glint of light crosses it when the
    page opens.

    $user    whose photo or initials go in the niche
    $finish  silver, gold or jubilee (gold with red enamel and pearls);
             default: the best one $user has earned
    $mini    the small one (top bar, comments): no rays, beads or glint
    $fid     a unique id for the gradients (more than one frame on a page)
--}}
@php
    $finish = $finish ?? (\App\Support\PilgrimFrame::for($user) ?? 'gold');
    $mini = $mini ?? false;
    $fid = ($fid ?? 'gf'.$user->id).'-'.$finish;
    $tone = [
        'silver'  => ['hi' => '#FFFFFF', 'a' => '#D5DAE1', 'mid' => '#7D8693', 'b' => '#EEF1F5', 'lo' => '#59606B', 'bead' => '#FFFFFF', 'line' => '#2F343B', 'ray' => '#F4F6FA'],
        'gold'    => ['hi' => '#FFF1C2', 'a' => '#E3B64F', 'mid' => '#A9761C', 'b' => '#F2D27E', 'lo' => '#8A5A12', 'bead' => '#FFF1C2', 'line' => '#5C3A08', 'ray' => '#FFE7A3'],
        'jubilee' => ['hi' => '#FFF1C2', 'a' => '#E9BE55', 'mid' => '#B07B1E', 'b' => '#F6D98A', 'lo' => '#8A5A12', 'bead' => '#FDF8EE', 'line' => '#5C3A08', 'ray' => '#FFE7A3'],
    ][$finish] ?? [];
    $band = 'M4 124V62a48 48 0 0 1 96 0v62H4ZM11.5 119V62a40.5 40.5 0 0 1 81 0v57h-81Z';
@endphp
<span @class(['gold-frame', 'is-'.$finish, 'is-mini' => $mini]) role="img"
      aria-label="{{ __('giya.frames.aria', ['name' => $user->name, 'frame' => __('giya.frames.'.$finish)]) }}">
    <span class="gold-frame-photo">
        @if ($user->avatarPath())
            <img src="{{ $user->avatarPath() }}" alt="" loading="lazy">
        @else
            <span class="profile-avatar-initials">{{ $user->initials() }}</span>
        @endif
    </span>
    <svg class="gold-frame-art" viewBox="0 0 104 134" aria-hidden="true" focusable="false">
        <defs>
            <linearGradient id="{{ $fid }}-m" x1="0" y1="0" x2="1" y2="1">
                <stop offset="0" stop-color="{{ $tone['hi'] }}"/>
                <stop offset=".22" stop-color="{{ $tone['a'] }}"/>
                <stop offset=".5" stop-color="{{ $tone['mid'] }}"/>
                <stop offset=".72" stop-color="{{ $tone['b'] }}"/>
                <stop offset="1" stop-color="{{ $tone['lo'] }}"/>
            </linearGradient>
            <linearGradient id="{{ $fid }}-l" x1="0" y1="0" x2="0" y2="1">
                <stop offset="0" stop-color="{{ $tone['b'] }}"/>
                <stop offset="1" stop-color="{{ $tone['lo'] }}"/>
            </linearGradient>
            @unless ($mini)
                <linearGradient id="{{ $fid }}-g" x1="0" y1="0" x2="1" y2=".35">
                    <stop offset=".38" stop-color="#fff" stop-opacity="0"/>
                    <stop offset=".5" stop-color="#fff" stop-opacity=".85"/>
                    <stop offset=".62" stop-color="#fff" stop-opacity="0"/>
                    <animateTransform attributeName="gradientTransform" type="translate" from="-1.2 0" to="1.2 0" dur="1.8s" begin=".5s" fill="freeze"/>
                </linearGradient>
            @endunless
        </defs>

        @unless ($mini)
            {{-- Rays behind the cross, as on a monstrance (longer on the jubilee). --}}
            @php
                $rays = '';
                foreach (range(0, 11) as $i) {
                    $a = deg2rad($i * 30);
                    $r2 = $i % 2 === 0 ? ($finish === 'jubilee' ? 13.5 : 11.5) : 9.5;
                    $rays .= sprintf('M%.2f %.2fL%.2f %.2f', 52 + 7 * cos($a), 9 + 7 * sin($a), 52 + $r2 * cos($a), 9 + $r2 * sin($a));
                }
            @endphp
            <path d="{{ $rays }}" stroke="{{ $tone['ray'] }}" stroke-opacity=".85" stroke-width="1.3" stroke-linecap="round"/>
        @endunless

        {{-- The arched band around the niche (outer arch less the window). --}}
        <path fill-rule="evenodd" fill="url(#{{ $fid }}-m)" stroke="{{ $tone['line'] }}" stroke-opacity=".5" stroke-width=".7" d="{{ $band }}"/>
        @if ($finish === 'jubilee')
            {{-- Red enamel inlaid in the gold. --}}
            <path d="M7.75 120V62a44.25 44.25 0 0 1 88.5 0v58" fill="none" stroke="#B3122E" stroke-width="{{ $mini ? 4.4 : 4.6 }}"/>
            <path d="M7.75 120V62a44.25 44.25 0 0 1 88.5 0v58" fill="none" stroke="#5E0716" stroke-opacity=".5" stroke-width="{{ $mini ? 4.4 : 4.6 }}" stroke-dasharray="0" transform="translate(0 .6)" opacity=".35"/>
        @endif
        @unless ($mini)
            {{-- Its beads, as on the stamp seals; pearls on the jubilee. --}}
            <path d="M7.75 120V62a44.25 44.25 0 0 1 88.5 0v58" fill="none" stroke="{{ $tone['bead'] }}" stroke-opacity=".95"
                  stroke-width="{{ $finish === 'jubilee' ? 3.3 : 2.4 }}" stroke-linecap="round" stroke-dasharray="0 {{ $finish === 'jubilee' ? 6.4 : 5.3 }}"/>
        @endunless
        {{-- A fine dark line where the metal meets the photo. --}}
        <path d="M11.5 119V62a40.5 40.5 0 0 1 81 0v57" fill="none" stroke="{{ $tone['line'] }}" stroke-opacity=".55" stroke-width="1"/>

        {{-- The cross, over the top of the band. --}}
        <path d="M50 -1.5h4v6.5h6v4h-6v11h-4v-11h-6v-4h6Z" fill="url(#{{ $fid }}-m)" stroke="{{ $tone['line'] }}" stroke-opacity=".55" stroke-width=".7" stroke-linejoin="round"/>

        {{-- The ledge, with a ball at each end. --}}
        <path d="M0 120h104v7a5 5 0 0 1-5 5H5a5 5 0 0 1-5-5v-7Z" fill="url(#{{ $fid }}-l)" stroke="{{ $tone['line'] }}" stroke-opacity=".5" stroke-width=".7"/>
        @unless ($mini)
            <path d="M2 121.2h100" stroke="{{ $tone['hi'] }}" stroke-opacity=".7" stroke-width="1"/>
            <circle cx="5.5" cy="117" r="3.6" fill="url(#{{ $fid }}-m)" stroke="{{ $tone['line'] }}" stroke-opacity=".5" stroke-width=".6"/>
            <circle cx="98.5" cy="117" r="3.6" fill="url(#{{ $fid }}-m)" stroke="{{ $tone['line'] }}" stroke-opacity=".5" stroke-width=".6"/>

            {{-- One glint of light across the metal. --}}
            <path class="gold-frame-glint" fill-rule="evenodd" fill="url(#{{ $fid }}-g)" d="{{ $band }}"/>
        @endunless
    </svg>
</span>
