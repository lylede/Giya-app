@extends('layouts.admin')
@section('title', 'Stamp card')
@section('page-title', 'Transaction Management')
@section('page-subtitle', 'What pilgrims get for filling a stamp card')

@section('content')

@include('admin.partials.money-tabs', ['tab' => 'stamps'])

<div class="card adm-panel">
    <div class="pl-head">
        <div>
            <h2 class="dm-panel-title">Stamp card rewards</h2>
            <p class="pl-sub">Seven stamps fill a card and GIYA gives its reward at once. Each card can give something different, so pilgrims have a new reward to aim for: Card 1, Card 2, Card 3, and the same reward for Card 4 and every card after. Changes apply to cards filled from now on; rewards already given stay.</p>
        </div>
        <a class="btn btn-outline" href="{{ route('admin.certificate') }}"><i class="bi bi-award-fill"></i> Certificate template</a>
    </div>

    @unless ($ready)
        <p class="field-error">The stamp card table is missing. Run "php artisan migrate" first.</p>
    @endunless

    @php
        $kinds = [
            'itinerary'     => 'Extra free itineraries',
            'discount'      => 'Discount on Premium',
            'premium_week'  => '1 week of Premium',
            'premium_month' => '1 month of Premium',
            'certificate'   => 'Pilgrim Certificate (printable)',
            'frame'         => 'Gold profile frame and title',
        ];
        $levelNames = [1 => ['Card 1', 'The first full card'], 2 => ['Card 2', 'The second'], 3 => ['Card 3', 'The third'], 4 => ['Card 4 and after', 'Every card from the fourth']];
    @endphp
    <form method="POST" action="{{ route('admin.stamps.reward') }}" class="sc-form" id="scForm">
        @csrf @method('PATCH')
        <div class="sc-levels">
            @foreach ($ladder as $level => $r)
                @php $old = old('levels.'.($level - 1)) ?? $r; @endphp
                <div class="sc-level" data-level>
                    <div class="sc-level-name">{{ $levelNames[$level][0] }}<small>{{ $levelNames[$level][1] }}</small></div>
                    <select name="levels[{{ $level - 1 }}][type]" class="giya-input" aria-label="Reward for {{ $levelNames[$level][0] }}" data-type>
                        @foreach ($kinds as $k => $label)
                            <option value="{{ $k }}" @selected(($old['type'] ?? '') === $k)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <div>
                        <label class="sc-level-extra" data-for="itinerary">How many
                            <input type="number" class="giya-input is-compact" min="1" max="10" value="{{ ($old['type'] ?? '') === 'itinerary' ? ($old['value'] ?? 1) : 1 }}" data-name="value"></label>
                        <label class="sc-level-extra" data-for="discount">Percent off
                            <input type="number" class="giya-input is-compact" min="5" max="90" step="5" value="{{ ($old['type'] ?? '') === 'discount' ? ($old['value'] ?? 20) : 20 }}" data-name="value"> %</label>
                        <label class="sc-level-extra" data-for="frame">Title
                            <input type="text" class="giya-input is-compact" maxlength="40" value="{{ $old['title'] ?? \App\Models\StampReward::DEFAULT_TITLE }}" data-name="title" placeholder="{{ \App\Models\StampReward::DEFAULT_TITLE }}"></label>
                        <span class="sc-level-extra" data-for="certificate"><a href="{{ route('admin.certificate') }}">Edit the wording</a></span>
                        <span class="sc-level-extra cell-muted" data-for="premium_week">Starts at once, or after their current Premium</span>
                        <span class="sc-level-extra cell-muted" data-for="premium_month">Thirty days, the same way</span>
                    </div>
                </div>
            @endforeach
        </div>
        @if ($errors->any())<span class="field-error">{{ $errors->first() }}</span>@endif

        <div class="sc-foot">
            <span class="sc-now">A gold frame puts a gold ring on the pilgrim's photo and the title under their name. A certificate can be printed or saved as a PDF from My stamps.</span>
            <button type="submit" class="btn btn-primary" @disabled(! $ready)>Save rewards</button>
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
                            @if ($r->type === 'certificate')
                                <a href="{{ route('rewards.certificate', $r) }}" target="_blank" rel="noopener">View certificate</a>
                            @elseif ($r->type === 'frame')
                                Title on their profile
                            @elseif ($r->type === 'discount')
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
    // Each card level shows only the box its reward needs, and only that box is sent.
    document.querySelectorAll('[data-level]').forEach(function (row) {
        const select = row.querySelector('[data-type]');
        const base = select.name.replace('[type]', '');
        function sync() {
            row.querySelectorAll('.sc-level-extra').forEach(function (box) {
                const on = box.dataset.for === select.value;
                box.hidden = !on;
                box.querySelectorAll('[data-name]').forEach(function (input) {
                    if (on) input.name = base + '[' + input.dataset.name + ']'; else input.removeAttribute('name');
                });
            });
        }
        select.addEventListener('change', sync);
        sync();
    });
})();
</script>
@endpush
@endsection
