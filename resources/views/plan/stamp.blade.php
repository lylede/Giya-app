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
        <svg class="vq-stamp" viewBox="0 0 200 200" role="img"
             aria-label="{{ __('giya.stamp.aria', ['church' => $church->name, 'date' => $date->translatedFormat('j F Y')]) }}">
            <defs><path id="vqRing" d="M100 100 m-74 0 a74 74 0 1 1 148 0 a74 74 0 1 1 -148 0"/></defs>
            <circle cx="100" cy="100" r="94" fill="none" stroke="currentColor" stroke-width="4"/>
            <circle cx="100" cy="100" r="86" fill="none" stroke="currentColor" stroke-width="1.5"/>
            <circle cx="100" cy="100" r="58" class="vq-stamp-fill" stroke="currentColor" stroke-width="1.5"/>
            <text font-size="12.5" font-weight="800" fill="currentColor" letter-spacing="1.6"><textPath href="#vqRing" textLength="460">{{ $ring }}</textPath></text>
            <path d="M100 66v38M86 80h28" stroke="currentColor" stroke-width="6" stroke-linecap="round"/>
            <text x="100" y="128" text-anchor="middle" font-size="12" font-weight="800" fill="currentColor">{{ mb_strtoupper($date->translatedFormat('j M Y')) }}</text>
            <text x="100" y="143" text-anchor="middle" font-size="9.5" font-weight="700" fill="currentColor">{{ mb_strtoupper(__('giya.stamp.stop', ['n' => $position, 'total' => $total])) }}</text>
        </svg>

        <h1>{{ __('giya.stamp.title') }}</h1>
        <p class="vq-lead">{{ __('giya.stamp.body', ['church' => $church->name, 'done' => $quests, 'total' => $questsOf]) }}</p>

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
