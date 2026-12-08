{{--
    One icon picker. $name (or $f for a task row's data-f), $id optional,
    $otherwise: the default when no photo is needed (flag or star).
--}}
<div class="art-field" data-otherwise="{{ $otherwise ?? 'flag' }}">
    <input type="hidden" @isset($name) name="{{ $name }}" @endisset @isset($f) data-f="{{ $f }}" @endisset @isset($id) id="{{ $id }}" @endisset value="">
    <button type="button" class="art-pick" aria-haspopup="listbox" aria-expanded="false">
        <span class="art-pick-face" aria-hidden="true"></span>
        <span class="art-pick-text"><b>Icon</b><small>Default</small></span>
        <i class="bi bi-chevron-down" aria-hidden="true"></i>
    </button>
</div>
