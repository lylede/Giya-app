{{-- An approved trip story, with the trip's quest photos. Params: $story --}}
@php $photos = \App\Http\Controllers\TripStoryController::photos($story->itinerary->loadMissing('stops'))->take(4); @endphp
<article class="story-card">
    <h3>{{ $story->title }}</h3>
    <p class="story-by">{{ __('giya.story.by', ['name' => $story->user?->firstName() ?? __('giya.story.a_pilgrim'), 'date' => $story->updated_at->translatedFormat('M j, Y')]) }}</p>
    <p class="story-text">{{ $story->body }}</p>
    @if ($photos->isNotEmpty())
        <ul class="story-photos">
            @foreach ($photos as $p)<li><img src="{{ $p->photo() }}" alt="{{ $p->church->name ?? '' }}" loading="lazy"></li>@endforeach
        </ul>
    @endif
</article>
