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
            ->where(function ($q) use ($term) {
                $like = '%'.$term.'%';
                $q->where('name', 'ilike', $like)
                  ->orWhere('location', 'ilike', $like)
                  ->orWhereHas('churchCategory', fn ($c) => $c->where('name', 'ilike', $like));
            })
            ->orderBy('name')
            ->take(8)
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
            // rating is derived now, so sort on the averaged feedback column.
            // The slideshow shows one church at a time and moves on every six
            // seconds, so it can hold up to twenty. Churches with a real photo
            // come first; one without a photo yet gets a drawn slide (a church
            // outline on a warm glow) rather than the grey placeholder.
            'featured'  => Church::active()->featured()->orderByRating()->orderBy('name')->take(20)->get()
                ->sortBy(fn (Church $c) => str_contains($c->imagePath(), 'placeholder') ? 1 : 0)->values(),
            'upcoming'  => $this->upcoming(),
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
