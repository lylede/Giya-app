@extends('layouts.app')
@section('title', __('giya.quest.heading'))

{{--
    One visit quest (QuestController@show): the station prayer, a candle,
    the church's highlight, a photo, or one of the administrator's own
    quests (a tap or a photo as proof). Its button ticks it and goes back to
    the stop's quests.
--}}
@section('content')
@php
    $back = route('plan.quests', ['itinerary' => $itinerary->id, 'stop' => $stop->id]);
    $action = route('plan.quests.complete', ['itinerary' => $itinerary->id, 'stop' => $stop->id, 'quest' => $quest]);
    $label = __('giya.quest.quest_n', ['n' => $number, 'total' => $count]);
    // Be at the church: each button sends the phone's position (giya-place.js).
    $needPlace = \App\Support\Presence::required();
    // Slow signal at the church: giya-upload.js keeps it on the phone and sends it later.
    $uploadLabel = \App\Support\QuestSetup::title($quest, [], $church);
@endphp
<div class="vq-page is-quest">
    <a class="vq-back" href="{{ $back }}"><i class="bi bi-chevron-left" aria-hidden="true"></i> {{ __('giya.quest.back') }}</a>

    @error('place')
        <div class="vq-place-error" role="alert"><i class="bi bi-geo-alt-fill" aria-hidden="true"></i><span>{{ $message }}</span></div>
    @enderror
    <p class="vq-error vq-place-error" data-place-error role="alert" hidden><i class="bi bi-geo-alt-fill" aria-hidden="true"></i><span>{{ __('giya.quest.no_location') }}</span></p>

    @if ($quest === 'pray')
        <article class="vq-card">
            <header class="vq-hero">
                <img src="{{ $church->imagePath() }}" alt="">
                <div class="vq-hero-text">
                    <span>{{ $label }}@if (count($stations) === 1) · {{ __('giya.quest.station_of', ['n' => $stations[0]]) }}@elseif (count($stations) > 1) · {{ __('giya.quest.stations_of', ['a' => $stations[0], 'b' => end($stations)]) }}@endif</span>
                    <h1>{{ count($stations) ? __('giya.station.'.$stations[0]) : \App\Support\QuestSetup::title('pray', [], $church) }}</h1>
                </div>
                @if ($done)<span class="vq-done-tag"><i class="bi bi-check-lg" aria-hidden="true"></i> {{ __('giya.quest.done') }}</span>@endif
            </header>

            <div class="vq-card-body">
                <p class="vq-lead">{{ count($stations) ? __('giya.quest.visita_intro') : __('giya.quest.plain_intro') }}</p>

                @foreach ($stations as $n)
                    <section class="vq-station" aria-label="{{ __('giya.quest.station_of', ['n' => $n]) }}">
                        <h2><span>{{ $n }}</span> {{ __('giya.station.'.$n) }}</h2>
                        <dl class="vq-versicle">
                            <dt>{{ __('giya.quest.leader') }}</dt><dd>{{ __('giya.quest.versicle') }}</dd>
                            <dt>{{ __('giya.quest.all') }}</dt><dd><b>{{ __('giya.quest.response') }}</b></dd>
                        </dl>
                    </section>
                @endforeach

                <fieldset class="vq-ticks">
                    <legend>{{ __('giya.quest.tick') }}</legend>
                    @foreach (['our_father', 'hail_mary', 'glory_be'] as $p)
                        <label class="vq-tick"><input type="checkbox"><span><i class="bi bi-check-lg" aria-hidden="true"></i> {{ __('giya.quest.'.$p) }}</span></label>
                    @endforeach
                </fieldset>

                <form method="POST" action="{{ $action }}" data-place="{{ $needPlace ? 1 : 0 }}" data-upload data-upload-label="{{ $uploadLabel }}" data-upload-back="{{ $back }}" class="vq-actions">
                    @csrf
                    <input type="hidden" name="lat" data-lat><input type="hidden" name="lng" data-lng><input type="hidden" name="acc" data-acc>
                    <button type="submit" class="btn btn-primary vq-mark">{{ __('giya.quest.amen') }}</button>
                    <p class="vq-rule">{{ __('giya.quest.amen_note') }}</p>
                </form>
            </div>
        </article>
    @endif

    @if ($quest === 'candle')
        <article class="vq-card">
            <div class="vq-card-body vq-candle">
                <span class="vq-eyebrow">{{ $label }}</span>
                <div class="vq-candle-art" aria-hidden="true"><span class="vq-flame"></span><span class="vq-wax"></span></div>
                <h1>{{ \App\Support\QuestSetup::title('candle', [], $church) }}</h1>
                <p class="vq-lead">{{ \App\Support\QuestSetup::builtIn($church)['candle']['sub'] ?: __('giya.quest.candle_intro') }}</p>
                <form method="POST" action="{{ $action }}" data-place="{{ $needPlace ? 1 : 0 }}" data-upload data-upload-label="{{ $uploadLabel }}" data-upload-back="{{ $back }}" class="vq-actions">
                    @csrf
                    <input type="hidden" name="lat" data-lat><input type="hidden" name="lng" data-lng><input type="hidden" name="acc" data-acc>
                    <label class="vq-label" for="vqNote">{{ __('giya.quest.intention') }}</label>
                    <textarea id="vqNote" name="note" class="giya-input" rows="2" maxlength="200" placeholder="{{ __('giya.quest.intention_ph') }}">{{ old('note') }}</textarea>
                    <button type="submit" class="btn btn-primary vq-mark"><i class="bi bi-fire" aria-hidden="true"></i> {{ __('giya.quest.light') }}</button>
                </form>
            </div>
        </article>
    @endif

    @if ($quest === 'highlight' && $highlight)
        <article class="vq-card">
            <header class="vq-hero is-highlight">
                <img src="{{ $highlight->photo() }}" alt="{{ $highlight->title }}">
                @if ($done)<span class="vq-done-tag"><i class="bi bi-check-lg" aria-hidden="true"></i> {{ __('giya.quest.done') }}</span>@endif
            </header>
            <div class="vq-card-body">
                <span class="vq-eyebrow">{{ $label }} · {{ __('giya.quest.highlight_t') }}</span>
                <h1>{{ $highlight->title }}</h1>
                @if ($highlight->description)<p class="vq-lead">{{ $highlight->description }}</p>@endif

                @if ($highlight->where_to_look)
                    <div class="vq-clue">
                        <i class="bi bi-geo-alt-fill" aria-hidden="true"></i>
                        <div><b>{{ __('giya.quest.where') }}</b><span>{{ $highlight->where_to_look }}</span></div>
                    </div>
                @endif

                @if ($others->isNotEmpty())
                    <div class="vq-also">
                        <b>{{ __('giya.quest.also') }}</b>
                        <ul>@foreach ($others as $o)<li>{{ $o->title }}</li>@endforeach</ul>
                    </div>
                @endif

                <div class="vq-actions is-pair">
                    <a class="btn btn-outline vq-mark" href="{{ route('plan.quests.show', ['itinerary' => $itinerary->id, 'stop' => $stop->id, 'quest' => 'photo']) }}">
                        <i class="bi bi-camera-fill" aria-hidden="true"></i> {{ __('giya.quest.photo_t') }}
                    </a>
                    <form method="POST" action="{{ $action }}" data-place="{{ $needPlace ? 1 : 0 }}" data-upload data-upload-label="{{ $uploadLabel }}" data-upload-back="{{ $back }}">
                        @csrf
                        <input type="hidden" name="lat" data-lat><input type="hidden" name="lng" data-lng><input type="hidden" name="acc" data-acc>
                        <button type="submit" class="btn btn-primary vq-mark"><i class="bi bi-check-lg" aria-hidden="true"></i> {{ __('giya.quest.found') }}</button>
                    </form>
                </div>
            </div>
        </article>
    @endif

    @if ($extra)
        {{-- The administrator's own quest: what to do, and a photo or a tap as proof. --}}
        <article class="vq-card">
            <div class="vq-card-body">
                <span class="vq-eyebrow">{{ $label }}@if ($forStamps) · <i class="bi bi-star-fill" aria-hidden="true"></i> {{ __('giya.quest.for_stamps') }}@endif</span>
                <h1>{{ $extra->title }}</h1>
                @if ($done)<p class="vq-done-line"><i class="bi bi-check-circle-fill" aria-hidden="true"></i> {{ __('giya.quest.done') }}</p>@endif
                <p class="vq-lead">{{ $extra->description ?: __('giya.quest.extra_intro') }}</p>
                @if ($extra->needs_photo)
                    <form method="POST" action="{{ $action }}" data-place="{{ $needPlace ? 1 : 0 }}" data-upload data-upload-label="{{ $uploadLabel }}" data-upload-back="{{ $back }}" enctype="multipart/form-data" class="vq-actions" id="vqPhotoForm">
                        @csrf
                        <input type="hidden" name="lat" data-lat><input type="hidden" name="lng" data-lng><input type="hidden" name="acc" data-acc>
                        <label class="vq-photo-pick" for="vqPhoto">
                            <img id="vqPreview" alt="" hidden>
                            <span id="vqPickText"><i class="bi bi-camera-fill" aria-hidden="true"></i> {{ __('giya.quest.proof_photo') }}</span>
                        </label>
                        <input type="file" id="vqPhoto" name="photo" accept="image/jpeg,image/png,image/webp" capture="environment" class="visually-hidden" required>
                        @error('photo')<p class="vq-error" role="alert">{{ $message }}</p>@enderror
                        <button type="submit" class="btn btn-primary vq-mark" id="vqPhotoSave" disabled>{{ __('giya.quest.save_photo') }}</button>
                    </form>
                @else
                    <form method="POST" action="{{ $action }}" data-place="{{ $needPlace ? 1 : 0 }}" data-upload data-upload-label="{{ $uploadLabel }}" data-upload-back="{{ $back }}" class="vq-actions">
                        @csrf
                        <input type="hidden" name="lat" data-lat><input type="hidden" name="lng" data-lng><input type="hidden" name="acc" data-acc>
                        <button type="submit" class="btn btn-primary vq-mark"><i class="bi bi-check-lg" aria-hidden="true"></i> {{ __('giya.quest.did_it') }}</button>
                    </form>
                @endif
            </div>
        </article>
    @endif

    @if ($quest === 'photo')
        <article class="vq-card">
            <div class="vq-card-body">
                <span class="vq-eyebrow">{{ $label }}</span>
                <h1>{{ \App\Support\QuestSetup::title('photo', [], $church) }}</h1>
                <p class="vq-lead">{{ \App\Support\QuestSetup::builtIn($church)['photo']['sub'] ?: __('giya.quest.photo_intro') }}</p>
                <form method="POST" action="{{ $action }}" data-place="{{ $needPlace ? 1 : 0 }}" data-upload data-upload-label="{{ $uploadLabel }}" data-upload-back="{{ $back }}" enctype="multipart/form-data" class="vq-actions" id="vqPhotoForm">
                    @csrf
                    <input type="hidden" name="lat" data-lat><input type="hidden" name="lng" data-lng><input type="hidden" name="acc" data-acc>
                    <label class="vq-photo-pick" for="vqPhoto">
                        <img id="vqPreview" alt="" hidden>
                        <span id="vqPickText"><i class="bi bi-camera-fill" aria-hidden="true"></i> {{ __('giya.quest.choose_photo') }}</span>
                    </label>
                    <input type="file" id="vqPhoto" name="photo" accept="image/jpeg,image/png,image/webp" capture="environment" class="visually-hidden" required>
                    @error('photo')<p class="vq-error" role="alert">{{ $message }}</p>@enderror
                    <p class="vq-rule">{{ __('giya.quest.photo_rules') }}</p>
                    <button type="submit" class="btn btn-primary vq-mark" id="vqPhotoSave" disabled>{{ __('giya.quest.save_photo') }}</button>
                </form>
            </div>
        </article>
    @endif
</div>
@endsection

@push('scripts')
<script src="{{ asset('assets/js/giya-place.js') }}?v={{ filemtime(public_path('assets/js/giya-place.js')) }}"></script>
<script>
(function () {
    // The photo quest: show the picture before it is saved.
    const input = document.getElementById('vqPhoto');
    if (!input) return;
    input.addEventListener('change', function () {
        const f = input.files && input.files[0];
        const img = document.getElementById('vqPreview');
        if (!f) return;
        img.src = URL.createObjectURL(f);
        img.hidden = false;
        document.getElementById('vqPickText').hidden = true;
        document.getElementById('vqPhotoSave').disabled = false;
    });
})();
</script>
@endpush
