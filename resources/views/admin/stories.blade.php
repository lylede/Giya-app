@extends('layouts.admin')
@section('title', 'Trip stories')
@section('page-title', 'Feedback')
@section('page-subtitle', 'Stories pilgrims wrote about their trips')

@section('content')

@include('admin.partials.feedback-tabs')

<nav class="sm-tabs" aria-label="Story status">
    @foreach (['Pending' => 'Waiting', 'Approved' => 'Approved', 'Rejected' => 'Turned down'] as $key => $label)
        <a href="{{ route('admin.stories', ['status' => $key]) }}" @class(['sm-tab', 'is-on' => $status === $key])>
            {{ $label }} <b>{{ $counts[$key] ?? 0 }}</b>
        </a>
    @endforeach
</nav>

@forelse ($stories as $s)
    <article class="card adm-panel st-card">
        <div class="st-head">
            <div>
                <h2 class="dm-panel-title">{{ $s->title }}</h2>
                <p class="pl-sub">{{ $s->user->name ?? 'Deleted user' }} · {{ $s->itinerary?->name }} · {{ $s->itinerary?->stops->pluck('church.name')->filter()->join(', ') }}</p>
            </div>
            <div class="st-actions">
                @if ($s->status !== 'Approved')
                    <form method="POST" action="{{ route('admin.stories.update', $s) }}">@csrf @method('PATCH')
                        <input type="hidden" name="status" value="Approved">
                        <button class="btn btn-primary btn-sm"><i class="bi bi-check-lg"></i> Approve</button>
                    </form>
                @endif
                @if ($s->status !== 'Rejected')
                    <form method="POST" action="{{ route('admin.stories.update', $s) }}">@csrf @method('PATCH')
                        <input type="hidden" name="status" value="Rejected">
                        <button class="btn btn-outline btn-sm">Turn down</button>
                    </form>
                @endif
            </div>
        </div>
        <p class="st-body">{{ $s->body }}</p>
    </article>
@empty
    <x-empty-state icon="pencil-square" title="Nothing here" desc="Stories appear here when pilgrims write about a finished trip." />
@endforelse

<div class="mt-3"><x-pagination :paginator="$stories" /></div>
@endsection
