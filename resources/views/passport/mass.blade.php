@extends('layouts.app')
@section('title', __('giya.mass.title'))

{{-- Mass check-in with a photo, any day (MassCheckInController). --}}
@section('content')
<div class="vq-page is-quest">
    <a class="vq-back" href="{{ route('profile') }}"><i class="bi bi-chevron-left" aria-hidden="true"></i> {{ __('giya.mass.back') }}</a>

    <article class="vq-card">
        <div class="vq-card-body">
            <span class="vq-eyebrow">{{ __('giya.stamps.title') }}</span>
            <h1>{{ __('giya.mass.title') }}</h1>
            <p class="vq-lead">{{ __('giya.mass.lead') }}</p>

            @if ($already)
                <div class="pb-where is-ok">
                    <i class="bi bi-check-circle-fill" aria-hidden="true"></i>
                    <span>{{ __('giya.mass.done', ['church' => $already->church->name ?? '']) }}</span>
                </div>
            @elseif ($open && $state === 'waiting')
                {{-- Step 1 done: stay for Mass. --}}
                @php $at = $open->ends_at->timezone(config('app.timezone')); @endphp
                <div class="mass-step is-waiting">
                    <img src="{{ $open->photo_url }}" alt="" class="mass-step-photo">
                    <div>
                        <b>{{ __('giya.mass.waiting_title') }}</b>
                        <p>{{ __('giya.mass.waiting_body', ['time' => $at->format('g:i A'), 'church' => $open->church->name]) }}</p>
                        <p class="mass-step-count" data-until="{{ $at->toIso8601String() }}" data-ready="{{ __('giya.mass.ready_now') }}" aria-live="polite"></p>
                    </div>
                </div>
                <a class="btn btn-outline vq-mark" href="{{ route('mass.show') }}"><i class="bi bi-arrow-clockwise" aria-hidden="true"></i> {{ __('giya.mass.refresh') }}</a>
                @error('mass')<p class="vq-error" role="alert">{{ $message }}</p>@enderror
            @elseif ($open && $state === 'collect')
                {{-- Step 2: Mass has ended; collect at the church. --}}
                @php $until = $open->ends_at->copy()->addMinutes(\App\Support\MassTime::COLLECT_FOR)->timezone(config('app.timezone')); @endphp
                <div class="mass-step is-ready">
                    <img src="{{ $open->photo_url }}" alt="" class="mass-step-photo">
                    <div>
                        <b>{{ __('giya.mass.collect_title') }}</b>
                        <p>{{ __('giya.mass.collect_body', ['time' => $until->format('g:i A'), 'church' => $open->church->name]) }}</p>
                    </div>
                </div>
                <form method="POST" action="{{ route('mass.collect') }}" class="vq-actions" data-place="{{ \App\Support\Presence::required() ? 1 : 0 }}"
                      data-upload data-upload-label="{{ __('giya.mass.collect_btn') }}" data-upload-back="{{ route('profile') }}">
                    @csrf
                    <input type="hidden" name="lat" data-lat><input type="hidden" name="lng" data-lng><input type="hidden" name="acc" data-acc>
                    @error('mass')<p class="vq-error" role="alert">{{ $message }}</p>@enderror
                    <p class="vq-error vq-place-error" data-place-error role="alert" hidden><i class="bi bi-geo-alt-fill" aria-hidden="true"></i><span>{{ __('giya.quest.no_location') }}</span></p>
                    <button type="submit" class="btn btn-primary vq-mark"><i class="bi bi-check-circle-fill" aria-hidden="true"></i> {{ __('giya.mass.collect_btn') }}</button>
                </form>
            @else
                {{-- The two steps, in one line each. --}}
                <ol class="mass-how">
                    <li><b>1</b><span>{{ __('giya.mass.how_1', ['n' => \App\Support\MassTime::CHECKIN_EARLY]) }}</span></li>
                    <li><b>2</b><span>{{ __('giya.mass.how_2') }}</span></li>
                </ol>
                @if ($next)
                    @php $opens = $next['starts']->copy()->subMinutes(\App\Support\MassTime::CHECKIN_EARLY); @endphp
                    <p class="mass-next"><i class="bi bi-clock" aria-hidden="true"></i>
                        {{ __('giya.mass.next', ['when' => $next['starts']->isToday() ? $next['starts']->format('g:i A') : $next['starts']->translatedFormat('D g:i A'), 'time' => $opens->format('g:i A')]) }}</p>
                @endif
                <div @class(['pb-where', 'is-ok' => $here])>
                    <i class="bi bi-{{ $here ? 'check-circle-fill' : 'geo-alt-fill' }}" aria-hidden="true"></i>
                    <span>{{ $here ? __('giya.mass.at', ['church' => $here->name]) : ($church ? __('giya.mass.needs_place_at', ['church' => $church->name]) : __('giya.mass.needs_place')) }}</span>
                </div>

                <form method="POST" action="{{ route('mass.store') }}" enctype="multipart/form-data"
                      class="vq-actions" id="pbForm" data-located="{{ $here ? '1' : '0' }}"
                      data-upload data-upload-label="{{ __('giya.mass.title') }}" data-upload-back="{{ route('profile') }}">
                    @csrf
                    @if ($church)<input type="hidden" name="church_id" value="{{ $church->id }}">@endif
                    <input type="hidden" name="lat" id="pbLat">
                    <input type="hidden" name="lng" id="pbLng">
                    <label class="vq-photo-pick" for="vqPhoto">
                        <img id="vqPreview" alt="" hidden>
                        <span id="vqPickText"><i class="bi bi-camera-fill" aria-hidden="true"></i> {{ __('giya.mass.photo') }}</span>
                    </label>
                    <input type="file" id="vqPhoto" name="photo" accept="image/jpeg,image/png,image/webp" capture="environment" class="visually-hidden" required>
                    <p class="vq-rule">{{ __('giya.mass.photo_rule') }}</p>
                    @error('photo')<p class="vq-error" role="alert">{{ $message }}</p>@enderror
                    @error('mass')<p class="vq-error" role="alert">{{ $message }}</p>@enderror
                    <p class="vq-error" id="pbGeoError" role="alert" hidden>{{ __('giya.book.no_location') }}</p>
                    <button type="submit" class="btn btn-primary vq-mark" id="pbSubmit" disabled>{{ __('giya.mass.submit') }}</button>
                </form>
            @endif
        </div>
    </article>
</div>
@endsection

@push('scripts')
<script src="{{ asset('assets/js/giya-passport.js') }}?v={{ filemtime(public_path('assets/js/giya-passport.js')) }}"></script>
<script src="{{ asset('assets/js/giya-place.js') }}?v={{ filemtime(public_path('assets/js/giya-place.js')) }}"></script>
<script>
// "Ready in 42 min": counts down to the end of Mass.
(function () {
    const el = document.querySelector('[data-until]');
    if (!el) return;
    const until = new Date(el.dataset.until).getTime();
    const fmt = @json(__('giya.mass.ready_in', ['min' => ':min']));
    function tick() {
        const min = Math.ceil((until - Date.now()) / 60000);
        if (min <= 0) { el.textContent = el.dataset.ready; setTimeout(function () { location.reload(); }, 20000); return; }
        el.textContent = fmt.replace(':min', min);
        setTimeout(tick, 30000);
    }
    tick();
})();
</script>
@endpush
