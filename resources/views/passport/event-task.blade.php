@extends('layouts.app')
@section('title', $task->title)

{{-- One task of a passport event, done at a church (PassportEventController@task). --}}
@section('content')
<div class="vq-page is-quest">
    <a class="vq-back" href="{{ route('passport.event', $event) }}"><i class="bi bi-chevron-left" aria-hidden="true"></i> {{ __('giya.book.back_page', ['church' => $event->title]) }}</a>

    <article class="vq-card">
        <header class="vq-hero">
            @if ($event->church)<img src="{{ $event->church->imagePath() }}" alt="">@endif
            <div class="vq-hero-text">
                <span>{{ $event->title }}</span>
                <h1>{{ $task->title }}</h1>
            </div>
            @if ($done)<span class="vq-done-tag"><i class="bi bi-check-lg" aria-hidden="true"></i> {{ __('giya.quest.done') }}</span>@endif
        </header>

        <div class="vq-card-body">
            @if ($task->description)<p class="vq-lead">{{ $task->description }}</p>@endif

            <div @class(['pb-where', 'is-ok' => $checkedIn])>
                <i class="bi bi-{{ $checkedIn ? 'check-circle-fill' : 'geo-alt-fill' }}" aria-hidden="true"></i>
                <span>
                    @if ($checkedIn)
                        {{ __('giya.book.checked_in') }}
                    @elseif ($event->church)
                        {{ __('giya.book.needs_place', ['church' => $event->church->name]) }}
                    @else
                        {{ __('giya.events.needs_any') }}
                    @endif
                </span>
            </div>

            @if ($running)
                <form method="POST" action="{{ route('passport.event.collect', [$event, $task]) }}" @if ($task->needs_photo) enctype="multipart/form-data" @endif
                      class="vq-actions" id="pbForm" data-located="{{ $checkedIn ? '1' : '0' }}"
                      data-upload data-upload-label="{{ $task->title }}" data-upload-back="{{ route('passport.event', $event) }}">
                    @csrf
                    <input type="hidden" name="lat" id="pbLat">
                    <input type="hidden" name="lng" id="pbLng">
                    @if ($task->needs_photo)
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
                    <button type="submit" class="btn btn-primary vq-mark" id="pbSubmit" @disabled($task->needs_photo)>
                        {{ $task->needs_photo ? __('giya.quest.save_photo') : __('giya.book.did_it') }}
                    </button>
                </form>
            @else
                <p class="vq-error">{{ __('giya.events.not_running') }}</p>
            @endif
        </div>
    </article>
</div>
@endsection

@push('scripts')
<script src="{{ asset('assets/js/giya-passport.js') }}?v={{ filemtime(public_path('assets/js/giya-passport.js')) }}"></script>
@endpush
