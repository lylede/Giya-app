@extends('layouts.app')
@section('title', __('giya.quest.heading'))

{{--
    Visit quests at one stop of a pilgrimage (QuestController@index).
    A phone shows the church, then the quests. A computer puts the church on
    the left and the quests beside it. Mark visited unlocks after one quest.
--}}
@section('content')
@php
    // Names, icons and which quests count for the trip's stamps come from
    // the administrator's setup (QuestSetup).
    $highlight = $church->highlights->first();
    $questTitle = fn ($key) => \App\Support\QuestSetup::title($key, $stations, $church);
    $questSub = fn ($key) => \App\Support\QuestSetup::sub($key, $stations, $highlight?->title, $church);
    $anyForStamps = collect($quests)->contains('stamps', true);
    $pct = count($quests) ? round($done / count($quests) * 100) : 0;
@endphp
<div class="vq-page">
    <a class="vq-back" href="{{ route('plan.show', $itinerary) }}"><i class="bi bi-chevron-left" aria-hidden="true"></i> {{ __('giya.quest.back_trip') }}</a>

    <div class="vq-layout">
        <aside class="vq-church">
            <img class="vq-church-photo" src="{{ $church->imagePath() }}" alt="{{ $church->name }}">
            <div class="vq-church-body">
                <span class="vq-chip">{{ $stop->is_visited ? __('giya.quest.visited_chip') : __('giya.quest.arrived') }} · {{ __('giya.quest.stop_of', ['n' => $position, 'total' => $total]) }}</span>
                <h1 class="vq-church-name">{{ $church->name }}</h1>
                <span class="vq-church-sub">{{ $itinerary->type }}@if ($church->municipality) · {{ $church->municipality }}@endif</span>
            </div>
        </aside>

        <section class="vq-main" aria-labelledby="vqHeading">
            <div class="vq-progress">
                <div class="vq-progress-top">
                    <h2 id="vqHeading">{{ __('giya.quest.heading') }}</h2>
                    <span>{{ __('giya.quest.progress', ['done' => $done, 'total' => count($quests)]) }}</span>
                </div>
                <div class="vq-bar" role="progressbar" aria-valuemin="0" aria-valuemax="{{ count($quests) }}" aria-valuenow="{{ $done }}" aria-label="{{ __('giya.quest.progress', ['done' => $done, 'total' => count($quests)]) }}">
                    <span style="width: {{ $pct }}%"></span>
                </div>
            </div>

            <ul class="vq-list">
                @foreach ($quests as $q)
                    <li>
                        <a @class(['vq-item', 'is-done' => $q['done'], 'is-next' => ! $q['done'] && $loop->index === collect($quests)->search(fn ($x) => ! $x['done'])])
                           href="{{ route('plan.quests.show', ['itinerary' => $itinerary->id, 'stop' => $stop->id, 'quest' => $q['key']]) }}">
                            <span class="vq-item-icon" aria-hidden="true">
                                @if ($q['done'])@include('plan.quest-icon', ['kind' => 'done'])@else @include('partials.art', ['art' => \App\Support\QuestSetup::art($q['key'], $church)])@endif
                            </span>
                            <span class="vq-item-text">
                                <b>{{ $questTitle($q['key']) }}@if ($q['stamps'] ?? false) <span class="vq-stamp-tag"><i class="bi bi-star-fill" aria-hidden="true"></i> {{ __('giya.quest.for_stamps') }}</span>@endif</b>
                                @if ($questSub($q['key']))<small>{{ $questSub($q['key']) }}</small>@endif
                            </span>
                            @if ($q['done'])
                                <span class="vq-item-done">{{ __('giya.quest.done') }}</span>
                            @else
                                <i class="bi bi-chevron-right vq-item-go" aria-hidden="true"></i>
                            @endif
                        </a>
                    </li>
                @endforeach
            </ul>
            @if ($anyForStamps)
                <p class="vq-stamps-hint"><i class="bi bi-star-fill" aria-hidden="true"></i> {{ trans_choice('giya.quest.stamps_hint', \App\Support\StampLedger::PER_TRIP, ['count' => \App\Support\StampLedger::PER_TRIP]) }}</p>
            @endif

            <div class="vq-foot">
                @if ($stop->is_visited)
                    <a class="btn btn-primary vq-mark" href="{{ route('plan.quests.stamp', ['itinerary' => $itinerary->id, 'stop' => $stop->id]) }}">
                        <i class="bi bi-award-fill" aria-hidden="true"></i> {{ __('giya.quest.visited') }}
                    </a>
                @else
                    <form method="POST" action="{{ route('plan.quests.mark', ['itinerary' => $itinerary->id, 'stop' => $stop->id]) }}">
                        @csrf
                        <button type="submit" class="btn btn-primary vq-mark" @disabled(! $canMark) aria-describedby="vqRule">
                            <i class="bi bi-check-circle-fill" aria-hidden="true"></i> {{ __('giya.quest.mark') }}
                        </button>
                    </form>
                    <p class="vq-rule" id="vqRule">{{ __('giya.quest.need_one') }}</p>
                @endif
            </div>
        </section>
    </div>
</div>
@endsection
