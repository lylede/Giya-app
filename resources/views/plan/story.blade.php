@extends('layouts.app')
@section('title', __('giya.story.title'))

{{-- Write the story of a finished trip (TripStoryController). --}}
@section('content')
<div class="vq-page is-quest">
    <a class="vq-back" href="{{ route('plan.show', $itinerary) }}"><i class="bi bi-chevron-left" aria-hidden="true"></i> {{ $itinerary->name }}</a>

    <article class="vq-card">
        <div class="vq-card-body">
            <span class="vq-eyebrow">{{ __('giya.story.eyebrow') }}</span>
            <h1>{{ __('giya.story.title') }}</h1>
            <p class="vq-lead">{{ __('giya.story.lead') }}</p>

            @if ($story)
                <div @class(['pb-where', 'is-ok' => $story->status === 'Approved'])>
                    <i class="bi bi-{{ $story->status === 'Approved' ? 'check-circle-fill' : 'hourglass-split' }}" aria-hidden="true"></i>
                    <span>{{ __('giya.story.status_'.strtolower($story->status)) }}</span>
                </div>
            @endif

            <form method="POST" action="{{ route('plan.story.save', $itinerary) }}" class="vq-actions story-form">
                @csrf
                <label class="vq-label" for="stTitle">{{ __('giya.story.title_label') }}</label>
                <input id="stTitle" name="title" class="giya-input" maxlength="120" required value="{{ old('title', $story->title ?? $itinerary->name) }}">
                @error('title')<p class="vq-error" role="alert">{{ $message }}</p>@enderror

                <label class="vq-label" for="stBody">{{ __('giya.story.body_label') }}</label>
                <textarea id="stBody" name="body" class="giya-input" rows="8" maxlength="4000" required placeholder="{{ __('giya.story.body_ph') }}">{{ old('body', $story->body ?? '') }}</textarea>
                @error('body')<p class="vq-error" role="alert">{{ $message }}</p>@enderror

                @if ($photos->isNotEmpty())
                    <p class="vq-label">{{ __('giya.story.photos') }}</p>
                    <ul class="story-photos">
                        @foreach ($photos as $p)
                            <li><img src="{{ $p->photo() }}" alt="{{ $p->church->name ?? '' }}" loading="lazy"></li>
                        @endforeach
                    </ul>
                @endif

                <button type="submit" class="btn btn-primary vq-mark">{{ $story ? __('giya.story.update') : __('giya.story.send') }}</button>
            </form>
        </div>
    </article>
</div>
@endsection
