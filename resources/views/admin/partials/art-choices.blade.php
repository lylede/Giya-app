{{--
    The drawn icons an administrator can pick for a quest or event task,
    once per page; giya-art-picker.js clones them into each picker.
--}}
<template id="artChoices">
    <div class="art-pop" role="listbox" aria-label="Icon">
        <button type="button" class="art-choice is-default" data-art="" role="option" title="Default">
            <span class="art-default-mark" data-art-default></span>
            <small>Default</small>
        </button>
        @foreach (\App\Support\QuestArt::keys() as $k)
            <button type="button" class="art-choice" data-art="{{ $k }}" role="option" title="{{ \App\Support\QuestArt::label($k) }}" aria-label="{{ \App\Support\QuestArt::label($k) }}">
                @include('partials.art', ['art' => $k, 'uid' => 'pick'.$k])
            </button>
        @endforeach
    </div>
</template>
