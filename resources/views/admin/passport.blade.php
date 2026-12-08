@extends('layouts.admin')
@section('title', 'Faith Quests')
@section('page-title', 'Faith Quests')
@section('page-subtitle', 'Events, visit quests and the stamps pilgrims earn')

@section('content')

<nav class="sm-tabs" aria-label="Faith Quests views">
    <a href="{{ route('admin.passport') }}" @class(['sm-tab', 'is-on' => $tab === 'events'])><i class="bi bi-giya-candle"></i> Events @if ($eventsWaiting)<b class="sm-tab-count" title="Finished, waiting for you">{{ $eventsWaiting }}</b>@endif</a>
    <a href="{{ route('admin.passport', ['view' => 'quests']) }}" @class(['sm-tab', 'is-on' => $tab === 'quests'])><i class="bi bi-giya-spires"></i> Visit quests</a>
    <a href="{{ route('admin.passport', ['view' => 'mass']) }}" @class(['sm-tab', 'is-on' => $tab === 'mass'])><i class="bi bi-camera-fill"></i> Mass photos @if ($massWaiting)<b class="sm-tab-count">{{ $massWaiting }}</b>@endif</a>
    <a href="{{ route('admin.passport', ['view' => 'trips']) }}" @class(['sm-tab', 'is-on' => $tab === 'trips'])><i class="bi bi-giya-route"></i> Finished trips</a>
    <a href="{{ route('admin.passport', ['view' => 'photos']) }}" @class(['sm-tab', 'is-on' => $tab === 'photos'])><i class="bi bi-camera-fill"></i> Visit photos</a>
    <a href="{{ route('admin.passport', ['view' => 'stamps']) }}" @class(['sm-tab', 'is-on' => $tab === 'stamps'])><i class="bi bi-giya-tally"></i> Stamps</a>
</nav>

<div class="stat-row">
    <x-stat-tile icon="giya-tally" label="Card stamps given" :value="$summary['stamps']" tone="primary" />
    <x-stat-tile icon="giya-candle" label="Events running" :value="$summary['running']" tone="gold" />
    <x-stat-tile icon="giya-pilgrim" label="Events approved" :value="$summary['done']" tone="green" />
    <x-stat-tile icon="camera-fill" label="Photos waiting for you" :value="$summary['waiting']" tone="gold" />
</div>

@if ($tab === 'trips')
    <div class="card adm-panel">
        <div class="pl-head">
            <div>
                <h2 class="dm-panel-title">Finished trips</h2>
                <p class="pl-sub">Every finished itinerary and Visita Iglesia, newest first, with the card stamps it gave. A trip gives {{ \App\Support\StampLedger::PER_TRIP }} stamps with {{ \App\Support\StampLedger::TRIP_MIN_CHURCHES }} or more churches and every stamp quest done, one pair a week. You can always change it here: give stamps to a trip that missed out (the week's pair already given, or a fault), set a different number, or remove them with a reason the pilgrim sees.</p>
            </div>
        </div>

        <form method="GET" action="{{ route('admin.passport') }}" class="st-filter">
            <input type="hidden" name="view" value="trips">
            <input type="search" name="q" class="giya-input is-compact" value="{{ request('q') }}" placeholder="Search a trip or a pilgrim" aria-label="Search a trip or a pilgrim">
            <select name="type" class="giya-input is-compact" aria-label="Kind of trip" onchange="this.form.submit()">
                <option value="">Every kind</option>
                <option value="custom" @selected(request('type') === 'custom')>Custom itineraries</option>
                <option value="visita" @selected(request('type') === 'visita')>Visita Iglesia</option>
            </select>
            <button type="submit" class="btn btn-outline btn-sm">Search</button>
        </form>

        @if (! $trips || $trips->isEmpty())
            <x-empty-state icon="giya-route" title="No finished trips found" desc="Trips appear here once a pilgrim visits every church on them." />
        @else
            <div class="adm-scroller mt-3">
                <div>
                    <table class="giya-table ft-table">
                        <thead><tr><th>Trip</th><th>Pilgrim</th><th>Churches</th><th>Finished</th><th>Card stamps</th><th>Change</th></tr></thead>
                        <tbody>
                            @foreach ($trips as $t)
                                <tr @class(['is-muted' => $t->trashed()])>
                                    <td>
                                        <div class="cell-strong">{{ $t->name }}</div>
                                        <div class="cell-small cell-muted">{{ $t->type === 'Visita Iglesia' ? 'Visita Iglesia' : 'Custom itinerary' }}@if ($t->trashed()) · ended by the pilgrim @endif</div>
                                    </td>
                                    <td>
                                        <a class="pl-link" href="{{ route('admin.passport', ['view' => 'stamps', 'q' => $t->user->email ?? '']) }}" title="Every stamp of this pilgrim">{{ $t->user->name ?? 'Deleted user' }}</a>
                                        <div class="cell-small cell-muted">{{ $t->user->email ?? '' }}</div>
                                    </td>
                                    <td class="cell-small" title="{{ $t->stops->pluck('church.name')->filter()->join(', ') }}">{{ $t->stops->pluck('church_id')->unique()->count() }}</td>
                                    <td class="cell-small">{{ $t->updated_at?->format('M j, Y') }}</td>
                                    <td class="cell-small">
                                        @if ($t->stamps_kept->isNotEmpty())
                                            <span class="badge badge-green">{{ $t->stamps_kept->count() }} {{ \Illuminate\Support\Str::plural('stamp', $t->stamps_kept->count()) }}</span>
                                            <div class="cell-muted">{{ $t->stamps_kept->first()->earned_at?->format('M j, Y') }}</div>
                                        @elseif ($t->stamps_removed->isNotEmpty())
                                            <span class="badge badge-brown">Removed</span>
                                            <div class="st-removed">{{ $t->stamps_removed->first()->revoked_reason }}</div>
                                        @elseif ($t->ledger)
                                            <span class="cell-muted">None:
                                                @if ($t->ledger['churches'] < \App\Support\StampLedger::TRIP_MIN_CHURCHES)
                                                    fewer than {{ \App\Support\StampLedger::TRIP_MIN_CHURCHES }} churches
                                                @elseif ($t->ledger['missing'])
                                                    stamp quests missing at {{ count($t->ledger['missing']) }} {{ \Illuminate\Support\Str::plural('church', count($t->ledger['missing'])) }}
                                                @else
                                                    that week's trip pair was already given
                                                @endif
                                            </span>
                                        @endif
                                    </td>
                                    <td>
                                        <div class="ft-actions">
                                            {{-- Set the stamps by hand: past the weekly limit, or to fix a fault. --}}
                                            <form method="POST" action="{{ route('admin.passport.trips.stamps', $t->id) }}" class="ep-count">
                                                @csrf @method('PATCH')
                                                <label for="ftN{{ $t->id }}">Stamps</label>
                                                <input type="number" id="ftN{{ $t->id }}" name="stamps" min="1" max="7" required
                                                       value="{{ $t->stamps_kept->count() ?: \App\Support\StampLedger::PER_TRIP }}">
                                                <button type="submit">{{ $t->stamps_kept->isEmpty() ? 'Give' : 'Save' }}</button>
                                            </form>
                                            @if ($t->stamps_kept->isNotEmpty())
                                                <form method="POST" action="{{ route('admin.passport.trips.remove', $t->id) }}" class="st-remove">
                                                    @csrf @method('PATCH')
                                                    <input name="reason" class="giya-input is-compact" maxlength="200" required placeholder="Why remove" aria-label="Why remove this trip's stamps">
                                                    <button type="submit" class="icon-btn is-danger" title="Remove the trip's stamps" aria-label="Remove the trip's stamps"><i class="bi bi-trash3"></i></button>
                                                </form>
                                            @elseif ($t->stamps_removed->isNotEmpty())
                                                <form method="POST" action="{{ route('admin.passport.trips.restore', $t->id) }}">
                                                    @csrf @method('PATCH')
                                                    <button type="submit" class="btn btn-outline btn-sm">Give back</button>
                                                </form>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="mt-3"><x-pagination :paginator="$trips" /></div>
        @endif
    </div>
@elseif ($tab === 'photos')
    <div class="card adm-panel">
        <div class="pl-head">
            <div>
                <h2 class="dm-panel-title">Visit photos</h2>
                <p class="pl-sub">Photos pilgrims take for their quests and Faith Quest tasks. They show in the pilgrim's My stamps, and on their trip stories once a story is approved. Remove one that should not be shown: write why, and the pilgrim sees it. The quest stays done.</p>
            </div>
        </div>

        <form method="GET" action="{{ route('admin.passport') }}" class="st-filter" id="vpFilter">
            <input type="hidden" name="view" value="photos">
            <input type="search" name="q" class="giya-input is-compact" value="{{ request('q') }}" placeholder="Search a pilgrim by name or email" aria-label="Search a pilgrim">
            <input type="hidden" name="church" id="vpChurch" value="{{ request('church') }}">
            @php $picked = $churches->firstWhere('id', (int) request('church')); @endphp
            <input class="giya-input is-compact" id="vpChurchName" list="vpChurches" autocomplete="off" placeholder="Any church"
                   value="{{ $picked ? $picked->name.($picked->municipality ? ' ('.$picked->municipality.')' : '') : '' }}" aria-label="Church">
            <datalist id="vpChurches">
                @foreach ($churches as $c)<option value="{{ $c->name }}{{ $c->municipality ? ' ('.$c->municipality.')' : '' }}" data-id="{{ $c->id }}"></option>@endforeach
            </datalist>
            <button type="submit" class="btn btn-outline btn-sm">Search</button>
        </form>

        @if (! $photos || $photos->isEmpty())
            <x-empty-state icon="camera-fill" title="No visit photos found" desc="Photos appear here as pilgrims do their photo quests." />
        @else
            <ul class="vp-grid">
                @foreach ($photos as $ph)
                    <li class="vp-item">
                        <a href="{{ $ph->photo() }}" target="_blank" rel="noopener"><img src="{{ $ph->photo() }}" alt="Photo by {{ $ph->user->name ?? 'a pilgrim' }} at {{ $ph->church->name ?? 'a church' }}" loading="lazy"></a>
                        <div class="vp-meta">
                            <b>{{ $ph->church->name ?? 'Church removed' }}</b>
                            <span>{{ \App\Support\VisitPhotos::label($ph) }}</span>
                            <span>{{ $ph->user->name ?? 'Deleted user' }} · {{ $ph->completed_at?->format('M j, Y') }}</span>
                        </div>
                        <form method="POST" action="{{ route('admin.passport.photos.remove', $ph) }}" class="vp-remove">
                            @csrf @method('DELETE')
                            <input name="reason" class="giya-input is-compact" maxlength="200" required placeholder="Why remove it" aria-label="Why remove this photo">
                            <button type="submit" class="icon-btn is-danger" title="Remove photo" aria-label="Remove photo"><i class="bi bi-trash3"></i></button>
                        </form>
                    </li>
                @endforeach
            </ul>
            <div class="mt-3"><x-pagination :paginator="$photos" /></div>
        @endif
    </div>
@elseif ($tab === 'stamps')
    <div class="card adm-panel">
        <div class="pl-head">
            <div>
                <h2 class="dm-panel-title">Stamps</h2>
                <p class="pl-sub">Every stamp on pilgrims' 7-stamp cards. Give stamps by hand (a correction, a parish activity done offline) or remove one. Either way, write why: the pilgrim sees it in their stamp history and in the bell.</p>
            </div>
        </div>

        <form method="POST" action="{{ route('admin.passport.stamps.give') }}" class="st-give">
            @csrf
            <div class="field">
                <label class="dm-label" for="stEmail">Pilgrim's email</label>
                <input id="stEmail" type="email" name="email" class="giya-input" required value="{{ old('email', request('q') && str_contains(request('q'), '@') ? request('q') : '') }}" placeholder="pilgrim@example.com">
            </div>
            <div class="field">
                <label class="dm-label" for="stCount">Stamps</label>
                <input id="stCount" type="number" name="count" class="giya-input" min="1" max="7" value="{{ old('count', 1) }}" required>
            </div>
            <div class="field is-note">
                <label class="dm-label" for="stNote">Why</label>
                <input id="stNote" name="note" class="giya-input" maxlength="300" required value="{{ old('note') }}" placeholder="Joined the parish Visita on foot, Apr 2">
            </div>
            <button type="submit" class="btn btn-primary"><i class="bi bi-plus-lg"></i> Give stamps</button>
            @if ($errors->hasAny(['email', 'count', 'note']))<p class="field-error">{{ $errors->first() }}</p>@endif
        </form>

        <form method="GET" action="{{ route('admin.passport') }}" class="st-filter">
            <input type="hidden" name="view" value="stamps">
            <input type="search" name="q" class="giya-input is-compact" value="{{ request('q') }}" placeholder="Search a pilgrim by name or email" aria-label="Search a pilgrim">
            <select name="source" class="giya-input is-compact" aria-label="Kind of stamp" onchange="this.form.submit()">
                <option value="">Every kind</option>
                @foreach (['trip' => 'Trips', 'event' => 'Events', 'mass' => 'Mass', 'admin' => 'Given by hand'] as $k => $l)
                    <option value="{{ $k }}" @selected(request('source') === $k)>{{ $l }}</option>
                @endforeach
            </select>
            <button type="submit" class="btn btn-outline btn-sm">Search</button>
        </form>

        @if (! $stamps || $stamps->isEmpty())
            <x-empty-state icon="giya-tally" title="No stamps found" desc="Stamps appear here as pilgrims finish trips and events and check in at Mass." />
        @else
            <div class="adm-scroller mt-3">
                <div>
                    <table class="giya-table">
                        <thead><tr><th>Pilgrim</th><th>For</th><th>When</th><th>Note</th><th class="pl-actions-head">Remove</th></tr></thead>
                        <tbody>
                            @foreach ($stamps as $st)
                                @php $w = $st->what(); @endphp
                                <tr @class(['is-muted' => $st->revoked_at])>
                                    <td><div class="cell-strong">{{ $st->user->name ?? 'Deleted user' }}</div><div class="cell-small cell-muted">{{ $st->user->email ?? '' }}</div></td>
                                    <td>
                                        <span class="st-src">{{ __('giya.ledger.src_'.$st->source) }}</span>
                                        <div class="cell-small cell-muted">{{ $st->source === 'mass' ? $w['place'] : $w['title'] }}@if ($st->seq > 1) (stamp {{ $st->seq }})@endif</div>
                                    </td>
                                    <td class="cell-small">{{ $st->earned_at?->timezone(config('app.timezone'))->format('M j, Y g:i A') }}</td>
                                    <td class="cell-small">
                                        @if ($st->revoked_at)<span class="st-removed">Removed {{ $st->revoked_at->format('M j') }}: {{ $st->revoked_reason }}</span>
                                        @else{{ $st->note }}@endif
                                    </td>
                                    <td>
                                        @unless ($st->revoked_at)
                                            <form method="POST" action="{{ route('admin.passport.stamps.remove', $st) }}" class="st-remove">
                                                @csrf @method('PATCH')
                                                <input name="reason" class="giya-input is-compact" maxlength="200" required placeholder="Why" aria-label="Why remove this stamp">
                                                <button type="submit" class="icon-btn is-danger" title="Remove stamp" aria-label="Remove stamp"><i class="bi bi-trash3"></i></button>
                                            </form>
                                        @endunless
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="mt-3"><x-pagination :paginator="$stamps" /></div>
        @endif
    </div>
@elseif ($tab === 'mass')
    <div class="card adm-panel">
        <div class="pl-head">
            <div>
                <h2 class="dm-panel-title">Mass photos</h2>
                <p class="pl-sub">Pilgrims check in with a photo when Mass begins and collect the stamp at the church when it ends. Mark a photo fine, or if it is not proof of Mass (a screenshot, a selfie at home), remove the stamp: the pilgrim is told your reason in the bell. Everything stays in the record.</p>
            </div>
            <form method="GET" action="{{ route('admin.passport') }}" class="mp-filter">
                <input type="hidden" name="view" value="mass">
                <select name="show" class="giya-input is-compact" aria-label="What to show" onchange="this.form.submit()">
                    @foreach (['waiting' => 'Photos waiting to be looked at', 'all' => 'All photos', 'removed' => 'Removed stamps', 'record' => 'Check-in record'] as $k => $l)
                        <option value="{{ $k }}" @selected(request('show', 'waiting') === $k)>{{ $l }}</option>
                    @endforeach
                </select>
                <select name="range" class="giya-input is-compact" aria-label="Period" onchange="this.form.submit()">
                    @foreach (\App\Support\MassRecord::RANGES as $k => $l)
                        <option value="{{ $k }}" @selected($massRange === (string) $k)>{{ $l }}</option>
                    @endforeach
                </select>
                {{-- Type to search for a church; empty shows every church. --}}
                @php $picked = $churches->firstWhere('id', request()->integer('church')); @endphp
                <input type="hidden" name="church" id="mpChurch" value="{{ $picked?->id }}">
                <input id="mpChurchName" class="giya-input is-compact" list="evChurches" autocomplete="off" aria-label="Church"
                       placeholder="Every church. Type to search"
                       value="{{ $picked ? $picked->name.' ('.\App\Services\RoutePlanner::townName((string) ($picked->municipality ?: $picked->location)).')' : '' }}">
            </form>
        </div>
        {{-- The summary for the period (and church) chosen above. --}}
        @if ($massSummary)
            @php $ms = $massSummary; $maxDay = max(1, max($ms['days'])); @endphp
            <section class="mr-summary" aria-label="Mass check-ins, {{ \App\Support\MassRecord::RANGES[$massRange] }}">
                <ul class="mr-stats">
                    <li><b>{{ $ms['checkins'] }}</b><span>Check-ins</span></li>
                    <li class="is-good"><b>{{ $ms['collected'] }}</b><span>Stamps collected</span></li>
                    <li class="is-warn"><b>{{ $ms['left'] }}</b><span>Left early (never collected)</span></li>
                    <li><b>{{ $ms['now'] }}</b><span>At Mass now</span></li>
                    <li class="is-bad"><b>{{ $ms['removed'] }}</b><span>Stamps removed</span></li>
                    <li><b>{{ $ms['pilgrims'] }}</b><span>Pilgrims</span></li>
                </ul>
                <div class="mr-charts">
                    <div class="mr-chart">
                        <h3>Busiest days</h3>
                        <ol class="mr-days">
                            @foreach (['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'] as $i => $d)
                                <li title="{{ $ms['days'][$i] }} stamps"><span class="mr-bar" data-p="{{ (int) (round($ms['days'][$i] / $maxDay * 20) * 5) }}"></span><b>{{ $ms['days'][$i] }}</b><small>{{ $d }}</small></li>
                            @endforeach
                        </ol>
                    </div>
                    <div class="mr-chart">
                        <h3>Top churches</h3>
                        @if ($ms['churches'])
                            @php $maxChurch = max(1, $ms['churches'][0]['n']); @endphp
                            <ul class="mr-churches">
                                @foreach ($ms['churches'] as $c)
                                    <li><span>{{ $c['name'] }}</span><span class="mr-hbar" data-p="{{ (int) (round($c['n'] / $maxChurch * 20) * 5) }}"></span><b>{{ $c['n'] }}</b></li>
                                @endforeach
                            </ul>
                        @else
                            <p class="cell-muted cell-small">No stamps in this period.</p>
                        @endif
                    </div>
                </div>
            </section>
        @endif

        @if (request('show') === 'record')
            {{-- Every check-in and what became of it. --}}
            <div class="mr-record-head">
                <h3>Check-in record</h3>
                <a class="btn btn-outline btn-sm" href="{{ route('admin.passport.mass.csv', array_filter(['range' => $massRange, 'church' => request()->integer('church') ?: null])) }}"><i class="bi bi-download"></i> Download CSV</a>
            </div>
            @if (! $massCheckins || $massCheckins->isEmpty())
                <x-empty-state icon="calendar-check" title="No check-ins in this period" desc="Every Mass check-in is kept here: collected, left early, or with its stamp removed." />
            @else
                <div class="adm-scroller"><div>
                    <table class="giya-table">
                        <thead><tr><th>Pilgrim</th><th>Church</th><th>Mass</th><th>Checked in</th><th>Collected</th><th>Status</th></tr></thead>
                        <tbody>
                            @foreach ($massCheckins as $c)
                                @php $st = \App\Support\MassRecord::status($c, $c->stamp); $tz = config('app.timezone'); @endphp
                                <tr>
                                    <td><div class="cell-strong">{{ $c->user->name ?? 'Deleted user' }}</div><div class="cell-small cell-muted">{{ $c->user->email ?? '' }}</div></td>
                                    <td class="cell-small">{{ $c->church->name ?? 'A church' }}</td>
                                    <td class="cell-small">{{ $c->starts_at->timezone($tz)->format('D, M j') }}<br>{{ $c->starts_at->timezone($tz)->format('g:i') }} to {{ $c->ends_at->timezone($tz)->format('g:i A') }}</td>
                                    <td class="cell-small">{{ $c->checked_in_at->timezone($tz)->format('g:i A') }}</td>
                                    <td class="cell-small">{{ $c->collected_at?->timezone($tz)->format('g:i A') ?? '-' }}</td>
                                    <td><span class="badge {{ $st[1] }}">{{ $st[0] }}</span></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div></div>
                <div class="mt-3"><x-pagination :paginator="$massCheckins" /></div>
            @endif
        @elseif (! $masses || $masses->isEmpty())
            <x-empty-state icon="camera-fill" title="Nothing to look at" desc="Mass photos appear here when pilgrims check in at a Mass." />
        @else
            <ul class="mp-grid">
                @foreach ($masses as $m)
                    <li @class(['mp-card', 'is-removed' => $m->revoked_at])>
                        <a href="{{ $m->photo() }}" target="_blank" rel="noopener"><img src="{{ $m->photo() }}" alt="Mass photo from {{ $m->user->name ?? 'a pilgrim' }}" loading="lazy"></a>
                        <div class="mp-body">
                            <b>{{ $m->user->name ?? 'Deleted user' }}</b>
                            <span>{{ $m->church->name ?? 'A church' }}</span>
                            <small>
                                Checked in {{ $m->earned_at?->timezone(config('app.timezone'))->format('D, M j, g:i A') }}
                                @if ($m->schedule?->start_time) · for the {{ \Illuminate\Support\Carbon::parse($m->schedule->start_time)->format('g:i A') }} Mass @endif
                            </small>
                            @if ($m->revoked_at)
                                <small class="mp-removed">Removed: {{ $m->revoked_reason }}</small>
                            @else
                                @if ($m->reviewed_at)
                                    <small class="mp-ok">Looked at {{ $m->reviewed_at->format('M j') }}</small>
                                @else
                                    <form method="POST" action="{{ route('admin.passport.mass.review', $m) }}">
                                        @csrf @method('PATCH')
                                        <button type="submit" class="btn btn-primary btn-sm mp-fine"><i class="bi bi-check-lg"></i> Looks fine</button>
                                    </form>
                                @endif
                                <form method="POST" action="{{ route('admin.passport.mass.revoke', $m) }}" class="mp-form">
                                    @csrf @method('PATCH')
                                    <input name="reason" class="giya-input is-compact" maxlength="200" required placeholder="Why it is not proof" aria-label="Reason">
                                    <button type="submit" class="btn btn-outline btn-sm">Remove stamp</button>
                                </form>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
            <div class="mt-3"><x-pagination :paginator="$masses" /></div>
        @endif
    </div>
@elseif ($tab === 'events')
    <div class="card adm-panel">
        <div class="pl-head">
            <div>
                <h2 class="dm-panel-title">Events</h2>
                <p class="pl-sub">A photo scavenger hunt, a selfie with the priest, a town's feast day: tasks done at a church within the dates. Finishing every task gives the stamps at once. When an event has a photo task, check the photos on its Pilgrims page afterwards: keep the stamps, change how many, or remove them.</p>
            </div>
            <div class="pe-new">
                <button type="button" class="btn btn-outline" data-preset="hunt"><i class="bi bi-camera-fill"></i> Scavenger hunt</button>
                <button type="button" class="btn btn-outline" data-preset="selfie"><i class="bi bi-giya-pilgrim"></i> Selfie with the priest</button>
                <button type="button" class="btn btn-outline" data-preset="feast"><i class="bi bi-giya-candle"></i> Feast day</button>
                <button type="button" class="btn btn-outline" data-preset="simbang"><i class="bi bi-star-fill"></i> Simbang Gabi</button>
                <button type="button" class="btn btn-primary" data-preset="blank"><i class="bi bi-plus-lg"></i> New event</button>
            </div>
        </div>

        {{-- Finished and removed events stay, for the record. --}}
        <nav class="pe-filter" aria-label="Show events">
            @foreach (['current' => 'Current', 'finished' => 'Finished', 'removed' => 'Removed', 'all' => 'All'] as $k => $label)
                <a href="{{ route('admin.passport', $k === 'current' ? [] : ['events' => $k]) }}" @class(['pe-chip', 'is-on' => $eventsShow === $k])
                   @if ($eventsShow === $k) aria-current="page" @endif>{{ $label }} <span>{{ $eventCounts[$k] }}</span></a>
            @endforeach
        </nav>
        @if ($eventsShow === 'removed' && $events->isNotEmpty())
            <p class="pe-note"><i class="bi bi-info-circle"></i> Removed events are hidden from pilgrims. Their tasks, pilgrims, photos and stamps are kept here for the record. Restore one to show it again.</p>
        @endif

        @if ($events->isEmpty())
            @php
                $empty = [
                    'current'  => ['No current events', 'Start with a scavenger hunt or a selfie with the priest above.'],
                    'finished' => ['No finished events yet', 'Events move here the day after they end, with their pilgrims and stamps.'],
                    'removed'  => ['Nothing removed', 'A removed event stays here for the record, and can be restored.'],
                    'all'      => ['No events yet', 'Start with a scavenger hunt or a selfie with the priest above.'],
                ][$eventsShow];
            @endphp
            <x-empty-state icon="giya-candle" :title="$empty[0]" :desc="$empty[1]" />
        @else
            <div class="adm-scroller">
                <div>
                    <table class="giya-table pe-table">
                        <thead>
                            <tr><th>Event</th><th>Where</th><th>Dates</th><th>Tasks</th><th>Stamps</th><th>Reward</th><th>Pilgrims</th><th>Status</th><th class="pl-actions-head">Actions</th></tr>
                        </thead>
                        <tbody>
                            @foreach ($events as $e)
                                @php
                                    $status = $e->trashed() ? ['Removed', 'badge-suspended']
                                        : (! $e->is_active ? ['Off', 'badge-brown']
                                        : ($e->isRunning() ? ['Running', 'badge-green']
                                        : ($e->starts_on->isFuture() ? ['Upcoming', 'badge-gold'] : ['Finished', 'badge-brown'])));
                                    $payload = [
                                        'id' => $e->id, 'title' => $e->title, 'kind' => $e->kind, 'municipality' => $e->municipality, 'description' => $e->description,
                                        'starts_on' => $e->starts_on->toDateString(), 'ends_on' => $e->ends_on->toDateString(),
                                        'church_id' => $e->church_id, 'reward_type' => $e->reward_type, 'reward_value' => $e->reward_value,
                                        'is_active' => $e->is_active, 'stamps' => $e->stamps, 'nights' => $e->nights, 'every_night' => (bool) $e->every_night, 'url' => route('admin.passport.events.update', $e),
                                        'tasks' => $e->tasks->map(fn ($t) => ['id' => $t->id, 'title' => $t->title, 'description' => $t->description, 'needs_photo' => $t->needs_photo, 'icon' => $t->icon])->values(),
                                    ];
                                @endphp
                                <tr @class(['is-muted' => ! $e->is_active || $e->trashed()])>
                                    <td><div class="cell-strong">{{ $e->title }}</div>@if ($e->isFeast())<span class="badge badge-gold">Feast day of {{ $e->municipality }}</span>@endif @if ($e->isNovena())<span class="badge badge-gold">Novena{{ $e->every_night ? ', every night in a row' : '' }}</span>@endif @if ($e->description)<div class="cell-small cell-muted">{{ \Illuminate\Support\Str::limit($e->description, 70) }}</div>@endif</td>
                                    <td class="cell-muted">{{ $e->church->name ?? 'Any church' }}</td>
                                    <td class="cell-small">{{ $e->starts_on->format('M j') }} to {{ $e->ends_on->format('M j, Y') }}</td>
                                    <td class="cell-small">{{ $e->isNovena() ? $e->nightsNeeded().' nights of Mass' : $e->tasks->count() }}</td>
                                    <td class="cell-small">{{ $e->stamps }}</td>
                                    <td class="cell-small">{{ $e->rewardLabel() ?? 'Stamps only' }}</td>
                                    <td class="cell-small">
                                        <a href="{{ route('admin.passport.events.pilgrims', $e) }}" class="pl-link">{{ $e->finished_count }} approved</a>
                                        @if ($e->waiting_count)<div><a href="{{ route('admin.passport.events.pilgrims', [$e, 'show' => 'waiting']) }}" class="badge badge-gold">{{ $e->waiting_count }} waiting</a></div>@endif
                                    </td>
                                    <td>
                                        <span class="badge {{ $status[1] }}">{{ $status[0] }}</span>
                                        @if ($e->trashed())
                                            <div class="cell-small cell-muted pe-removed">{{ $e->deleted_at->format('M j, Y') }}@if ($e->remover) by {{ $e->remover->name }}@endif</div>
                                        @endif
                                    </td>
                                    <td>
                                        <div class="d-flex gap-1 justify-content-end">
                                            <a class="icon-btn" title="Pilgrims" aria-label="Pilgrims taking part in {{ $e->title }}" href="{{ route('admin.passport.events.pilgrims', $e) }}"><i class="bi bi-giya-pilgrim"></i></a>
                                            @if ($e->trashed())
                                            <form method="POST" action="{{ route('admin.passport.events.restore', $e) }}">
                                                @csrf @method('PATCH')
                                                <button type="submit" class="btn btn-outline btn-sm" title="Show it to pilgrims again"><i class="bi bi-arrow-return-left"></i> Restore</button>
                                            </form>
                                            <form method="POST" action="{{ route('admin.passport.events.forever', $e) }}"
                                                  data-confirm-title="Delete {{ $e->title }} forever?"
                                                  data-confirm="This cannot be undone. Its tasks and every pilgrim's progress on it are erased, and it leaves this record. Stamps and rewards already earned stay."
                                                  data-confirm-ok="Delete forever">
                                                @csrf @method('DELETE')
                                                <button type="submit" class="icon-btn is-danger" title="Delete forever" aria-label="Delete {{ $e->title }} forever"><i class="bi bi-trash3"></i></button>
                                            </form>
                                            @else
                                            <button type="button" class="icon-btn" title="Edit" aria-label="Edit {{ $e->title }}" data-event="{{ json_encode($payload) }}">
                                                <i class="bi bi-pencil-square"></i>
                                            </button>
                                            <form method="POST" action="{{ route('admin.passport.events.destroy', $e) }}"
                                                  data-confirm-title="Remove {{ $e->title }}?"
                                                  data-confirm="Pilgrims will no longer see it. It stays under Removed with its pilgrims, photos and stamps, and you can restore it. Stamps already earned stay."
                                                  data-confirm-ok="Remove event">
                                                @csrf @method('DELETE')
                                                <button type="submit" class="icon-btn is-danger" title="Remove" aria-label="Remove {{ $e->title }}"><i class="bi bi-trash3"></i></button>
                                            </form>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    </div>
@else
    @php
        $builtIn = \App\Support\QuestSetup::builtIn();
        $stampKeys = \App\Support\QuestSetup::stampKeys();
        $defaults = [
            'pray'      => ['Say a prayer', 'Our Father, Hail Mary and Glory Be. On a Visita Iglesia: that church\'s Stations of the Cross.', 'journal-text'],
            'candle'    => ['Light a candle', 'Offer an intention for someone.', 'giya-candle'],
            'highlight' => ['Find the highlight', 'Only at churches with a highlight (Destinations, a church, Highlights).', 'search'],
            'photo'     => ['Take a photo', 'Saved to the pilgrim\'s passport. Needs a photo.', 'camera-fill'],
        ];
    @endphp
    <div class="card adm-panel">
        <div class="pl-head">
            <div>
                <h2 class="dm-panel-title">Visit quests</h2>
                <p class="pl-sub">What pilgrims do at every church of a trip, on the Visit quests screen. One quest done lets them mark the church visited. A trip of {{ \App\Support\StampLedger::TRIP_MIN_CHURCHES }} or more churches gives its {{ \App\Support\StampLedger::PER_TRIP }} stamps when every quest marked <b>For stamps</b> is done at each church.</p>
            </div>
        </div>

        {{-- "Be at the church": the server checks the phone's position. Off for a demo. --}}
        @php $placeOn = \App\Support\Presence::required(); @endphp
        <form method="POST" action="{{ route('admin.passport.place') }}" @class(['vqa-place', 'is-off' => ! $placeOn])>
            @csrf @method('PUT')
            <input type="hidden" name="on" value="{{ $placeOn ? 0 : 1 }}">
            <i class="bi bi-{{ $placeOn ? 'geo-alt-fill' : 'geo-alt' }}" aria-hidden="true"></i>
            <div>
                <b>Pilgrims must be at the church: {{ $placeOn ? 'On' : 'Off' }}</b>
                <span>{{ $placeOn
                    ? 'Visit quests, Mass check-in and church badges count only within 120 m of the church, checked with the phone\'s location.'
                    : 'Turned off: these work from anywhere, for a demo or testing. Turn it back on before pilgrims use GIYA.' }}</span>
            </div>
            <button type="submit" @class(['btn', 'btn-sm', 'btn-primary' => ! $placeOn, 'btn-outline' => $placeOn])>{{ $placeOn ? 'Turn off' : 'Turn on' }}</button>
        </form>

        {{-- What a trip needs for its stamps, in one line. --}}
        <div class="vqa-summary">
            <i class="bi bi-star-fill" aria-hidden="true"></i>
            <div>
                <b>For a trip's {{ \App\Support\StampLedger::PER_TRIP }} stamps, at every church:</b>
                @if ($stampKeys)
                    <span>{{ collect($stampKeys)->map(fn ($k) => \App\Support\QuestSetup::name($k))->join(', ', ' and ') }}</span>
                @else
                    <span class="vqa-warn">Nothing is marked For stamps, so visiting {{ \App\Support\StampLedger::TRIP_MIN_CHURCHES }} churches is enough. Mark at least one quest For stamps.</span>
                @endif
            </div>
        </div>
        @error('on')<p class="field-error">{{ $message }}</p>@enderror

        <h3 class="vqa-h">Built-in quests</h3>
        <div class="adm-scroller">
            <div>
                <table class="giya-table">
                    <thead><tr><th>Quest</th><th>Shown</th><th>For stamps</th><th class="pl-actions-head">Edit</th></tr></thead>
                    <tbody>
                        @foreach ($builtIn as $key => $q)
                            @php
                                $payload = ['key' => $key, 'title' => $q['title'], 'sub' => $q['sub'], 'on' => $q['on'], 'stamps' => $q['stamps'],
                                    'default' => $defaults[$key][0], 'defaultSub' => $defaults[$key][1], 'url' => route('admin.passport.quests.builtin', $key)];
                            @endphp
                            <tr @class(['is-muted' => ! $q['on']])>
                                <td>
                                    <div class="vqa-name"><i class="bi bi-{{ $defaults[$key][2] }}" aria-hidden="true"></i>
                                        <div><div class="cell-strong">{{ $q['title'] ?: $defaults[$key][0] }}</div>
                                        <div class="cell-small cell-muted">{{ $q['sub'] ?: $defaults[$key][1] }}</div></div>
                                    </div>
                                </td>
                                <td><span @class(['badge', 'badge-green' => $q['on'], 'badge-brown' => ! $q['on']])>{{ $q['on'] ? 'Shown' : 'Hidden' }}</span></td>
                                <td>@if ($q['on'] && $q['stamps'])<span class="badge badge-gold"><i class="bi bi-star-fill"></i> For stamps</span>@else<span class="cell-small cell-muted">No</span>@endif</td>
                                <td><div class="d-flex justify-content-end">
                                    <button type="button" class="icon-btn" title="Edit" aria-label="Edit {{ $q['title'] ?: $defaults[$key][0] }}" data-builtin="{{ json_encode($payload) }}"><i class="bi bi-pencil-square"></i></button>
                                </div></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div class="pl-head vqa-own-head">
            <div>
                <h3 class="vqa-h">Your quests</h3>
                <p class="pl-sub">Shown after the built-in ones at every church, for example Greet the parish priest. They also appear on each church's page in My stamps.</p>
            </div>
            <button type="button" class="btn btn-primary" data-quest="null"><i class="bi bi-plus-lg"></i> Add quest</button>
        </div>

        @if ($quests->isEmpty())
            <x-empty-state icon="giya-spires" title="No quests of your own yet" desc="For example: Greet the parish priest, or Read the church's history plaque." />
        @else
            <div class="adm-scroller">
                <div>
                    <table class="giya-table">
                        <thead><tr><th>Quest</th><th>Proof</th><th>Shown</th><th>For stamps</th><th class="pl-actions-head">Actions</th></tr></thead>
                        <tbody>
                            @foreach ($quests as $q)
                                @php
                                    $payload = ['id' => $q->id, 'title' => $q->title, 'description' => $q->description, 'needs_photo' => $q->needs_photo, 'icon' => $q->icon,
                                        'is_required' => $q->is_required, 'is_active' => $q->is_active, 'sort_order' => $q->sort_order,
                                        'url' => route('admin.passport.quests.update', $q)];
                                @endphp
                                <tr @class(['is-muted' => ! $q->is_active])>
                                    <td><div class="cell-strong">{{ $q->title }}</div>@if ($q->description)<div class="cell-small cell-muted">{{ $q->description }}</div>@endif</td>
                                    <td class="cell-small">{{ $q->needs_photo ? 'A photo' : 'A tap at the church' }}</td>
                                    <td><span @class(['badge', 'badge-green' => $q->is_active, 'badge-brown' => ! $q->is_active])>{{ $q->is_active ? 'Shown' : 'Hidden' }}</span></td>
                                    <td>@if ($q->is_active && $q->is_required)<span class="badge badge-gold"><i class="bi bi-star-fill"></i> For stamps</span>@else<span class="cell-small cell-muted">No</span>@endif</td>
                                    <td>
                                        <div class="d-flex gap-1 justify-content-end">
                                            <button type="button" class="icon-btn" title="Edit" aria-label="Edit {{ $q->title }}" data-quest="{{ json_encode($payload) }}"><i class="bi bi-pencil-square"></i></button>
                                            <form method="POST" action="{{ route('admin.passport.quests.destroy', $q) }}"
                                                  data-confirm-title="Remove {{ $q->title }}?" data-confirm="It leaves every church. What pilgrims already did stays in their history." data-confirm-ok="Remove">
                                                @csrf @method('DELETE')
                                                <button type="submit" class="icon-btn is-danger" title="Remove"><i class="bi bi-trash3"></i></button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    </div>
@endif

{{-- Edit a built-in quest. --}}
<div class="modal" id="builtinModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content dm-form-modal">
            <div class="modal-title"><i class="bi bi-pencil-square"></i> <span id="biTitle">Edit quest</span></div>
            <form method="POST" id="biForm">
                @csrf @method('PUT')
                <div class="field">
                    <label class="dm-label" for="biName">Name</label>
                    <input id="biName" name="title" class="giya-input" maxlength="80">
                    <small class="dm-hint" id="biNameHint">Leave empty for the built-in name, shown in English, Cebuano or Filipino.</small>
                </div>
                <div class="field">
                    <label class="dm-label" for="biSub">What the pilgrim does</label>
                    <input id="biSub" name="sub" class="giya-input" maxlength="160">
                    <small class="dm-hint">A name or text you write here shows in every language.</small>
                </div>
                <div class="dm-bg-checks">
                    <label><input type="checkbox" name="on" value="1" id="biOn"> Show it at every church</label>
                    <label><input type="checkbox" name="stamps" value="1" id="biStamps"> For stamps: needed at every church for the trip's {{ \App\Support\StampLedger::PER_TRIP }} stamps</label>
                </div>
                <div class="modal-actions">
                    <button type="button" class="btn btn-outline is-grow" data-modal-close>Cancel</button>
                    <button type="submit" class="btn btn-primary is-grow">Save</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- Add or edit an event. --}}
<div class="modal" id="eventModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog is-wide">
        <div class="modal-content dm-form-modal">
            <div class="modal-title"><i class="bi bi-giya-candle"></i> <span id="evTitle">New event</span></div>
            <form method="POST" id="evForm" action="{{ route('admin.passport.events.store') }}" data-store="{{ route('admin.passport.events.store') }}">
                @csrf
                <input type="hidden" name="_method" id="evMethod" value="POST">
                <div class="dm-row">
                    <div class="field is-full">
                        <label class="dm-label" for="evName">Name</label>
                        <input id="evName" name="title" class="giya-input" maxlength="120" required placeholder="Sinulog photo scavenger hunt">
                    </div>
                </div>
                <div class="dm-row">
                    <div class="field">
                        <label class="dm-label" for="evKind">Kind</label>
                        <select id="evKind" name="kind" class="giya-input">
                            <option value="event">Event (scavenger hunt, selfie, anything)</option>
                            <option value="feast">Municipal feast day</option>
                            <option value="novena">Novena of Masses (Simbang Gabi)</option>
                        </select>
                    </div>
                    <div class="field" id="evTownField" hidden>
                        <label class="dm-label" for="evTown">Town</label>
                        <input id="evTown" name="municipality" class="giya-input" list="evTowns" maxlength="120" autocomplete="off" placeholder="Start typing, e.g. Carcar City">
                        <datalist id="evTowns">
                            @foreach (\App\Http\Controllers\Admin\ChurchController::TOWNS as $town)<option value="{{ $town }}"></option>@endforeach
                        </datalist>
                    </div>
                </div>
                {{-- A novena: Mass on so many nights, no tasks. --}}
                <div class="dm-row pe-novena" id="evNovena" hidden>
                    <div class="field">
                        <label class="dm-label" for="evNights">Nights of Mass</label>
                        <input id="evNights" type="number" name="nights" class="giya-input" min="2" max="31" value="9">
                        <small class="dm-hint">One Mass check-in a night, within the dates.</small>
                    </div>
                    <div class="field">
                        <span class="dm-label">Order</span>
                        <label class="pl-check"><input type="checkbox" name="every_night" id="evEveryNight" value="1" checked> Every night in a row</label>
                        <small class="dm-hint" id="evEveryHint">A missed night starts the novena again.</small>
                    </div>
                </div>
                <div class="dm-row">
                    <div class="field is-full">
                        <label class="dm-label" for="evDesc">What pilgrims do</label>
                        <textarea id="evDesc" name="description" class="giya-input" rows="2" maxlength="1500"></textarea>
                    </div>
                </div>
                <div class="dm-row">
                    <div class="field">
                        <label class="dm-label" for="evStart">Starts</label>
                        <input id="evStart" type="date" name="starts_on" class="giya-input" required>
                    </div>
                    <div class="field">
                        <label class="dm-label" for="evEnd">Ends</label>
                        <input id="evEnd" type="date" name="ends_on" class="giya-input" required>
                    </div>
                </div>
                <div class="dm-row">
                    <div class="field">
                        <label class="dm-label" for="evStamps">Stamps earned</label>
                        <input id="evStamps" type="number" name="stamps" class="giya-input" min="1" max="7" value="1" required>
                        <small class="dm-hint">On the 7-stamp card, for finishing the event.</small>
                    </div>
                    <div class="field">
                        {{-- Type to search: too many churches for a dropdown. The
                             town is in each name, as two parishes can share one. --}}
                        <label class="dm-label" for="evChurchName">Where</label>
                        <input id="evChurchName" class="giya-input" list="evChurches" autocomplete="off"
                               placeholder="Any church. Type to search for one">
                        <input type="hidden" name="church_id" id="evChurch">
                        <datalist id="evChurches">
                            @foreach ($churches as $c)
                                <option value="{{ $c->name }} ({{ \App\Services\RoutePlanner::townName((string) ($c->municipality ?: $c->location)) }})" data-id="{{ $c->id }}"></option>
                            @endforeach
                        </datalist>
                        <small class="dm-hint" id="evChurchHint">Leave empty for any church.</small>
                    </div>
                </div>
                <div class="dm-row">
                    <div class="field is-full">
                        <label class="dm-label" for="evReward">Extra reward (optional)</label>
                        <div class="pe-reward">
                            <select id="evReward" name="reward_type" class="giya-input">
                                <option value="">The stamp only</option>
                                <option value="itinerary">Extra free itineraries</option>
                                <option value="discount">Percent off Premium</option>
                                <option value="premium_week">1 week of Premium</option>
                                <option value="premium_month">1 month of Premium</option>
                            </select>
                            <input id="evRewardValue" type="number" name="reward_value" class="giya-input" min="0" max="90" value="3" aria-label="How many, or what percent">
                        </div>
                    </div>
                </div>

                <fieldset class="pe-tasks" id="evTaskSet">
                    <legend class="dm-label">Tasks</legend>
                    <p class="dm-hint pe-tasks-hint">Pilgrims do every task to earn the stamps. Tick Photo when a photo is the proof.</p>
                    <ol id="evTasks"></ol>
                    <button type="button" class="btn btn-outline btn-sm" id="evAddTask"><i class="bi bi-plus-lg"></i> Add task</button>
                </fieldset>

                <div class="pe-options">
                    <label class="pl-check"><input type="checkbox" name="is_active" id="evActive" value="1" checked> Show it to pilgrims</label>
                    <label class="pl-check"><input type="checkbox" name="announce" id="evAnnounce" value="1"> Tell every pilgrim in the bell (if it is running)</label>
                </div>
                @if ($errors->any())<p class="field-error">{{ $errors->first() }}</p>@endif

                <div class="modal-actions">
                    <button type="button" class="btn btn-outline is-grow" data-modal-close>Cancel</button>
                    <button type="submit" class="btn btn-primary is-grow">Save event</button>
                </div>
            </form>
        </div>
    </div>
</div>

@include('admin.partials.art-choices')

<template id="evTaskRow">
    <li class="pe-task">
        <input type="hidden" data-f="id">
        <input class="giya-input" data-f="title" maxlength="120" required placeholder="What to find or do">
        <input class="giya-input" data-f="description" maxlength="500" placeholder="A hint (optional)">
        <label class="pe-task-photo"><input type="checkbox" data-f="needs_photo" value="1" checked><i class="bi bi-camera-fill" aria-hidden="true"></i> Photo</label>
        @include('admin.partials.art-field', ['f' => 'icon', 'otherwise' => 'star'])
        <button type="button" class="icon-btn is-danger" data-remove-task aria-label="Remove task"><i class="bi bi-trash3"></i></button>
    </li>
</template>

{{-- Add or edit a quest for every church. --}}
<div class="modal" id="questModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content dm-form-modal">
            <div class="modal-title"><i class="bi bi-giya-spires"></i> <span id="qTitle">Add quest</span></div>
            <p class="dm-hint vqa-modal-note">Pilgrims see it on the Visit quests screen at every church of their trips.</p>
            <form method="POST" id="qForm" action="{{ route('admin.passport.quests.store') }}" data-store="{{ route('admin.passport.quests.store') }}">
                @csrf
                <input type="hidden" name="_method" id="qMethod" value="POST">
                <div class="field">
                    <label class="dm-label" for="qName">Quest</label>
                    <input id="qName" name="title" class="giya-input" maxlength="120" required placeholder="Greet the parish priest">
                </div>
                <div class="field">
                    <label class="dm-label" for="qDesc">What the pilgrim does</label>
                    <textarea id="qDesc" name="description" class="giya-input" rows="2" maxlength="1000"></textarea>
                </div>
                @include('admin.partials.art-field', ['name' => 'icon', 'id' => 'qIcon', 'otherwise' => 'flag'])
                <div class="dm-bg-checks">
                    <label><input type="checkbox" name="needs_photo" value="1" id="qPhoto"> Needs a photo as proof (otherwise a tap at the church)</label>
                    <label><input type="checkbox" name="is_required" value="1" id="qRequired"> For stamps: needed at every church for the trip's {{ \App\Support\StampLedger::PER_TRIP }} stamps</label>
                    <label><input type="checkbox" name="is_active" value="1" id="qActive" checked> Show it at every church</label>
                </div>
                <div class="field dm-hl-order">
                    <label class="dm-label" for="qOrder">Order</label>
                    <input id="qOrder" type="number" name="sort_order" class="giya-input" min="0" max="999" value="0">
                </div>
                <div class="modal-actions">
                    <button type="button" class="btn btn-outline is-grow" data-modal-close>Cancel</button>
                    <button type="submit" class="btn btn-primary is-grow">Save quest</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    const el = (id) => document.getElementById(id);
    const today = new Date().toISOString().slice(0, 10);
    const inDays = (n) => new Date(Date.now() + n * 864e5).toISOString().slice(0, 10);

    /* ── Events ── */
    const ev = el('evForm');
    const list = el('evTasks');
    const row = el('evTaskRow');

    function addTask(t) {
        const li = row.content.firstElementChild.cloneNode(true);
        const i = list.children.length;
        li.querySelectorAll('[data-f]').forEach(function (f) {
            f.name = 'tasks[' + i + '][' + f.dataset.f + ']';
            if (f.type === 'checkbox') f.checked = t ? !!t.needs_photo : true;
            else f.value = t && t[f.dataset.f] != null ? t[f.dataset.f] : '';
        });
        list.appendChild(li);
        if (window.GiyaArt) GiyaArt.refresh(li);
    }

    function renumber() {
        Array.from(list.children).forEach(function (li, i) {
            li.querySelectorAll('[data-f]').forEach(function (f) { f.name = 'tasks[' + i + '][' + f.dataset.f + ']'; });
        });
    }

    // December 16 to 24 this year, or next year once this year's has passed.
    function simbangDay(d) {
        const now = new Date();
        const y = (now.getMonth() === 11 && now.getDate() > 24) ? now.getFullYear() + 1 : now.getFullYear();
        return y + '-12-' + String(d).padStart(2, '0');
    }

    const PRESETS = {
        hunt: { title: 'Photo scavenger hunt', description: 'Find each of these around the church and take a photo of it.',
            tasks: [{ title: 'The church bell', needs_photo: true }, { title: 'The oldest image or statue', needs_photo: true }, { title: 'The holy water font', needs_photo: true }] },
        selfie: { title: 'Selfie with the priest', description: 'After Mass, greet the priest and take a selfie together.',
            tasks: [{ title: 'Selfie with the priest', description: 'Ask kindly after Mass.', needs_photo: true }] },
        feast: { kind: 'feast', title: 'Feast day of ', description: 'Celebrate the town\'s patron saint: light a candle, pray, and take a photo with the patron\'s image.', stamps: 2,
            tasks: [{ title: 'Light a candle at the church', needs_photo: false }, { title: 'Say a prayer for the patron saint', needs_photo: false },
                    { title: 'Photo with the patron saint\'s image or a priest', description: 'Ask the parish first before photographing a priest.', needs_photo: true }] },
        simbang: { kind: 'novena', title: 'Simbang Gabi', nights: 9, every_night: true, stamps: 2, starts_on: simbangDay(16), ends_on: simbangDay(24),
            description: 'Hear Mass on nine nights in a row, December 16 to 24. Each Mass check-in lights a parol. The dawn Misa de Gallo and the evening Mass both count.',
            tasks: [] },
        blank: { title: '', description: '', tasks: [{ title: '', needs_photo: true }] },
    };

    function openEvent(e, preset) {
        const p = e || PRESETS[preset || 'blank'];
        ev.action = e ? e.url : ev.dataset.store;
        el('evMethod').value = e ? 'PUT' : 'POST';
        el('evTitle').textContent = e ? 'Edit ' + e.title : 'New event';
        el('evName').value = p.title || '';
        el('evDesc').value = p.description || '';
        el('evStart').value = e ? e.starts_on : (p.starts_on || today);
        el('evEnd').value = e ? e.ends_on : (p.ends_on || inDays(14));
        el('evChurch').value = e && e.church_id ? e.church_id : '';
        el('evChurchName').value = e && e.church_id ? (CHURCH_NAME[e.church_id] || '') : '';
        syncChurch();
        el('evReward').value = e && e.reward_type ? e.reward_type : '';
        el('evRewardValue').value = e ? e.reward_value : 3;
        el('evActive').checked = e ? !!e.is_active : true;
        el('evStamps').value = e ? (e.stamps || 1) : (p.stamps || 1);
        el('evKind').value = p.kind || 'event';
        el('evTown').value = e && e.municipality ? e.municipality : '';
        el('evNights').value = p.nights || 9;
        el('evEveryNight').checked = p.every_night === undefined || p.every_night === null ? true : !!p.every_night;
        syncKind();
        el('evAnnounce').checked = !e;
        list.innerHTML = '';
        (p.tasks || []).forEach(addTask);
        if (!list.children.length) addTask({ title: '', needs_photo: true });   // ready if they switch away from a novena
        syncReward();
        GiyaUI.Modal.open('eventModal');
        setTimeout(() => el('evName').focus(), 60);
    }

    /* Mass photos: pick a church by typing; empty shows every church. */
    if (el('mpChurchName')) {
        el('mpChurchName').addEventListener('change', function () {
            const typed = this.value.trim().toLowerCase();
            const id = typed === '' ? '' : (CHURCH_ID_ALL[typed] || null);
            if (id === null) return;   // not a church in the list yet
            el('mpChurch').value = id;
            this.form.submit();
        });
    }

    /* Where: the typed name must be one of the churches, or empty for any. */
    const CHURCH_ID = {}, CHURCH_NAME = {};
    const CHURCH_ID_ALL = CHURCH_ID;
    document.querySelectorAll('#evChurches option').forEach(function (o) {
        CHURCH_ID[o.value.toLowerCase()] = o.dataset.id;
        CHURCH_NAME[o.dataset.id] = o.value;
    });
    // While typing, only the id follows; the warning waits until they leave the box.
    function syncChurch(e) {
        const box = el('evChurchName');
        const typed = box.value.trim();
        const id = CHURCH_ID[typed.toLowerCase()] || '';
        el('evChurch').value = id;
        const bad = typed !== '' && !id && !(e && e.type === 'input');
        box.setCustomValidity(bad ? 'Choose a church from the list, or leave it empty for any church.' : '');
        el('evChurchHint').textContent = bad ? 'Choose a church from the list, or leave it empty for any church.'
            : (id ? 'Only at this church.' : 'Leave empty for any church.');
        el('evChurchHint').classList.toggle('is-error', bad);
    }
    if (el('evChurchName')) {
        el('evChurchName').addEventListener('input', syncChurch);
        el('evChurchName').addEventListener('change', syncChurch);
        el('evChurchName').addEventListener('blur', syncChurch);
        el('evForm').addEventListener('submit', function (e) {
            syncChurch();
            if (!el('evChurchName').checkValidity()) { e.preventDefault(); el('evChurchName').reportValidity(); }
        });
    }

    /* A feast day belongs to a town. */
    function syncKind() {
        const feast = el('evKind').value === 'feast';
        const novena = el('evKind').value === 'novena';
        el('evTownField').hidden = !feast;
        el('evTown').required = feast;
        // A novena's tasks are its nights of Mass: no task list is sent.
        el('evNovena').hidden = !novena;
        el('evNights').required = novena;
        el('evTaskSet').hidden = novena;
        el('evTaskSet').disabled = novena;
        syncEvery();
    }
    function syncEvery() {
        el('evEveryHint').textContent = el('evEveryNight').checked
            ? 'A missed night starts the novena again.'
            : 'Any nights within the dates count.';
    }
    if (el('evEveryNight')) el('evEveryNight').addEventListener('change', syncEvery);
    if (el('evKind')) el('evKind').addEventListener('change', syncKind);
    // "Feast day of" fills in with the town picked.
    if (el('evTown')) el('evTown').addEventListener('change', function () {
        const name = el('evName');
        if (this.value && /^Feast day of\s*$/i.test(name.value.trim() + ' ')) name.value = 'Feast day of ' + this.value;
    });

    function syncReward() {
        const t = el('evReward').value;
        el('evRewardValue').hidden = !(t === 'itinerary' || t === 'discount');
        el('evRewardValue').min = t === 'discount' ? 5 : 1;
        if (t === 'discount' && +el('evRewardValue').value < 5) el('evRewardValue').value = 20;
    }

    if (ev) {
        el('evReward').addEventListener('change', syncReward);
        el('evAddTask').addEventListener('click', () => addTask(null));
        list.addEventListener('click', function (e) {
            const b = e.target.closest('[data-remove-task]');
            if (!b || list.children.length < 2) return;
            b.closest('li').remove();
            renumber();
        });
    }

    /* ── Quests for every church ── */
    const q = el('qForm');
    function openQuest(x) {
        q.action = x ? x.url : q.dataset.store;
        el('qMethod').value = x ? 'PUT' : 'POST';
        el('qTitle').textContent = x ? 'Edit ' + x.title : 'Add quest';
        el('qName').value = x ? x.title : '';
        el('qDesc').value = x ? (x.description || '') : '';
        el('qPhoto').checked = x ? !!x.needs_photo : false;
        el('qRequired').checked = x ? !!x.is_required : false;
        el('qActive').checked = x ? !!x.is_active : true;
        el('qOrder').value = x ? x.sort_order : 0;
        el('qIcon').value = x && x.icon ? x.icon : '';
        if (window.GiyaArt) GiyaArt.refresh(q);
        GiyaUI.Modal.open('questModal');
    }

    /* Visit photos: pick a church by typing its name. */
    const vpName = el('vpChurchName');
    if (vpName) {
        const ids = {};
        document.querySelectorAll('#vpChurches option').forEach(o => { ids[o.value.toLowerCase()] = o.dataset.id; });
        vpName.addEventListener('change', function () {
            const id = ids[this.value.trim().toLowerCase()];
            el('vpChurch').value = this.value.trim() ? (id || '') : '';
            if (id || !this.value.trim()) el('vpFilter').submit();
        });
    }

    /* ── Built-in quests ── */
    function openBuiltIn(x) {
        const f = el('biForm');
        f.action = x.url;
        el('biTitle').textContent = 'Edit ' + (x.title || x.default);
        el('biName').value = x.title || '';
        el('biName').placeholder = x.default;
        el('biSub').value = x.sub || '';
        el('biSub').placeholder = x.defaultSub;
        el('biOn').checked = !!x.on;
        el('biStamps').checked = !!x.stamps;
        el('biStamps').disabled = !x.on;
        GiyaUI.Modal.open('builtinModal');
    }
    if (el('biOn')) el('biOn').addEventListener('change', function () {
        el('biStamps').disabled = !this.checked;
        if (!this.checked) el('biStamps').checked = false;
    });

    document.addEventListener('click', function (e) {
        const bi = e.target.closest('[data-builtin]');
        if (bi) { openBuiltIn(JSON.parse(bi.dataset.builtin)); return; }
        const p = e.target.closest('[data-preset]');
        if (p) { openEvent(null, p.dataset.preset); return; }
        const b = e.target.closest('[data-event]');
        if (b) { openEvent(JSON.parse(b.dataset.event)); return; }
        const qq = e.target.closest('[data-quest]');
        if (qq) openQuest(JSON.parse(qq.dataset.quest));
    });
})();
</script>
@endpush
