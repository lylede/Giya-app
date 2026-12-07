{{-- One certificate sheet: $c from App\Support\Certificate; $preview marks the admin sample. --}}
<article class="sheet" aria-label="{{ $c['heading'] }}">
            <div class="frame"></div>
            <span class="corner tl"></span><span class="corner tr"></span><span class="corner bl"></span><span class="corner br"></span>
            @if ($preview)<span class="preview">Preview with sample details</span>@endif
            <div class="inner">
                <img class="logo" src="{{ asset('images/logo/giya-logo.svg') }}" alt="GIYA">
                <h1 class="heading" data-cert="heading">{{ $c['heading'] }}</h1>
                <div class="rule"></div>
                <p class="intro" data-cert="intro">{{ $c['intro'] }}</p>
                <p class="name">{{ $c['name'] }}</p>
                <p class="body" data-cert="body">{{ $c['body'] }}</p>
                <p class="verse" @if (! $c['verse']) hidden @endif>&ldquo;<span data-cert="verse">{{ $c['verse'] }}</span>&rdquo;<b data-cert="verse_ref">{{ $c['verse_ref'] }}</b></p>
            </div>
            <div class="foot">
                <div class="meta"><div class="line">{{ $c['date'] }}</div><small>{{ __('giya.cert.date') }}</small></div>
                <div class="seal" aria-hidden="true">GIYA<br>{{ __('giya.cert.card', ['n' => $c['card']]) }}</div>
                <div class="sign"><div class="line" data-cert="signer">{{ $c['signer'] }}</div><small data-cert="signer_role">{{ $c['signer_role'] }}</small></div>
            </div>
            <small class="cert-no">{{ __('giya.cert.no', ['no' => $c['no']]) }}</small>
        </article>
