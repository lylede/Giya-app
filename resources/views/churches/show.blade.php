@extends('layouts.app')
@section('title', $church->name)
@section('meta_description', $church->name.', '.($church->municipality ?: $church->location).'. '.\Illuminate\Support\Str::limit(strip_tags((string) $church->history), 140))
@section('meta_image', \Illuminate\Support\Str::startsWith($church->imagePath(), 'http') && ! str_ends_with($church->imagePath(), '.svg') ? $church->imagePath() : asset('images/brand/giya-share.jpg'))

@section('content')

{{-- ─────────────────────────────── Hero ─────────────────────────────── --}}
{{-- No shimmer on the hero. Its image is absolutely positioned inside a
     section that already has a solid brown behind it and a fixed minimum
     height, so there is no white flash and nothing can shift when the photo
     lands - a shimmer here would be decoration, not a fix. --}}
<section class="church-hero">
    @if ($church->imagePath())
        <img src="{{ $church->imagePath() }}" alt="{{ $church->name }}"
             class="church-hero-image">
    @endif
    {{-- Warm brown tinted transparent gradient overlay matching the brand design --}}
    <div class="church-hero-overlay"></div>

    {{-- Free-licensed photos must name their author and licence. The credit
         stays one tap away behind a small info button, instead of printing
         over the photo. --}}
    @if ($credit = $church->photoCredit())
        <div class="church-hero-credit" data-credit>
            <button type="button" class="church-credit-btn" aria-expanded="false" aria-label="Photo credit" data-credit-toggle>
                <i class="bi bi-info-circle" aria-hidden="true"></i>
            </button>
            <a href="{{ $credit['url'] }}" class="church-credit-text" target="_blank" rel="noopener" hidden>{{ $credit['text'] }}</a>
        </div>
        <script>
            (function () {
                var box = document.currentScript.previousElementSibling;
                var btn = box.querySelector('[data-credit-toggle]'), txt = box.querySelector('.church-credit-text');
                btn.addEventListener('click', function (e) {
                    e.stopPropagation();
                    var open = txt.hidden;
                    txt.hidden = !open;
                    btn.setAttribute('aria-expanded', open ? 'true' : 'false');
                });
                document.addEventListener('click', function (e) {
                    if (!box.contains(e.target)) { txt.hidden = true; btn.setAttribute('aria-expanded', 'false'); }
                });
            })();
        </script>
    @endif

    <div class="church-hero-top">
        @php
            [$backUrl, $backLabel] = \App\Support\BackLink::previous(request(), route('map'), __('giya.back.map'));
        @endphp
        <x-back-link :href="$backUrl" :label="$backLabel" tone="dark" />
    </div>

    <div class="church-hero-content">
        @if ($church->category)
            <span class="church-hero-category">
                {{ $church->category }}
            </span>
        @endif

        <h1>
            {{ $church->name }}
        </h1>

        @if ($church->address || $church->location)
            <p class="church-hero-address">
                <i class="bi bi-geo-alt-fill" aria-hidden="true"></i>
                {{ $church->address ?? $church->location }}
            </p>
        @endif

        <div class="church-hero-actions d-flex flex-wrap gap-3">
            <a href="{{ route('map') }}?church={{ $church->id }}" class="btn btn-ghost btn-ghost-inverse">
                <i class="bi bi-map" aria-hidden="true"></i> {{ __('giya.church.view_map') }}
            </a>

            @auth
                <a href="{{ route('map', ['plan' => 1, 'stops' => $church->id]) }}" class="btn btn-ghost btn-ghost-inverse">
                    <i class="bi bi-plus-lg" aria-hidden="true"></i> {{ __('giya.church.add_itinerary') }}
                </a>

                {{-- Saving a destination belongs beside the other actions, not
                     buried in a card elsewhere in the app. --}}
                <button type="button"
                        @class(['btn', 'btn-ghost', 'btn-ghost-inverse', 'church-fav', 'is-saved' => $church->isFavorited()])
                        data-church="{{ $church->id }}"
                        aria-pressed="{{ $church->isFavorited() ? 'true' : 'false' }}"
                        onclick="GiyaChurchFav.toggle(this)">
                    <i class="bi bi-heart-fill" aria-hidden="true"></i>
                    <span class="church-fav-text">{{ $church->isFavorited() ? __('giya.church.saved') : __('giya.common.save') }}</span>
                </button>

                {{-- Notify me: feast days, novenas and schedule changes here,
                     plus a reminder a week before each dated event. --}}
                @php
                    $notified = \App\Models\ChurchFollow::isNotified((int) auth()->id(), $church->id);
                @endphp
                <button type="button"
                        @class(['btn', 'btn-ghost', 'btn-ghost-inverse', 'church-notify', 'is-on' => $notified])
                        data-url="{{ route('churches.notify', $church) }}"
                        aria-pressed="{{ $notified ? 'true' : 'false' }}"
                        title="{{ __('giya.church.notify_hint') }}"
                        onclick="GiyaChurchNotify.toggle(this)">
                    <i class="bi bi-bell-fill" aria-hidden="true"></i>
                    <span class="church-notify-text">{{ $notified ? __('giya.church.notifying') : __('giya.church.notify_me') }}</span>
                </button>
            @else
                <a href="{{ route('login') }}" class="btn btn-ghost btn-ghost-inverse">
                    <i class="bi bi-plus-lg" aria-hidden="true"></i> {{ __('giya.church.add_itinerary') }}
                </a>
                <a href="{{ route('login') }}" class="btn btn-ghost btn-ghost-inverse">
                    <i class="bi bi-heart" aria-hidden="true"></i> {{ __('giya.common.save') }}
                </a>
            @endauth
        </div>
    </div>
</section>

{{-- ─────────────────── Stat strip - overlaps hero bottom edge cleanly ────────────────── --}}
<div class="church-stat-wrap">
    <div class="church-stat-strip card">
        <div class="church-stat-item">
            <div class="church-stat-value is-inline">
                <i class="bi bi-giya-comment" style="color:var(--gold)" aria-hidden="true"></i>
                {{ number_format($church->feedback->count()) }}
            </div>
            <div class="church-stat-label">{{ trans_choice('giya.church.comments_count', $church->feedback->count()) }}</div>
        </div>

        @if ($church->hours_label)
            <div class="church-stat-item">
                <div class="church-stat-value is-inline">
                    <i class="bi bi-clock" aria-hidden="true"></i>
                    {{ $church->hours_label }}
                </div>
                <div class="church-stat-label">
                    {{ $church->isOpenNow() ? 'Open now' : 'Opening hours' }}
                </div>
            </div>
        @endif

        @if (!is_null($church->daily_visits))
            <div class="church-stat-item">
                <div class="church-stat-value is-inline">
                    <i class="bi bi-people-fill" aria-hidden="true"></i>
                    {{ $church->daily_visits }}
                </div>
                <div class="church-stat-label">{{ __('giya.church.visits_month') }}</div>
            </div>
        @endif

    </div>
</div>

<div class="church-detail-page page-wrap">

    {{-- The first thing most visitors want: when is the next Mass. --}}
    @php $nextMass = $church->nextMass(); @endphp
    @if ($nextMass)
        @php
            $at = $nextMass['at'];
            $day = $at->isToday() ? __('giya.church.today')
                : ($at->isTomorrow() ? __('giya.church.tomorrow')
                : ($at->diffInDays(now()->startOfDay(), true) < 7 ? $at->format('l') : $at->format('M j')));
        @endphp
        <a href="#church-schedule" class="church-next-mass" data-open-tab="church-schedule-tab">
            <i class="bi bi-bell-fill" aria-hidden="true"></i>
            <span class="church-next-mass-label">{{ $nextMass['schedule']->is_estimate ? __('giya.church.usual_mass') : __('giya.church.next_mass') }}</span>
            <strong>{{ $day }}, {{ $at->format('g:i A') }}</strong>
            @if ($nextMass['schedule']->is_estimate)
                <span class="church-next-mass-confirm">{{ __('giya.church.please_confirm') }}</span>
            @endif
            <span class="church-next-mass-link">{{ __('giya.church.see_schedule') }} <i class="bi bi-chevron-right" aria-hidden="true"></i></span>
        </a>
    @endif


    {{-- ───────────────────────────── Tabs ─────────────────────────────── --}}
    <div class="church-tabs" role="tablist" aria-label="{{ __('giya.church.details_aria') }}">
        <a href="#church-info" class="church-tab is-active" id="church-info-tab" role="tab" aria-selected="true" aria-controls="church-info">{{ __('giya.church.info') }}</a>
        <a href="#church-schedule" class="church-tab" id="church-schedule-tab" role="tab" aria-selected="false" aria-controls="church-schedule" tabindex="-1">{{ __('giya.church.schedule') }}</a>
        <a href="#church-services" class="church-tab" id="church-services-tab" role="tab" aria-selected="false" aria-controls="church-services" tabindex="-1">{{ __('giya.svc.tab') }}</a>
        <a href="#church-reviews" class="church-tab" id="church-reviews-tab" role="tab" aria-selected="false" aria-controls="church-reviews" tabindex="-1">{{ __('giya.church.reviews') }}</a>
        <a href="#church-guidelines" class="church-tab" id="church-guidelines-tab" role="tab" aria-selected="false" aria-controls="church-guidelines" tabindex="-1">{{ __('giya.church.guidelines') }}</a>
    </div>

    {{-- ─────────────────────────── Info section ───────────────────────── --}}
    <section id="church-info" role="tabpanel" aria-labelledby="church-info-tab" data-church-panel class="church-detail-section">
        <h2 class="section-title church-section-title">About {{ $church->name }}</h2>

        @if ($church->description)
            <p class="church-description">{{ $church->description }}</p>
        @else
            <p class="church-description is-empty">{{ __('giya.church.no_desc') }}</p>
        @endif

        @if ($church->history)
            <h3 class="church-history-title">{{ __('giya.church.history') }}</h3>
            <div class="church-history">{!! nl2br(e($church->history)) !!}</div>
        @endif

        {{-- What to see: highlights the parish or the admin added (ChurchHighlight).
             The same ones are the "Find the highlight" visit quest on a pilgrimage. --}}
        @if ($church->highlights->isNotEmpty())
            <h3 class="church-history-title">{{ __('giya.church.what_to_see') }}</h3>
            <ul class="ch-highlights">
                @foreach ($church->highlights as $h)
                    <li class="ch-highlight">
                        <img src="{{ $h->photo() }}" alt="{{ $h->title }}" loading="lazy">
                        <div>
                            <b>{{ $h->title }}</b>
                            @if ($h->description)<p>{{ $h->description }}</p>@endif
                            @if ($h->where_to_look)<small><i class="bi bi-geo-alt-fill" aria-hidden="true"></i> {{ __('giya.church.where_to_look') }}: {{ $h->where_to_look }}</small>@endif
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif

        <p class="church-info-meta is-address">
            <i class="bi bi-geo-alt" aria-hidden="true"></i>
            {{ $church->address ?? $church->location ?? 'Address not available' }}
        </p>

        <p class="church-info-meta is-hours">
            <i class="bi bi-clock" aria-hidden="true"></i>
            {{ $church->hours_label ?? 'Time not available' }}
        </p>

        {{-- The parish office, from the Archdiocese of Cebu directory. --}}
        @if ($church->contact_phone || $church->contact_email || $church->facebook_url)
            <h3 class="church-history-title">{{ __('giya.church.contact') }}</h3>
            <ul class="church-contact">
                @foreach ($church->phoneNumbers() as [$shown, $dial])
                    <li>
                        <i class="bi bi-telephone" aria-hidden="true"></i>
                        <a href="tel:{{ $dial }}">{{ $shown }}</a>
                    </li>
                @endforeach
                @if ($church->contact_email)
                    @foreach (array_filter(array_map('trim', explode(',', $church->contact_email))) as $email)
                        <li>
                            <i class="bi bi-envelope" aria-hidden="true"></i>
                            <a href="mailto:{{ $email }}">{{ $email }}</a>
                        </li>
                    @endforeach
                @endif
                @if ($church->facebook_url)
                    <li>
                        <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i>
                        <a href="{{ $church->facebook_url }}" target="_blank" rel="noopener">{{ __('giya.church.facebook') }}</a>
                    </li>
                @endif
            </ul>
        @endif
    </section>

    {{-- ──────────────────── Schedule + Upcoming events ─────────────────── --}}
    <div id="church-schedule" role="tabpanel" aria-labelledby="church-schedule-tab" data-church-panel hidden class="church-detail-grid">

        <section>
            <h2 class="section-title church-section-title">{{ __('giya.church.mass_schedule') }}</h2>
            @auth
                @if (auth()->user()->isAdmin())
                    {{-- Admins only: open this church in the schedule timetable. --}}
                    <a href="{{ route('admin.schedules', ['view' => 'church', 'church_id' => $church->id]) }}"
                       class="btn btn-outline btn-sm church-admin-sched"><i class="bi bi-calendar3"></i> {{ __('giya.church.edit_schedule') }}</a>
                @endif
            @endauth

            <div class="card church-schedule-card">
                @if ($church->schedules->where('event_type', 'Mass')->contains('is_estimate', true))
                    <p class="church-schedule-estimate">
                        <i class="bi bi-info-circle" aria-hidden="true"></i>
                        {{ __('giya.church.usual_times') }}
                    </p>
                @endif
                @php $massTimes = $church->massTimetableWithLanguage(); @endphp
                @forelse ($massTimes as $dayLabel => $times)
                    <div class="church-schedule-day">
                        <div class="church-schedule-day-label">{{ $dayLabel }}</div>
                        <div>
                            @foreach ($times as $mass)
                                {{-- The language, when the parish has confirmed one, is written after the time. --}}
                                <span class="church-schedule-time">{{ $mass['time'] }}@if ($mass['language']) <span class="church-schedule-lang">{{ __('giya.church.lang_'.strtolower($mass['language'])) }}</span>@endif</span>
                            @endforeach
                        </div>
                    </div>
                @empty
                    <x-empty-state icon="calendar-x" :title="__('giya.church.no_schedule')"
                                    :desc="__('giya.church.no_schedule_d')" />
                @endforelse
            </div>

            {{-- The Masses of the coming week, each with Remind me (an hour
                 before) and, from 10 minutes before a Mass, Check in with
                 a photo for the Mass stamp (MassCheckInController). --}}
            @php
                $soon = array_slice(\App\Support\MassTime::upcoming($church, 7), 0, 8);
                $reminders = auth()->check() ? \App\Support\MassReminders::keysFor(auth()->id()) : [];
            @endphp
            {{-- Checked in at Mass here: the stamp to collect once it ends. --}}
            @auth
                @php $myMass = \App\Models\MassCheckIn::open(auth()->id()); @endphp
                @if ($myMass && $myMass->church_id === $church->id)
                    <a class="mass-mine" href="{{ route('mass.show') }}">
                        <i class="bi bi-{{ $myMass->state() === 'collect' ? 'check-circle-fill' : 'hourglass-split' }}" aria-hidden="true"></i>
                        <span>{{ $myMass->state() === 'collect' ? __('giya.mass.collect_btn') : __('giya.mass.waiting_body', ['time' => $myMass->ends_at->timezone(config('app.timezone'))->format('g:i A'), 'church' => $church->name]) }}</span>
                        <i class="bi bi-chevron-right" aria-hidden="true"></i>
                    </a>
                @endif
            @endauth
            @if ($soon)
                <h3 class="mass-week-title">{{ __('giya.massrem.week') }}</h3>
                <ul class="mass-week">
                    @foreach ($soon as $m)
                        @php
                            $weekday = $m['schedule']->weekdays() ? $m['starts']->dayOfWeek : null;
                            $key = $m['schedule']->id.':'.($weekday ?? 'd');
                            $open = \App\Support\MassTime::canCheckIn($m);
                        @endphp
                        <li @class(['mass-row', 'is-now' => \App\Support\MassTime::isOpen($m)])>
                            <span class="mass-when">
                                <b>{{ $m['starts']->isToday() ? __('giya.massrem.today') : $m['starts']->translatedFormat('D, M j') }}</b>
                                <span>{{ $m['starts']->format('g:i A') }}@if ($m['schedule']->language) · {{ __('giya.church.lang_'.strtolower($m['schedule']->language)) }}@endif</span>
                            </span>
                            @auth
                                @if ($open)
                                    <a class="btn btn-primary btn-sm" href="{{ route('mass.show', ['church' => $church->id]) }}">
                                        <i class="bi bi-camera-fill" aria-hidden="true"></i> {{ __('giya.massrem.check_in') }}
                                    </a>
                                @endif
                                <button type="button" @class(['mass-bell', 'is-on' => isset($reminders[$key])])
                                        data-remind="{{ route('mass.remind', $m['schedule']) }}" data-weekday="{{ $weekday }}"
                                        aria-pressed="{{ isset($reminders[$key]) ? 'true' : 'false' }}"
                                        aria-label="{{ __('giya.massrem.aria', ['when' => $m['starts']->translatedFormat('l g:i A')]) }}">
                                    <i class="bi bi-bell-fill" aria-hidden="true"></i>
                                    <span>{{ isset($reminders[$key]) ? __('giya.massrem.set') : __('giya.massrem.remind') }}</span>
                                </button>
                            @endauth
                        </li>
                    @endforeach
                </ul>
                @guest
                    <p class="mass-week-note">{{ __('giya.massrem.guest') }}</p>
                @else
                    <p class="mass-week-note">{{ __('giya.massrem.note') }}</p>
                @endguest
            @endif
        </section>

        <section id="church-events">
            <h2 class="section-title church-section-title">{{ __('giya.church.events') }}</h2>

            @php
                $upcomingEvents = $church->schedules
                    ->filter(fn ($schedule) => strcasecmp($schedule->event_type, 'Mass') !== 0)
                    ->filter(fn ($schedule) => $schedule->is_recurring
                        || ! $schedule->schedule_date
                        || $schedule->schedule_date->isToday()
                        || $schedule->schedule_date->isFuture())
                    // Soonest first; events without a date last.
                    ->sortBy(fn ($schedule) => $schedule->schedule_date?->format('Y-m-d') ?? '9999-12-31')
                    ->values();
            @endphp

            @forelse ($upcomingEvents as $event)
                {{-- Name first, then when and where on their own lines. The date
                     used to sit in a third column; a long one ("Yearly - 3rd Sunday
                     of January (Jan 17, 2027)") squeezed the name down to one
                     letter per line. --}}
                <div class="church-event-row card">
                    <span class="church-event-badge">
                        <i class="bi bi-star-fill" aria-hidden="true"></i>
                        <span>{{ $event->event_type }}</span>
                    </span>
                    <div class="church-event-details">
                        <div class="church-event-name">{{ $event->event_name }}</div>
                        <div class="church-event-when">
                            <i class="bi bi-calendar-event" aria-hidden="true"></i>
                            {{ $event->day_label }}@if ($event->start_time) &middot; {{ $event->timeLabel($event->start_time) }}@endif
                        </div>
                        <div class="church-event-where">
                            <i class="bi bi-geo-alt" aria-hidden="true"></i>
                            {{ $event->location ?? $church->name }}
                        </div>
                    </div>
                </div>
            @empty
                <x-empty-state icon="calendar-x" :title="__('giya.church.no_events')"
                                :desc="__('giya.church.no_events_d')" />
            @endforelse
        </section>
    </div>

    {{-- ─────────────── Services: sacraments and their fees ─────────────── --}}
    <section id="church-services" role="tabpanel" aria-labelledby="church-services-tab" data-church-panel hidden class="church-detail-section">
        <h2 class="section-title church-section-title">{{ __('giya.svc.title') }}</h2>
        <p class="church-guide-intro">{{ __('giya.svc.intro', ['church' => $church->name]) }}</p>

        @if ($services->isEmpty())
            <div class="svc-empty">
                <i class="bi bi-giya-spires" aria-hidden="true"></i>
                <p>{{ __('giya.svc.none') }}</p>
            </div>
        @else
            <ul class="svc-list">
                @foreach ($services as $sv)
                    @php $reqs = $sv->requirementList(); @endphp
                    <li class="svc-card">
                        <div class="svc-top">
                            <span class="svc-icon" aria-hidden="true">@include('churches.svc-icon', ['kind' => $sv->kind, 'uid' => $sv->id])</span>
                            <div class="svc-name">
                                <h3>{{ $sv->title() }}</h3>
                                @if ($sv->schedule)<p class="svc-when"><i class="bi bi-calendar3" aria-hidden="true"></i> {{ $sv->schedule }}</p>@endif
                            </div>
                            <div class="svc-price">
                                <b @class(['is-ask' => $sv->price_min === null && $sv->price_max === null])>{{ $sv->priceLabel() }}</b>
                                @if ($sv->is_estimate)<span class="svc-est">{{ __('giya.svc.estimate') }}</span>@endif
                                @if ($sv->price_note)<small>{{ $sv->price_note }}</small>@endif
                            </div>
                        </div>
                        @if ($reqs)
                            <details class="svc-reqs">
                                <summary>{{ trans_choice('giya.svc.reqs', count($reqs), ['count' => count($reqs)]) }}</summary>
                                <ul>
                                    @foreach ($reqs as $req)<li>{{ $req }}</li>@endforeach
                                </ul>
                            </details>
                        @endif
                        @if ($sv->how_to)
                            <p class="svc-how"><i class="bi bi-info-circle" aria-hidden="true"></i> {{ $sv->how_to }}</p>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif

        {{-- Fees change: the parish office has the final word. --}}
        <div class="svc-office">
            <div>
                <b>{{ __('giya.svc.office_title') }}</b>
                <p>{{ __('giya.svc.office_body') }}</p>
                @if ($services->contains('is_estimate', true))<p>{{ __('giya.svc.estimate_note') }}</p>@endif
            </div>
            <div class="svc-office-actions">
                @foreach (array_slice($church->phoneNumbers(), 0, 1) as [$shown, $dial])
                    <a class="btn btn-primary btn-sm" href="tel:{{ $dial }}"><i class="bi bi-telephone" aria-hidden="true"></i> {{ __('giya.svc.call') }}</a>
                @endforeach
                @if ($church->contact_email)
                    <a class="btn btn-outline btn-sm" href="mailto:{{ trim(explode(',', $church->contact_email)[0]) }}"><i class="bi bi-envelope" aria-hidden="true"></i> {{ __('giya.svc.email') }}</a>
                @endif
                @if ($church->facebook_url)
                    <a class="btn btn-outline btn-sm" href="{{ $church->facebook_url }}" target="_blank" rel="noopener"><i class="bi bi-box-arrow-up-right" aria-hidden="true"></i> {{ __('giya.church.facebook') }}</a>
                @endif
            </div>
        </div>
    </section>

    <section id="church-reviews" role="tabpanel" aria-labelledby="church-reviews-tab" data-church-panel hidden class="church-detail-section">
        @php $comments = $church->feedback; @endphp

        <h2 class="section-title church-section-title">{{ __('giya.church.reviews') }} <span class="cm-count" data-cm-count>{{ $comments->count() ?: '' }}</span></h2>

        {{-- Write a comment, as on Facebook: it shows at once. --}}
        @auth
            @php $me = auth()->user(); @endphp
            <form method="POST" action="{{ route('churches.comments.store', $church) }}" class="cm-compose" data-cm-form>
                @csrf
                <span class="cm-photo">
                    @if ($mf = \App\Support\PilgrimFrame::for($me))
                        @include('profile.gold-frame', ['user' => $me, 'finish' => $mf, 'mini' => true, 'fid' => 'gfcMe'])
                    @else
                        <span class="cm-avatar" aria-hidden="true">@if ($me->avatarPath())<img src="{{ $me->avatarPath() }}" alt="">@else{{ $me->initials() }}@endif</span>
                    @endif
                </span>
                <div class="cm-box">
                    <label for="cmText" class="visually-hidden">{{ __('giya.comments.label', ['church' => $church->name]) }}</label>
                    <textarea id="cmText" name="comment" rows="1" maxlength="1000" required minlength="2"
                              placeholder="{{ __('giya.comments.placeholder') }}">{{ old('comment') }}</textarea>
                    <button type="submit" class="cm-send" aria-label="{{ __('giya.comments.post') }}" title="{{ __('giya.comments.post') }}" disabled>
                        <i class="bi bi-arrow-up" aria-hidden="true"></i>
                    </button>
                </div>
                @error('comment')<p class="cm-error" role="alert">{{ $message }}</p>@enderror
                <p class="cm-error" data-cm-error role="alert" hidden></p>
            </form>
        @else
            <p class="cm-guest"><a href="{{ route('login') }}">{{ __('giya.comments.login') }}</a></p>
        @endauth

        <div class="cm-list" data-cm-list>
            @foreach ($comments as $feedback)
                @include('churches.comment', ['feedback' => $feedback])
            @endforeach
        </div>
        @if ($comments->isEmpty())
            <p class="cm-empty" data-cm-empty>{{ __('giya.comments.first') }}</p>
        @endif

        @if ($stories->isNotEmpty())
            <h3 class="church-stories-title">{{ __('giya.story.on_church') }}</h3>
            <div class="church-stories">
                @foreach ($stories as $story)
                    @include('passport.story-card', ['story' => $story])
                @endforeach
            </div>
        @endif

    </section>

    <section id="church-guidelines" role="tabpanel" aria-labelledby="church-guidelines-tab" data-church-panel hidden class="church-detail-section">
        <h2 class="section-title church-section-title">{{ __('giya.church.guidelines') }}</h2>
        <p class="church-guide-intro">{{ __('giya.church.guide_intro') }}</p>
        <ul class="church-guide-list">
            {{-- Drawn icons, in the order of the list in every language. --}}
            @php $guideArt = ['modest', 'quiet', 'photos', 'time', 'food', 'praying', 'offerings']; @endphp
            @foreach (__('giya.church.guide_list') as $gi => [$icon, $title, $text])
                <li class="church-guide-item">
                    <span class="church-guide-icon" aria-hidden="true">
                        @if (isset($guideArt[$gi]))@include('churches.guide-icon', ['kind' => $guideArt[$gi]])@else<i class="bi {{ $icon }}"></i>@endif
                    </span>
                    <div>
                        <strong>{{ $title }}</strong>
                        <p>{{ $text }}</p>
                    </div>
                </li>
            @endforeach
        </ul>
    </section>
</div>

@push('head')
    <link rel="stylesheet" href="{{ asset('assets/css/church-show.css') }}?v={{ filemtime(public_path('assets/css/church-show.css')) }}">
@endpush

@push('scripts')
<script>
    /* Remind me on a Mass: on or off, an hour before it starts. */
    document.querySelectorAll('[data-remind]').forEach((btn) => {
        btn.addEventListener('click', async () => {
            btn.disabled = true;
            try {
                const res = await fetch(btn.dataset.remind, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json',
                               'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                    body: JSON.stringify({ weekday: btn.dataset.weekday === '' ? null : Number(btn.dataset.weekday) }),
                });
                const data = await res.json();
                btn.classList.toggle('is-on', data.on);
                btn.setAttribute('aria-pressed', data.on ? 'true' : 'false');
                btn.querySelector('span').textContent = data.on ? @js(__('giya.massrem.set')) : @js(__('giya.massrem.remind'));
                if (window.GiyaToast) GiyaToast.show(data.message);
            } catch (e) {
                if (window.GiyaToast) GiyaToast.show(@js(__('giya.massrem.failed')));
            }
            btn.disabled = false;
        });
    });

    document.querySelectorAll('.church-tab').forEach((tab) => {
        tab.addEventListener('click', (event) => {
            event.preventDefault();

            document.querySelectorAll('.church-tab').forEach((item) => {
                const active = item === tab;
                item.classList.toggle('is-active', active);
                item.setAttribute('aria-selected', active ? 'true' : 'false');
                item.tabIndex = active ? 0 : -1;
            });

            document.querySelectorAll('[data-church-panel]').forEach((panel) => {
                panel.hidden = panel.id !== tab.getAttribute('aria-controls');
            });
        });
    });

    // "Next Mass" opens the Schedule tab and scrolls to it.
    document.querySelectorAll('[data-open-tab]').forEach((link) => {
        link.addEventListener('click', (event) => {
            event.preventDefault();
            const tab = document.getElementById(link.dataset.openTab);
            if (!tab) return;
            tab.click();
            tab.scrollIntoView({ behavior: 'smooth', block: 'start' });
        });
    });

    // An address ending in #church-reviews (or #comment-12) opens that tab.
    (function () {
        const hash = location.hash.slice(1);
        if (!hash) return;
        const target = document.getElementById(hash);
        const panel = target && (target.matches('[data-church-panel]') ? target : target.closest('[data-church-panel]'));
        const tab = panel && document.querySelector('.church-tab[aria-controls="' + panel.id + '"]');
        if (!tab) return;
        tab.click();
        (target === panel ? tab : target).scrollIntoView({ block: 'center' });
    })();

    /* Comments, as on Facebook: the box grows as you type, Enter posts
       (Shift+Enter for a new line), and the comment shows at the top at once. */
    (function () {
        const form = document.querySelector('[data-cm-form]');
        if (!form) return;
        const box = form.querySelector('textarea');
        const send = form.querySelector('.cm-send');
        const err = form.querySelector('[data-cm-error]');
        const list = document.querySelector('[data-cm-list]');
        const grow = () => { box.style.height = 'auto'; box.style.height = Math.min(box.scrollHeight, 220) + 'px'; send.disabled = box.value.trim().length < 2; };
        box.addEventListener('input', grow);
        box.addEventListener('keydown', (e) => {
            if (e.key === 'Enter' && !e.shiftKey && !e.isComposing && window.matchMedia('(hover: hover)').matches) {
                e.preventDefault();
                if (!send.disabled) form.requestSubmit();
            }
        });
        form.addEventListener('submit', async (e) => {
            e.preventDefault();
            if (box.value.trim().length < 2) return;
            send.disabled = true;
            err.hidden = true;
            try {
                const res = await fetch(form.action, {
                    method: 'POST',
                    headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': form.querySelector('[name=_token]').value },
                    body: new FormData(form),
                });
                const data = await res.json();
                if (!res.ok) throw new Error((data.errors && data.errors.comment && data.errors.comment[0]) || data.message || '');
                list.insertAdjacentHTML('afterbegin', data.html);
                document.querySelectorAll('[data-cm-count]').forEach((c) => { c.textContent = data.count; });
                const empty = document.querySelector('[data-cm-empty]');
                if (empty) empty.remove();
                box.value = '';
                grow();
            } catch (ex) {
                err.textContent = ex.message || @js(__('giya.comments.failed'));
                err.hidden = false;
                send.disabled = false;
            }
        });
        grow();
    })();
</script>
<script>
window.GiyaChurchNotify = {
    toggle(btn) {
        const on = !btn.classList.contains('is-on');
        const label = (state) => state ? @json(__('giya.church.notifying')) : @json(__('giya.church.notify_me'));
        const paint = (state) => {
            btn.classList.toggle('is-on', state);
            btn.setAttribute('aria-pressed', String(state));
            btn.querySelector('.church-notify-text').textContent = label(state);
        };

        paint(on);   // flip first; put it back if the save fails

        fetch(btn.dataset.url, {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                'Accept': 'application/json',
            },
        })
            .then(r => r.json())
            .then(d => {
                if (!d.ok) throw new Error('rejected');
                paint(d.notify);
                // Turned on: offer the same news in the phone's notification bar.
                if (d.notify && window.GiyaPush) GiyaPush.offer(btn.parentElement);
            })
            .catch(() => paint(!on));
    },
};

window.GiyaChurchFav = {
    toggle(btn) {
        const saved = !btn.classList.contains('is-saved');

        /* Flip first, then persist. A save that waits on the network feels
           broken; if the request fails the button is put back. */
        btn.classList.toggle('is-saved', saved);
        btn.setAttribute('aria-pressed', String(saved));
        btn.querySelector('.church-fav-text').textContent = saved ? @json(__('giya.church.saved')) : @json(__('giya.common.save'));

        fetch('{{ route('favorites.toggle') }}', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                'Accept': 'application/json',
            },
            body: JSON.stringify({ church_id: btn.dataset.church }),
        })
            .then(r => r.json())
            .then(d => {
                if (d.ok) return;
                throw new Error('rejected');
            })
            .catch(() => {
                btn.classList.toggle('is-saved', !saved);
                btn.setAttribute('aria-pressed', String(!saved));
                btn.querySelector('.church-fav-text').textContent = !saved ? @json(__('giya.church.saved')) : @json(__('giya.common.save'));
            });
    },
};
</script>
@endpush
@endsection