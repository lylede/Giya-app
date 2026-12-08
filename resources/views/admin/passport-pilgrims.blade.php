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
                @if ($event->isNovena())
                    Novena of {{ $event->nightsNeeded() }} nights of Mass{{ $event->every_night ? ', every night in a row' : '' }},
                    {{ $event->stamps }} {{ \Illuminate\Support\Str::plural('stamp', (int) $event->stamps) }} each.
                    Each lit parol is one Mass stamp. Stamps are given on the last night. Mass photos are checked in Mass photos.
                @else
                {{ $event->tasks->count() }} {{ \Illuminate\Support\Str::plural('task', $event->tasks->count()) }},
                {{ $event->stamps }} {{ \Illuminate\Support\Str::plural('stamp', (int) $event->stamps) }} each.
                Stamps are given as soon as every task is done.
                @endif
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
                                'Rejected' => ['Stamps removed', 'badge-brown'], 'In progress' => [$r['got'].' of '.$r['need'].($r['novena'] ? ' nights' : ' tasks').($r['novena']['out'] ?? false ? ', cannot finish now' : ''), 'badge-brown']][$r['state']];
                        @endphp
                        <span class="badge {{ $badge[1] }}">{{ $badge[0] }}</span>
                        @if ($r['state'] === 'Rejected' && $r['done']->review_note)<small class="ep-note">Your note: {{ $r['done']->review_note }}. Redoing a task gives the stamps back.</small>@endif
                    </div>

                    @if ($r['novena'])
                        @php $nights = $r['novena']['lit']->values(); @endphp
                        <ol class="nv-parols is-small" aria-label="{{ $r['got'] }} of {{ $r['need'] }} nights">
                            @for ($i = 0; $i < $r['need']; $i++)
                                <li @class(['is-lit' => isset($nights[$i])]) title="{{ isset($nights[$i]) ? $nights[$i]->earned_at->format('M j').', '.($nights[$i]->church->name ?? '') : 'Night '.($i + 1) }}">
                                    @include('passport.parol', ['n' => $i + 1])
                                    <small>{{ isset($nights[$i]) ? $nights[$i]->earned_at->format('M j') : '' }}</small>
                                </li>
                            @endfor
                        </ol>
                        @if ($r['novena']['broken'] && ! $r['done'])<small class="ep-note">Missed a night, so it started again.</small>@endif
                    @endif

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
                        {{-- One tidy bar: keep, change the number, or remove with a note. --}}
                        <div class="ep-bar">
                            @if (in_array($r['state'], ['Pending', 'To check'], true))
                                <form method="POST" action="{{ route('admin.passport.completions.approve', $r['done']) }}">
                                    @csrf @method('PATCH')
                                    <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-check-lg"></i> {{ $r['state'] === 'Pending' ? 'Approve, give '.$event->stamps.' '.\Illuminate\Support\Str::plural('stamp', (int) $event->stamps) : 'Looks fine' }}</button>
                                </form>
                            @endif

                            <form method="POST" action="{{ route('admin.passport.completions.stamps', $r['done']) }}" class="ep-count">
                                @csrf @method('PATCH')
                                <label for="epN{{ $r['done']->id }}">Stamps</label>
                                <input type="number" id="epN{{ $r['done']->id }}" name="stamps" min="1" max="7" required
                                       value="{{ $r['state'] === 'Rejected' ? $event->stamps : max(1, $kept) }}">
                                <button type="submit">{{ $r['state'] === 'Rejected' ? 'Give back' : 'Save' }}</button>
                            </form>

                            @if ($r['state'] !== 'Rejected')
                                <button type="button" class="btn btn-ghost btn-sm ep-remove-open" aria-expanded="false"
                                        onclick="var row=this.closest('.ep-row');var on=row.classList.toggle('is-removing');this.setAttribute('aria-expanded',on);if(on)row.querySelector('.ep-remove input').focus();">
                                    <i class="bi bi-trash3"></i> Remove stamps
                                </button>
                            @endif
                        </div>
                        @if ($r['state'] !== 'Rejected')
                            <form method="POST" action="{{ route('admin.passport.completions.reject', $r['done']) }}" class="ep-remove">
                                @csrf @method('PATCH')
                                <input name="note" class="giya-input is-compact" maxlength="300" required placeholder="Why? The pilgrim sees this, e.g. the photo is not of the church" aria-label="Why remove the stamps">
                                <button type="button" class="btn btn-ghost btn-sm" onclick="this.closest('.ep-row').classList.remove('is-removing')">Cancel</button>
                                <button type="submit" class="btn btn-danger btn-sm">Remove stamps</button>
                            </form>
                        @endif
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
</div>
@endsection
