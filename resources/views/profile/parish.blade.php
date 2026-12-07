{{--
    My Parish on Profile Overview: where the pilgrim goes to Sunday Mass,
    its next Mass, and a way to choose or change it. The Saturday evening
    reminder names this church.
--}}
@php
    $parish = $prefs->homeChurch;
    $next = $parish?->load('schedules')->nextMass();
@endphp
<section class="card card-body parish-card" aria-labelledby="parishTitle">
    <span class="parish-icon" aria-hidden="true"><i class="bi bi-giya-spires"></i></span>
    <div class="parish-text">
        <h2 class="parish-title" id="parishTitle">{{ __('giya.parish.title') }}</h2>
        @if ($parish)
            <a class="parish-name" href="{{ route('churches.show', $parish) }}">{{ $parish->name }}</a>
            <span class="parish-next">
                @if ($next)
                    {{ __('giya.parish.next', ['when' => $next['at']->timezone(config('app.timezone'))->translatedFormat('l, M j, g:i A')]) }}
                @else
                    {{ __('giya.parish.no_times') }}
                @endif
            </span>
        @else
            <span class="parish-next">{{ __('giya.parish.none') }}</span>
        @endif
    </div>
    <details class="parish-change" @if (! $parish) open @endif>
        <summary>{{ $parish ? __('giya.parish.change') : __('giya.parish.choose') }}</summary>
        <form method="POST" action="{{ route('profile.parish') }}" class="parish-form">
            @csrf @method('PATCH')
            <label class="visually-hidden" for="parishPick">{{ __('giya.parish.title') }}</label>
            <select id="parishPick" name="church_id" class="giya-input" required>
                <option value="">{{ __('giya.parish.pick') }}</option>
                @foreach (\App\Models\Church::active()->orderBy('name')->get(['id', 'name']) as $c)
                    <option value="{{ $c->id }}" @selected($parish?->id === $c->id)>{{ $c->name }}</option>
                @endforeach
            </select>
            <button type="submit" class="btn btn-primary btn-sm">{{ __('giya.common.save') }}</button>
        </form>
    </details>
</section>
