@extends('layouts.app')
@section('title', __('giya.stamp.title'))

{{--
    After Mark visited (QuestController@stamp): the passport stamp for this
    church, any badge just earned, the next badge, and the way on.
--}}
@section('content')
@php
    $date = $stop->visited_at ?? now();
    $ring = mb_strtoupper(\Illuminate\Support\Str::limit($church->name, 34, '')).' · '.mb_strtoupper((string) ($church->municipality ?: 'Cebu')).' ·';
    $last = ! $next;
@endphp
<div class="vq-page is-stamp">
    <div class="vq-stamp-card">
        <div class="vq-stamp-wrap">
            @include('passport.seal', ['church' => $church, 'stamp' => $book['stamp'], 'size' => 168])
        </div>

        <h1>{{ $book['stamp'] ? __('giya.book.approved_title') : __('giya.stamp.title') }}</h1>
        <p class="vq-lead">
            @if ($book['stamp'])
                {{ __('giya.book.approved_body', ['church' => $church->name]) }}
            @else
                {{ __('giya.book.progress_body', ['church' => $church->name, 'got' => $book['got'], 'need' => $book['need']]) }}
            @endif
        </p>
        <a class="vq-link" href="{{ route('passport.page', $church) }}">{{ __('giya.book.open_page') }}</a>

        @foreach ($newBadges as $b)
            <div class="vq-badge-new" role="status">
                <span class="vq-badge-medal" aria-hidden="true"><i class="bi bi-{{ $b['icon'] }}"></i></span>
                <div>
                    <small>{{ __('giya.stamp.new_badge') }}</small>
                    <b>{{ __('giya.badge.'.$b['key'].'_t') }}</b>
                    <span>{{ __('giya.badge.'.$b['key'].'_b') }}</span>
                </div>
            </div>
        @endforeach

        @if ($nextBadge)
            <div class="vq-next-badge">
                <div class="vq-progress-top">
                    <b>{{ __('giya.stamp.next_badge', ['badge' => __('giya.badge.'.$nextBadge['key'].'_t')]) }}</b>
                    <span>{{ __('giya.passport.progress', ['have' => $nextBadge['have'], 'goal' => $nextBadge['goal']]) }}</span>
                </div>
                <div class="vq-bar is-gold"><span style="width: {{ round($nextBadge['have'] / max(1, $nextBadge['goal']) * 100) }}%"></span></div>
            </div>
        @endif

        <div class="vq-stamp-actions">
            @if ($last)
                <a class="btn btn-primary vq-mark" href="{{ route('plan.show', ['itinerary' => $itinerary->id, 'rate' => 1]) }}">{{ __('giya.stamp.finish') }}</a>
            @else
                <a class="btn btn-primary vq-mark" href="{{ route('plan.show', $itinerary) }}">{{ __('giya.stamp.next_stop', ['church' => $next->church?->name]) }}</a>
            @endif
            <a class="vq-link" href="{{ route('profile', ['tab' => 'passport']) }}">{{ __('giya.stamp.passport') }}</a>
        </div>
    </div>
</div>
@endsection
