@extends('layouts.app')
@section('title', __('giya.book.page_title', ['church' => $church->name]))

{{--
    One church's page in the Pilgrim Passport, like a visa page: the badges
    to collect there, and the church stamp once every required one is in.
--}}
@section('content')
<div class="pb-wrap">
    {{-- The church's information page is where this page is opened from. --}}
    <a class="vq-back" href="{{ route('churches.show', $church) }}"><i class="bi bi-chevron-left" aria-hidden="true"></i> {{ __('giya.book.back_church') }}</a>

    <article @class(['pb-page', 'is-approved' => $stamp])>
        <header class="pb-head">
            <img class="pb-photo" src="{{ $church->imagePath() }}" alt="">
            <div class="pb-head-text">
                <span class="pb-kicker">{{ __('giya.book.kicker') }}</span>
                <h1>{{ $church->name }}</h1>
                <p>{{ $church->municipality ?: $church->location }}</p>
            </div>
            <div @class(['pb-seal-spot', 'is-new' => $justStamped])>
                @include('passport.seal', ['church' => $church, 'stamp' => $stamp, 'size' => 132])
            </div>
        </header>

        <div class="pb-status">
            @if ($stamp)
                <b>{{ __('giya.book.approved_title') }}</b>
                <span>{{ __('giya.book.approved_on', ['date' => $stamp->stamped_at->translatedFormat('F j, Y')]) }}</span>
            @else
                <b>{{ __('giya.book.got_of', ['got' => $got, 'need' => $need]) }}</b>
                <span>{{ __('giya.book.how') }}</span>
            @endif
            <span class="pb-bar" aria-hidden="true"><span style="width: {{ round($got / max(1, $need) * 100) }}%"></span></span>
        </div>

        <ul class="pb-badges">
            @foreach ($badges as $b)
                <li @class(['pb-badge', 'is-done' => $b['done']])>
                    <span class="pb-badge-icon" aria-hidden="true">@if ($b['done'])@include('plan.quest-icon', ['kind' => 'done'])@else @include('partials.art', ['art' => $b['art'] ?? 'flag'])@endif</span>
                    <div class="pb-badge-text">
                        <b>{{ $b['title'] }}</b>
                        @if ($b['desc'])<span>{{ $b['desc'] }}</span>@endif
                        <small>
                            {{ $b['required'] ? __('giya.book.required') : __('giya.book.optional') }}
                            @if ($b['done']) · {{ __('giya.book.collected_on', ['date' => $b['done']->completed_at?->translatedFormat('M j, Y')]) }}@endif
                        </small>
                    </div>
                    @if ($b['done'])
                        @if ($b['done']->photo())
                            <img class="pb-badge-photo" src="{{ $b['done']->photo() }}" alt="{{ $b['title'] }}" loading="lazy">
                        @endif
                    @else
                        <a class="btn btn-primary btn-sm" href="{{ route('passport.badge', [$church, $b['key']]) }}">{{ __('giya.book.collect') }}</a>
                    @endif
                </li>
            @endforeach
        </ul>
    </article>
</div>
@endsection
