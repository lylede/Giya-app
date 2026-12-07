@extends('layouts.admin')
@section('title', 'Trip stories')
@section('page-title', 'Feedback')
@section('page-subtitle', 'Stories pilgrims share about their trips: shared at once, edit or remove here')

@section('content')

@include('admin.partials.feedback-tabs')

<nav class="sm-tabs" aria-label="Story status">
    @foreach (array_filter(['Pending' => ($counts['Pending'] ?? 0) ? 'Waiting (from before)' : null, 'Approved' => 'Shared', 'Rejected' => 'Removed']) as $key => $label)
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
                        <button class="btn btn-primary btn-sm"><i class="bi bi-check-lg"></i> {{ $s->status === 'Rejected' ? 'Share again' : 'Share' }}</button>
                    </form>
                @endif
                <button type="button" class="btn btn-outline btn-sm" onclick="this.closest('.st-card').classList.toggle('is-editing')"><i class="bi bi-pencil-square"></i> Edit</button>
                @if ($s->status !== 'Rejected')
                    <form method="POST" action="{{ route('admin.stories.update', $s) }}" class="mp-form">@csrf @method('PATCH')
                        <input type="hidden" name="status" value="Rejected">
                        <input name="reason" class="giya-input is-compact" maxlength="200" required placeholder="Why remove it" aria-label="Why remove this story">
                        <button class="btn btn-outline btn-sm is-danger-text">Remove</button>
                    </form>
                @endif
            </div>
        </div>
        {{-- Edit in place: fix a typo or an unsuitable line; the pilgrim is told. --}}
        <form method="POST" action="{{ route('admin.stories.update', $s) }}" class="st-edit">@csrf @method('PATCH')
            <input name="title" class="giya-input" maxlength="120" required value="{{ $s->title }}" aria-label="Title">
            <textarea name="body" class="giya-input" rows="5" maxlength="4000" required aria-label="Story">{{ $s->body }}</textarea>
            <div class="st-edit-foot">
                <button type="button" class="btn btn-ghost btn-sm" onclick="this.closest('.st-card').classList.remove('is-editing')">Cancel</button>
                <button type="submit" class="btn btn-primary btn-sm">Save changes</button>
            </div>
        </form>
        <p class="st-body">{{ $s->body }}</p>
    </article>
@empty
    <x-empty-state icon="pencil-square" title="Nothing here" desc="Stories appear here when pilgrims write about a finished trip." />
@endforelse

<div class="mt-3"><x-pagination :paginator="$stories" /></div>
@endsection
