{{-- One drawn icon by its key (App\Support\QuestArt). $art, $uid optional. --}}
@php $a = \App\Support\QuestArt::ICONS[$art] ?? \App\Support\QuestArt::ICONS['flag']; @endphp
@include($a[0], ['kind' => $a[1], 'uid' => $uid ?? $art])
