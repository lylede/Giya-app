@extends('layouts.app')
@section('title', $event->title)

{{--
    A passport event for pilgrims: its tasks, each done at a church, and
    the event stamp once all are done.
--}}
@section('content')
<div class="pb-wrap">
    <a class="vq-back" href="{{ route('profile').'#passport' }}"><i class="bi bi-chevron-left" aria-hidden="true"></i> {{ __('giya.book.back') }}</a>

    @php
        // Pending: photos waiting for an administrator. Rejected: redo a task to send again.
        $state = $finished ? ($finished->status ?? 'Approved') : null;
        $approved = $state === 'Approved';
    @endphp
    <article @class(['pb-page', 'is-event', 'is-approved' => $approved])>
        <header class="pb-head is-event">
            <div class="pb-head-text">
                <span class="pb-kicker">{{ $event->isFeast() && $event->municipality ? __('giya.events.feast_of', ['town' => $event->municipality]) : __('giya.events.kicker') }}</span>
                <h1>{{ $event->title }}</h1>
                <p>
                    {{ $event->church ? $event->church->name : __('giya.events.any_church') }}
                    · {{ __('giya.events.until', ['date' => $event->ends_on->translatedFormat('M j, Y')]) }}
                </p>
                @if ($event->rewardLabel())
                    <p class="pb-event-reward"><i class="bi bi-gift" aria-hidden="true"></i> {{ __('giya.events.reward', ['reward' => $event->rewardLabel()]) }}</p>
                @endif
            </div>
            <div @class(['pb-seal-spot', 'is-new' => $justDone])>
                @include('passport.seal', ['title' => $event->title, 'place' => $event->church->name ?? __('giya.events.any_place'),
                    'date' => $approved ? $finished->completed_at : null, 'glyph' => 'star', 'size' => 132, 'id' => 'ev'.$event->id])
            </div>
        </header>

        @if ($event->description)
            <p class="pb-event-desc">{{ $event->description }}</p>
        @endif

        <div class="pb-status">
            @if ($state === 'Approved')
                <b>{{ __('giya.events.finished') }}</b>
                <span>{{ __('giya.book.approved_on', ['date' => ($finished->reviewed_at ?? $finished->completed_at)->translatedFormat('F j, Y')]) }}</span>
            @elseif ($state === 'Pending')
                <b class="pb-status-wait"><i class="bi bi-hourglass-split" aria-hidden="true"></i> {{ __('giya.events.waiting_title') }}</b>
                <span>{{ trans_choice('giya.events.waiting_body', $event->stamps ?? 1, ['count' => $event->stamps ?? 1]) }}</span>
            @elseif ($state === 'Rejected')
                <b class="pb-status-no"><i class="bi bi-x-circle" aria-hidden="true"></i> {{ __('giya.events.rejected_label') }}</b>
                @if ($finished->review_note)<span class="pb-review-note">{{ $finished->review_note }}</span>@endif
                <span>{{ __('giya.events.rejected_how') }}</span>
            @else
                <b>{{ __('giya.events.got_of', ['got' => $got, 'need' => $need]) }}</b>
                <span>{{ $event->isRunning() ? __('giya.events.how') : __('giya.events.not_running') }}</span>
            @endif
            <span class="pb-bar" aria-hidden="true"><span style="width: {{ round($got / max(1, $need) * 100) }}%"></span></span>
        </div>

        <ul class="pb-badges">
            @foreach ($tasks as $i => $t)
                <li @class(['pb-badge', 'is-done' => $t['done']])>
                    <span class="pb-badge-icon" aria-hidden="true">
                        @if ($t['done'])<i class="bi bi-check-lg"></i>@else<b class="pb-badge-n">{{ $i + 1 }}</b>@endif
                    </span>
                    <div class="pb-badge-text">
                        <b>{{ $t['task']->title }}</b>
                        @if ($t['task']->description)<span>{{ $t['task']->description }}</span>@endif
                        <small>
                            {{ $t['task']->needs_photo ? __('giya.events.photo_task') : __('giya.events.plain_task') }}
                            @if ($t['done']) · {{ __('giya.book.collected_on', ['date' => $t['done']->completed_at?->translatedFormat('M j, Y')]) }}@endif
                        </small>
                    </div>
                    @if ($t['done'])
                        @if ($t['done']->photo())<img class="pb-badge-photo" src="{{ $t['done']->photo() }}" alt="{{ $t['task']->title }}" loading="lazy">@endif
                        @if ($state === 'Rejected' && $event->isRunning())
                            <a class="btn btn-ghost btn-sm" href="{{ route('passport.event.task', [$event, $t['task']]) }}">{{ __('giya.events.redo') }}</a>
                        @endif
                    @elseif ($event->isRunning())
                        <a class="btn btn-primary btn-sm" href="{{ route('passport.event.task', [$event, $t['task']]) }}">{{ __('giya.book.collect') }}</a>
                    @endif
                </li>
            @endforeach
        </ul>
    </article>
</div>
@endsection
