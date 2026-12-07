@extends('layouts.admin')
@section('title', 'Stamp card')
@section('page-title', 'Transaction Management')
@section('page-subtitle', 'What pilgrims get for filling a stamp card')

@section('content')

@include('admin.partials.money-tabs', ['tab' => 'stamps'])

<div class="card adm-panel">
    <div class="pl-head">
        <div>
            <h2 class="dm-panel-title">Stamp card reward</h2>
            <p class="pl-sub">A pilgrim gets one stamp for every week with a church visit. Seven stamps fill a card, and GIYA gives the reward below at once. Changing it affects cards filled from now on; rewards already given stay as they were.</p>
        </div>
    </div>

    @unless ($ready)
        <p class="field-error">The stamp card table is missing. Run "php artisan migrate" first.</p>
    @endunless

    <form method="POST" action="{{ route('admin.stamps.reward') }}" class="sc-form" id="scForm">
        @csrf @method('PATCH')
        <fieldset class="sc-options">
            <legend class="visually-hidden">Reward for a full card</legend>
            @foreach ([
                ['itinerary',     'giya-route',   'Extra free itineraries', 'Adds to the free allowance of '.\App\Http\Controllers\ItineraryController::FREE_LIMIT.'. Kept for good.'],
                ['discount',      'giya-payment', 'Discount on Premium',    'Taken off their next Premium payment.'],
                ['premium_week',  'gem',          '1 week of Premium',      'Starts at once, or when their current Premium ends.'],
                ['premium_month', 'gem',          '1 month of Premium',     'Thirty days, the same way.'],
            ] as [$key, $icon, $title, $desc])
                <label class="sc-option">
                    <input type="radio" name="type" value="{{ $key }}" @checked(old('type', $type) === $key)>
                    <span class="sc-option-box">
                        <i class="bi bi-{{ $icon }}" aria-hidden="true"></i>
                        <span>
                            <b>{{ $title }}</b>
                            <small>{{ $desc }}</small>
                        </span>
                    </span>
                </label>
            @endforeach
        </fieldset>

        <div class="sc-value" data-for="itinerary">
            <label for="scItin">How many extra itineraries</label>
            <input type="number" id="scItin" class="giya-input is-compact" min="1" max="10"
                   value="{{ $type === 'itinerary' ? $value : 1 }}" data-name="value">
        </div>
        <div class="sc-value" data-for="discount">
            <label for="scPct">Percent off</label>
            <span class="sc-pct">
                <input type="number" id="scPct" class="giya-input is-compact" min="5" max="90" step="5"
                       value="{{ $type === 'discount' ? $value : 20 }}" data-name="value"> %
            </span>
        </div>
        @error('type')<span class="field-error">{{ $message }}</span>@enderror
        @error('value')<span class="field-error">{{ $message }}</span>@enderror

        <div class="sc-foot">
            <span class="sc-now">Now giving: <b>{{ \App\Models\StampReward::describe($type, $value) }}</b></span>
            <button type="submit" class="btn btn-primary" @disabled(! $ready)>Save reward</button>
        </div>
    </form>
</div>

<div class="stat-row">
    <x-stat-tile icon="giya-seven" label="Cards filled" :value="$counts['given']" tone="gold" />
    <x-stat-tile icon="giya-pilgrim" label="Pilgrims rewarded" :value="$counts['pilgrims']" tone="primary" />
</div>

<div class="card adm-scroller">
    <div>
        <table class="giya-table">
            <thead>
                <tr><th>Pilgrim</th><th>Card</th><th>Reward</th><th>Status</th><th>Given</th></tr>
            </thead>
            <tbody>
                @forelse ($rewards ?? [] as $r)
                    <tr>
                        <td>
                            <div class="cell-strong">{{ $r->user->name ?? 'Deleted user' }}</div>
                            <div class="cell-small cell-muted">{{ $r->user->email ?? '' }}</div>
                        </td>
                        <td class="cell-muted">Card {{ $r->card_number }}</td>
                        <td>{{ $r->label() }}</td>
                        <td class="cell-small">
                            @if ($r->type === 'discount')
                                {{ $r->used_at ? 'Used '.$r->used_at->format('M j, Y') : 'Not used yet' }}
                            @elseif ($r->expires_at)
                                {{ $r->expires_at->isFuture() ? 'Premium until '.$r->expires_at->format('M j, Y') : 'Ended '.$r->expires_at->format('M j, Y') }}
                            @else
                                Added to their allowance
                            @endif
                        </td>
                        <td class="cell-small cell-muted">{{ $r->granted_at?->format('M j, Y') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="cell-empty">
                        <x-empty-state icon="giya-seven" title="No full cards yet" desc="Rewards appear here as pilgrims fill their cards." />
                    </td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@if ($rewards)
    <div class="mt-3"><x-pagination :paginator="$rewards" /></div>
@endif

@push('scripts')
<script>
(function () {
    const form = document.getElementById('scForm');
    function sync() {
        const type = (form.querySelector('[name=type]:checked') || {}).value;
        form.querySelectorAll('.sc-value').forEach(function (box) {
            const on = box.dataset.for === type;
            box.hidden = !on;
            const input = box.querySelector('input');
            if (on) input.setAttribute('name', 'value'); else input.removeAttribute('name');
        });
    }
    form.addEventListener('change', sync);
    sync();
})();
</script>
@endpush
@endsection
