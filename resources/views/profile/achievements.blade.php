{{--
    Pilgrim Achievements on Profile Overview: the milestone badges, earned
    ones first. Coming back to Sunday Mass (Sundays in a row, a filled stamp
    card) sits with the first church, the Visita Iglesia and the rest. Only
    the first six show (earned first); the rest wait behind "Show more".
--}}
@php
    $earned = collect($badges)->where('earned', true);
    $locked = collect($badges)->where('earned', false)->values();
    $shown  = 6;
    $all    = $earned->concat($locked)->values();
    $more   = max(0, $all->count() - $shown);
@endphp
<section class="card card-body ach-card" aria-labelledby="achTitle">
    <div class="ach-head">
        <h2 class="form-label-sm ach-title" id="achTitle">{{ __('giya.profile.achievements') }}</h2>
        <span class="ach-count">{{ __('giya.ach.count', ['n' => $earned->count(), 'total' => count($badges)]) }}</span>
    </div>

    <ul class="pp-badges ach-list" id="achList">
        @foreach ($all as $i => $b)
            <li @class(['pp-badge', 'is-earned' => $b['earned'], 'is-extra' => $i >= $shown])>
                <span class="pp-badge-icon" aria-hidden="true"><i class="bi bi-{{ $b['icon'] }}"></i></span>
                <span class="pp-badge-name">{{ __('giya.badge.'.$b['key'].'_t') }}</span>
                <span class="pp-badge-sub">
                    @if ($b['earned'])
                        {{ __('giya.badge.'.$b['key'].'_b') }}
                    @else
                        {{ __('giya.passport.progress', ['have' => $b['have'], 'goal' => $b['goal']]) }}
                    @endif
                </span>
                @unless ($b['earned'])
                    <span class="pp-badge-bar" aria-hidden="true"><span style="width: {{ round($b['have'] / max(1, $b['goal']) * 100) }}%"></span></span>
                @endunless
            </li>
        @endforeach
    </ul>

    @if ($more)
        <button type="button" class="section-link ach-more" aria-expanded="false" aria-controls="achList"
                onclick="var l=document.getElementById('achList');var on=l.classList.toggle('is-all');this.setAttribute('aria-expanded',on);this.textContent=on?this.dataset.less:this.dataset.more;"
                data-more="{{ __('giya.ach.show_all', ['n' => $more]) }}" data-less="{{ __('giya.ach.show_less') }}">
            {{ __('giya.ach.show_all', ['n' => $more]) }}
        </button>
    @endif
</section>
