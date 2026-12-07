@extends('layouts.admin')
@section('title', $event->title.': pilgrims')
@section('page-title', $event->title)
@section('page-subtitle', 'Pilgrims taking part, their photos, and their stamps')

@section('content')
<a class="pp-back" href="{{ route('admin.passport') }}"><i class="bi bi-chevron-left"></i> All Faith Quest events</a>

<div class="stat-row">
    <x-stat-tile icon="giya-pilgrim" label="Taking part" :value="$counts['taking']" tone="primary" />
    <x-stat-tile icon="giya-tally" label="Photos to check" :value="$counts['waiting']" tone="gold" />
    <x-stat-tile icon="giya-candle" label="Finished" :value="$counts['approved']" tone="green" />
    <x-stat-tile icon="giya-comment" label="Stamps removed" :value="$counts['rejected']" tone="primary" />
</div>

<div class="card adm-panel">
    <div class="pl-head">
        <div>
            <h2 class="dm-panel-title">Pilgrims</h2>
            <p class="pl-sub">
                {{ $event->isFeast() ? 'Feast day of '.($event->municipality ?? 'a town').'. ' : '' }}
                {{ $event->tasks->count() }} {{ \Illuminate\Support\Str::plural('task', $event->tasks->count()) }},
                {{ $event->stamps }} {{ \Illuminate\Support\Str::plural('stamp', (int) $event->stamps) }} each.
                Stamps are given as soon as every task is done.
                @if ($event->needsReview()) Check the photos here: keep the stamps, change how many, or remove them with a note the pilgrim sees. @endif
            </p>
        </div>
        <nav class="sm-tabs is-inline" aria-label="Which pilgrims">
            <a href="{{ route('admin.passport.events.pilgrims', [$event, 'show' => 'waiting']) }}" @class(['sm-tab', 'is-on' => $show === 'waiting'])>To check @if ($counts['waiting'])<b class="sm-tab-count">{{ $counts['waiting'] }}</b>@endif</a>
            <a href="{{ route('admin.passport.events.pilgrims', [$event, 'show' => 'all']) }}" @class(['sm-tab', 'is-on' => $show === 'all'])>Everyone</a>
        </nav>
    </div>

    @if ($rows->isEmpty())
        <x-empty-state icon="giya-pilgrim" :title="$show === 'waiting' ? 'Nothing to check' : 'Nobody has started yet'"
                       desc="Pilgrims appear here once they do their first task." />
    @else
        <ul class="ep-list">
            @foreach ($rows as $r)
                <li @class(['ep-row', 'is-waiting' => in_array($r['state'], ['Pending', 'To check'], true)])>
                    <div class="ep-who">
                        <b>{{ $r['user']->name }}</b>
                        <span>{{ $r['user']->email }}</span>
                        @php
                            $kept = \App\Models\CardStamp::kept()->where('user_id', $r['user']->id)->where('source', 'event')->where('source_id', $event->id)->count();
                            $badge = ['Pending' => ['Waiting for you (no stamps yet)', 'badge-gold'], 'To check' => ['To check, '.$kept.' '.\Illuminate\Support\Str::plural('stamp', $kept).' given', 'badge-gold'],
                                'Approved' => ['Checked, '.$kept.' '.\Illuminate\Support\Str::plural('stamp', $kept), 'badge-green'],
                                'Rejected' => ['Stamps removed', 'badge-brown'], 'In progress' => [$r['got'].' of '.$r['need'].' tasks', 'badge-brown']][$r['state']];
                        @endphp
                        <span class="badge {{ $badge[1] }}">{{ $badge[0] }}</span>
                        @if ($r['state'] === 'Rejected' && $r['done']->review_note)<small class="ep-note">Your note: {{ $r['done']->review_note }}. Redoing a task gives the stamps back.</small>@endif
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

                    @if ($r['done'])
                        <div class="ep-actions">
                            @if (in_array($r['state'], ['Pending', 'To check'], true))
                                <form method="POST" action="{{ route('admin.passport.completions.approve', $r['done']) }}">
                                    @csrf @method('PATCH')
                                    <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-check-lg"></i> {{ $r['state'] === 'Pending' ? 'Approve, give '.$event->stamps.' '.\Illuminate\Support\Str::plural('stamp', (int) $event->stamps) : 'Looks fine' }}</button>
                                </form>
                            @endif
                            {{-- Change how many stamps this pilgrim keeps; 0 removes them with the note. --}}
                            <form method="POST" action="{{ route('admin.passport.completions.stamps', $r['done']) }}" class="mp-form ep-change">
                                @csrf @method('PATCH')
                                <label class="ep-change-n">Stamps <input type="number" name="stamps" class="giya-input is-compact" min="0" max="7"
                                       value="{{ $r['state'] === 'Rejected' ? $event->stamps : $kept }}" aria-label="Stamps {{ $r['user']->name }} keeps"></label>
                                <input name="note" class="giya-input is-compact" maxlength="300" placeholder="Note for the pilgrim (needed when 0)" aria-label="Note for the pilgrim">
                                <button type="submit" class="btn btn-outline btn-sm">{{ $r['state'] === 'Rejected' ? 'Give back' : 'Change' }}</button>
                            </form>
                            @if ($r['state'] !== 'Rejected')
                                <form method="POST" action="{{ route('admin.passport.completions.reject', $r['done']) }}" class="mp-form">
                                    @csrf @method('PATCH')
                                    <input name="note" class="giya-input is-compact" maxlength="300" required placeholder="Why, e.g. the photo is not of the church" aria-label="Why remove the stamps">
                                    <button type="submit" class="btn btn-outline btn-sm is-danger-text">Remove stamps</button>
                                </form>
                            @endif
                        </div>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
</div>
@endsection
