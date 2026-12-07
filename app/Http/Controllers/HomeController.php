<?php

namespace App\Http\Controllers;

use App\Models\Church;
use App\Models\Schedule;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function index(): View
    {
        return view('home', $this->homeData());
    }

    public function landing(): View|\Illuminate\Http\RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->route('home');
        }

        // First visit on this phone or browser: the welcome slides first.
        if (! \App\Http\Controllers\OnboardingController::seen(request())) {
            return redirect()->route('onboarding');
        }

        return view('home', $this->homeData());
    }

    public function search(\Illuminate\Http\Request $request): \Illuminate\Http\JsonResponse
    {
        $term = trim((string) $request->query('q'));

        if (mb_strlen($term) < 2) {
            return response()->json(['ok' => true, 'items' => []]);
        }

        $items = Church::with('churchCategory', 'schedules')
            ->active()
            ->search($term)
            ->orderBy('name')
            ->get()
            ->map(fn (Church $c) => [
                'id'       => $c->id,
                'name'     => $c->name,
                'location' => $c->location,
                'category' => $c->category,
                'image'    => $c->imagePath(),
                'open'     => $c->isOpenNow(),
                'url'      => route('churches.show', $c),
            ]);

        return response()->json(['ok' => true, 'items' => $items, 'term' => $term]);
    }

    private function homeData(): array
    {
        return [
            // The slideshow shows one church at a time and moves on every six
            // seconds, so it can hold up to twenty. Churches with a real photo
            // come first; one without a photo yet gets a drawn slide (a church
            // outline on a warm glow) rather than the grey placeholder.
            'featured'  => Church::active()->featured()->orderBy('name')->take(20)->get()
                ->sortBy(fn (Church $c) => str_contains($c->imagePath(), 'placeholder') ? 1 : 0)->values(),
            'upcoming'  => $this->upcoming(),
            'journey'   => $this->journey(),
            'stats'     => [
                'churches' => Church::active()->count(),
                // Towns and cities, not addresses: "Osmena Blvd, Cebu City" and
                // "P. Burgos St, Cebu City" are one place, Cebu City.
                'cities'   => Church::active()->get(['municipality', 'location'])
                    ->map(fn ($c) => mb_strtolower(\App\Services\RoutePlanner::townName((string) ($c->municipality ?: $c->location))))
                    ->filter()->unique()->count(),
            ],
        ];
    }

    /**
     * The "Start Your Journey" cards: where each one goes, and a short live
     * line under it (churches open now, the event running, a Visita in
     * progress), so the cards say something about today.
     */
    private function journey(): array
    {
        $user = \Illuminate\Support\Facades\Auth::user();

        $openNow = Church::active()->get()->filter->isOpenNow()->count();

        // Start a Quest: the event running now, if there is one.
        $event = \App\Support\PassportEvents::ready()
            ? \App\Models\PassportEvent::running()->orderBy('ends_on')->first()
            : null;
        $stamps = $user ? \App\Support\PassportBook::stampCount($user) : 0;

        $visita = $user
            ? \App\Models\Itinerary::with('stops')->where('user_id', $user->id)->where('status', 'Active')
                ->whereHas('itineraryType', fn ($q) => $q->whereRaw('LOWER(name) = ?', ['visita iglesia']))
                ->latest('updated_at')->first()
            : null;

        return [
            'nearby' => [
                'url'  => route('map'),
                'live' => trans_choice('giya.home.live_open', $openNow, ['count' => $openNow]),
            ],
            'quest' => [
                'url'  => ! $user ? route('login')
                    : ($event ? route('passport.event', $event) : route('profile', ['tab' => 'passport'])),
                'live' => $event
                    ? __('giya.home.live_event', ['event' => \Illuminate\Support\Str::limit($event->title, 22), 'date' => $event->ends_on->translatedFormat('M j')])
                    : ($user && $stamps ? trans_choice('giya.home.live_stamps', $stamps, ['count' => $stamps]) : __('giya.home.live_quest')),
                'hot'  => (bool) $event,
            ],
            'visita' => [
                'url'  => ! $user ? route('login') : ($visita ? route('plan.show', $visita) : route('plan.visita')),
                'live' => $visita
                    ? __('giya.home.live_visita', ['done' => $visita->stops->where('is_visited', true)->count(), 'total' => $visita->stops->count()])
                    : __('giya.home.live_visita_new'),
            ],
            'ask' => [
                'url'  => $user ? route('chatbot') : route('login'),
                'live' => __('giya.home.live_ask'),
            ],
        ];
    }

    /**
     * The next few published activities, soonest first. Dated ones from
     * today on (a yearly festival shows this year's date); weekly and daily
     * ones after them. It used to list past events first.
     */
    private function upcoming()
    {
        Schedule::rollForwardDue();

        return Schedule::with('church')
            ->where('status', 'Published')
            ->where(fn ($q) => $q->whereNull('schedule_date')->orWhereDate('schedule_date', '>=', today()->toDateString()))
            ->orderByRaw('schedule_date IS NULL')
            ->orderBy('schedule_date')
            ->orderBy('start_time')
            ->take(5)
            ->get();
    }
}
