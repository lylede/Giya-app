@extends('layouts.admin')
@section('title', $event->title.': pilgrims')
@section('page-title', $event->title)
@section('page-subtitle', 'Pilgrims taking part, their photos, and those waiting for you')

@section('content')
<a class="pp-back" href="{{ route('admin.passport') }}"><i class="bi bi-chevron-left"></i> All Faith Quest events</a>

<div class="stat-row">
    <x-stat-tile icon="giya-pilgrim" label="Taking part" :value="$counts['taking']" tone="primary" />
    <x-stat-tile icon="giya-tally" label="Waiting for you" :value="$counts['waiting']" tone="gold" />
    <x-stat-tile icon="giya-candle" label="Approved" :value="$counts['approved']" tone="green" />
    <x-stat-tile icon="giya-comment" label="Sent back" :value="$counts['rejected']" tone="primary" />
</div>

<div class="card adm-panel">
    <div class="pl-head">
        <div>
            <h2 class="dm-panel-title">Pilgrims</h2>
            <p class="pl-sub">
                {{ $event->isFeast() ? 'Feast day of '.($event->municipality ?? 'a town').'. ' : '' }}
                {{ $event->tasks->count() }} {{ \Illuminate\Support\Str::plural('task', $event->tasks->count()) }},
                {{ $event->stamps }} {{ \Illuminate\Support\Str::plural('stamp', (int) $event->stamps) }} when approved.
                @if ($event->needsReview()) Photo tasks are checked here before the stamps are given. @else No photo tasks, so stamps are given when every task is done. @endif
            </p>
        </div>
        <nav class="sm-tabs is-inline" aria-label="Which pilgrims">
            <a href="{{ route('admin.passport.events.pilgrims', [$event, 'show' => 'waiting']) }}" @class(['sm-tab', 'is-on' => $show === 'waiting'])>Waiting @if ($counts['waiting'])<b class="sm-tab-count">{{ $counts['waiting'] }}</b>@endif</a>
            <a href="{{ route('admin.passport.events.pilgrims', [$event, 'show' => 'all']) }}" @class(['sm-tab', 'is-on' => $show === 'all'])>Everyone</a>
        </nav>
    </div>

    @if ($rows->isEmpty())
        <x-empty-state icon="giya-pilgrim" :title="$show === 'waiting' ? 'Nobody is waiting' : 'Nobody has started yet'"
                       desc="Pilgrims appear here once they do their first task." />
    @else
        <ul class="ep-list">
            @foreach ($rows as $r)
                <li @class(['ep-row', 'is-waiting' => $r['state'] === 'Pending'])>
                    <div class="ep-who">
                        <b>{{ $r['user']->name }}</b>
                        <span>{{ $r['user']->email }}</span>
                        @php
                            $badge = ['Pending' => ['Waiting for you', 'badge-gold'], 'Approved' => ['Approved', 'badge-green'],
                                'Rejected' => ['Sent back', 'badge-brown'], 'In progress' => [$r['got'].' of '.$r['need'].' tasks', 'badge-brown']][$r['state']];
                        @endphp
                        <span class="badge {{ $badge[1] }}">{{ $badge[0] }}</span>
                        @if ($r['state'] === 'Rejected' && $r['done']->review_note)<small class="ep-note">Your note: {{ $r['done']->review_note }}</small>@endif
                    </div>

                    <ul class="ep-tasks">
                        @foreach ($r['tasks'] as $t)
                            <li @class(['is-done' => $t['done']])>
                                @if ($t['done'] && $t['done']->photo())
                                    <a href="{{ $t['done']->photo() }}" target="_blank" rel="noopener"><img src="{{ $t['done']->photo() }}" alt="{{ $t['task']->title }} by {{ $r['user']->name }}" loading="lazy"></a>
                                @else
                                    <span class="ep-tick" aria-hidden="true"><i class="bi {{ $t['done'] ? 'bi-check-lg' : 'bi-dash' }}"></i></span>
                                @endif
                                <small>{{ $t['task']->title }}@if ($t['done']?->church)<br><span>{{ $t['done']->church->name }}</span>@endif</small>
                            </li>
                        @endforeach
                    </ul>

                    @if ($r['state'] === 'Pending')
                        <div class="ep-actions">
                            <form method="POST" action="{{ route('admin.passport.completions.approve', $r['done']) }}">
                                @csrf @method('PATCH')
                                <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-check-lg"></i> Approve, give {{ $event->stamps }} {{ \Illuminate\Support\Str::plural('stamp', (int) $event->stamps) }}</button>
                            </form>
                            <form method="POST" action="{{ route('admin.passport.completions.reject', $r['done']) }}" class="mp-form">
                                @csrf @method('PATCH')
                                <input name="note" class="giya-input is-compact" maxlength="300" required placeholder="What to fix, e.g. the photo is too dark" aria-label="What to fix">
                                <button type="submit" class="btn btn-outline btn-sm">Send back</button>
                            </form>
                        </div>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
</div>
@endsection
