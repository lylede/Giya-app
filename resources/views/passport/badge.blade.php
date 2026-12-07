@extends('layouts.app')
@section('title', $badge['title'])

{{--
    One badge on a church's passport page (PassportController@badge). It is
    collected at the church: the form sends the phone's position, unless the
    pilgrim already checked in there today.
--}}
@section('content')
@php
    $action = route('passport.collect', [$church, $badge['key']]);
    $key = $badge['key'];
@endphp
<div class="vq-page is-quest">
    <a class="vq-back" href="{{ route('passport.page', $church) }}"><i class="bi bi-chevron-left" aria-hidden="true"></i> {{ __('giya.book.back_page', ['church' => $church->name]) }}</a>

    <article class="vq-card">
        @if ($key === 'highlight' && $highlight)
            <header class="vq-hero is-highlight">
                <img src="{{ $highlight->photo() }}" alt="{{ $highlight->title }}">
                @if ($done)<span class="vq-done-tag"><i class="bi bi-check-lg" aria-hidden="true"></i> {{ __('giya.quest.done') }}</span>@endif
            </header>
        @else
            <header class="vq-hero">
                <img src="{{ $church->imagePath() }}" alt="">
                <div class="vq-hero-text">
                    <span>{{ $church->name }}</span>
                    <h1>{{ $badge['title'] }}</h1>
                </div>
                @if ($done)<span class="vq-done-tag"><i class="bi bi-check-lg" aria-hidden="true"></i> {{ __('giya.quest.done') }}</span>@endif
            </header>
        @endif

        <div class="vq-card-body">
            @if ($key === 'highlight' && $highlight)
                <span class="vq-eyebrow">{{ __('giya.quest.highlight_t') }}</span>
                <h1>{{ $highlight->title }}</h1>
                @if ($highlight->description)<p class="vq-lead">{{ $highlight->description }}</p>@endif
                @if ($highlight->where_to_look)
                    <div class="vq-clue">
                        <i class="bi bi-geo-alt-fill" aria-hidden="true"></i>
                        <div><b>{{ __('giya.quest.where') }}</b><span>{{ $highlight->where_to_look }}</span></div>
                    </div>
                @endif
                @if ($others->isNotEmpty())
                    <div class="vq-also"><b>{{ __('giya.quest.also') }}</b><ul>@foreach ($others as $o)<li>{{ $o->title }}</li>@endforeach</ul></div>
                @endif
            @elseif ($key === 'pray')
                <p class="vq-lead">{{ __('giya.quest.plain_intro') }}</p>
            @elseif ($key === 'candle')
                <div class="vq-candle">
                    <div class="vq-candle-art" aria-hidden="true"><span class="vq-flame"></span><span class="vq-wax"></span></div>
                </div>
                <p class="vq-lead">{{ __('giya.book.candle_intro') }}</p>
            @elseif ($key === 'photo')
                <p class="vq-lead">{{ __('giya.quest.photo_intro') }}</p>
            @elseif ($badge['desc'])
                <p class="vq-lead">{{ $badge['desc'] }}</p>
            @endif

            <div @class(['pb-where', 'is-ok' => $checkedIn])>
                <i class="bi bi-{{ $checkedIn ? 'check-circle-fill' : 'geo-alt-fill' }}" aria-hidden="true"></i>
                <span>{{ $checkedIn ? __('giya.book.checked_in') : __('giya.book.needs_place', ['church' => $church->name]) }}</span>
            </div>

            <form method="POST" action="{{ $action }}" @if ($badge['photo']) enctype="multipart/form-data" @endif
                  class="vq-actions" id="pbForm" data-located="{{ $checkedIn ? '1' : '0' }}">
                @csrf
                <input type="hidden" name="lat" id="pbLat">
                <input type="hidden" name="lng" id="pbLng">

                @if ($key === 'pray')
                    <fieldset class="vq-ticks">
                        <legend>{{ __('giya.quest.tick') }}</legend>
                        @foreach (['our_father', 'hail_mary', 'glory_be'] as $p)
                            <label class="vq-tick"><input type="checkbox"><span><i class="bi bi-check-lg" aria-hidden="true"></i> {{ __('giya.quest.'.$p) }}</span></label>
                        @endforeach
                    </fieldset>
                @endif

                @if ($key === 'candle')
                    <label class="vq-label" for="vqNote">{{ __('giya.quest.intention') }}</label>
                    <textarea id="vqNote" name="note" class="giya-input" rows="2" maxlength="200" placeholder="{{ __('giya.quest.intention_ph') }}">{{ old('note') }}</textarea>
                @endif

                @if ($badge['photo'])
                    <label class="vq-photo-pick" for="vqPhoto">
                        <img id="vqPreview" alt="" hidden>
                        <span id="vqPickText"><i class="bi bi-camera-fill" aria-hidden="true"></i> {{ __('giya.quest.choose_photo') }}</span>
                    </label>
                    <input type="file" id="vqPhoto" name="photo" accept="image/jpeg,image/png,image/webp" capture="environment" class="visually-hidden" required>
                    <p class="vq-rule">{{ __('giya.quest.photo_rules') }}</p>
                @endif

                @error('photo')<p class="vq-error" role="alert">{{ $message }}</p>@enderror
                @error('place')<p class="vq-error" role="alert">{{ $message }}</p>@enderror
                <p class="vq-error" id="pbGeoError" role="alert" hidden>{{ __('giya.book.no_location') }}</p>

                <button type="submit" class="btn btn-primary vq-mark" id="pbSubmit" @disabled($badge['photo'])>
                    @switch($key)
                        @case('pray') {{ __('giya.quest.amen') }} @break
                        @case('candle') <i class="bi bi-fire" aria-hidden="true"></i> {{ __('giya.quest.light') }} @break
                        @case('highlight') <i class="bi bi-check-lg" aria-hidden="true"></i> {{ __('giya.quest.found') }} @break
                        @default {{ $badge['photo'] ? __('giya.quest.save_photo') : __('giya.book.did_it') }}
                    @endswitch
                </button>
            </form>
        </div>
    </article>
</div>
@endsection

@push('scripts')
<script>
(function () {
    const form = document.getElementById('pbForm');
    const input = document.getElementById('vqPhoto');
    const submit = document.getElementById('pbSubmit');

    if (input) {
        input.addEventListener('change', function () {
            const f = input.files && input.files[0];
            const img = document.getElementById('vqPreview');
            if (!f) return;
            img.src = URL.createObjectURL(f);
            img.hidden = false;
            document.getElementById('vqPickText').hidden = true;
            submit.disabled = false;
        });
    }

    /* At the church? Send the phone's position with the badge. A pilgrim
       already checked in here today does not need it. */
    let located = form.dataset.located === '1';
    form.addEventListener('submit', function (e) {
        if (located || !navigator.geolocation) return;
        e.preventDefault();
        submit.disabled = true;
        navigator.geolocation.getCurrentPosition(function (pos) {
            document.getElementById('pbLat').value = pos.coords.latitude;
            document.getElementById('pbLng').value = pos.coords.longitude;
            located = true;
            form.submit();
        }, function () {
            document.getElementById('pbGeoError').hidden = false;
            submit.disabled = false;
        }, { enableHighAccuracy: true, timeout: 15000, maximumAge: 60000 });
    });
})();
</script>
@endpush
