{{--
    One comment on a church's Comments tab, as on Facebook: the writer's
    photo (in the frame they earned), a bubble with their name and words,
    then when, and Delete on your own. Also returned to the page as HTML
    right after posting (ChurchCommentController).
--}}
@php $who = $feedback->user; $mine = auth()->check() && $feedback->user_id === auth()->id(); @endphp
<article @class(['cm-item', 'is-fresh' => $fresh ?? false]) id="comment-{{ $feedback->id }}">
    <span class="cm-photo">
        @if ($who && ($cf = \App\Support\PilgrimFrame::for($who)))
            @include('profile.gold-frame', ['user' => $who, 'finish' => $cf, 'mini' => true, 'fid' => 'gfc'.$feedback->id])
        @else
            <span class="cm-avatar" aria-hidden="true">
                @if ($who?->avatarPath())<img src="{{ $who->avatarPath() }}" alt="" loading="lazy">@else{{ $who?->initials() ?? '?' }}@endif
            </span>
        @endif
    </span>
    <div class="cm-main">
        <div class="cm-bubble">
            <b class="cm-name">{{ $who->name ?? __('giya.comments.someone') }}</b>
            <p>{!! nl2br(e($feedback->comment)) !!}</p>
        </div>
        @if ($feedback->photo())
            <img class="cm-pic" src="{{ $feedback->photo() }}" alt="" loading="lazy">
        @endif
        <div class="cm-meta">
            <time datetime="{{ $feedback->created_at?->toIso8601String() }}" title="{{ $feedback->created_at?->timezone(config('app.timezone'))->format('F j, Y g:i A') }}">
                {{ ! $feedback->created_at ? '' : ($feedback->created_at->gt(now()->subMinute()) ? __('giya.comments.just_now')
                    : $feedback->created_at->diffForHumans(['short' => true, 'syntax' => \Carbon\CarbonInterface::DIFF_ABSOLUTE])) }}
            </time>
            @if ($mine)
                <form method="POST" action="{{ route('churches.comments.destroy', $feedback) }}" class="cm-delete"
                      data-confirm-title="{{ __('giya.comments.delete_q') }}" data-confirm="{{ __('giya.comments.delete_body') }}" data-confirm-ok="{{ __('giya.comments.delete') }}">
                    @csrf @method('DELETE')
                    <button type="submit">{{ __('giya.comments.delete') }}</button>
                </form>
            @endif
        </div>
    </div>
</article>
