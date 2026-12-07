@extends('layouts.app')
@section('title', __('giya.mass.title'))

{{-- Sunday Mass check-in with a photo (MassCheckInController). --}}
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
            @elseif (! $isWeekend)
                <div class="pb-where">
                    <i class="bi bi-calendar-event-fill" aria-hidden="true"></i>
                    <span>{{ __('giya.mass.not_weekend') }}</span>
                </div>
            @else
                <div @class(['pb-where', 'is-ok' => $here])>
                    <i class="bi bi-{{ $here ? 'check-circle-fill' : 'geo-alt-fill' }}" aria-hidden="true"></i>
                    <span>{{ $here ? __('giya.mass.at', ['church' => $here->name]) : ($church ? __('giya.book.needs_place', ['church' => $church->name]) : __('giya.mass.needs_place')) }}</span>
                </div>

                <form method="POST" action="{{ route('mass.store') }}" enctype="multipart/form-data"
                      class="vq-actions" id="pbForm" data-located="{{ $here ? '1' : '0' }}">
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
@endpush
