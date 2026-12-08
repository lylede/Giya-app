<?php

namespace App\Http\Controllers\Admin;

use App\Support\Uploads;
use App\Http\Controllers\Controller;
use App\Models\Church;
use App\Models\ChurchCategory;
use App\Models\ChurchImage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class ChurchController extends Controller
{
    /**
     * The cities and municipalities a GIYA address can name.
     *
     * The same list the municipality column was filled from, kept here so a
     * church added later is read the same way as the ones that were there
     * when the column arrived.
     *
     * Order does not matter here, because townIn() matches the longest name
     * first. That is not a nicety: 'Bantayan' is inside 'Daanbantayan', and
     * with the list taken as written every Daanbantayan address was being
     * filed under Bantayan - a town three hours away. Sorting at match time
     * means the next name someone adds cannot reintroduce it.
     */
    public const TOWNS = [
        'Lapu-Lapu City', 'Mandaue City', 'Talisay City', 'Naga City',
        'Carcar City', 'Danao City', 'Toledo City', 'Bogo City', 'Cebu City',
        'Minglanilla', 'Consolacion', 'Compostela', 'San Fernando', 'Sibonga',
        'Argao', 'Dalaguete', 'Liloan', 'Cordova', 'Balamban', 'Barili',
        'Oslob', 'Moalboal', 'Badian', 'Boljoon', 'Dumanjug', 'Ronda',
        'Alcoy', 'Aloguinsan', 'Asturias', 'Catmon', 'Ginatilan', 'Malabuyoc',
        'Pinamungajan', 'Samboan', 'Santander', 'Sogod', 'Tabogon',
        'Tabuelan', 'Tuburan', 'Alcantara', 'Alegria', 'Bantayan', 'Carmen',
        'Daanbantayan', 'Madridejos', 'Medellin', 'Pilar', 'Poro',
        'San Francisco', 'San Remigio', 'Santa Fe', 'Borbon', 'Tudela',
    ];

    /** The longest town name found in a string, or null when none is. */
    public static function townIn(?string $haystack): ?string
    {
        if (! $haystack) {
            return null;
        }

        $towns = self::TOWNS;
        usort($towns, fn ($a, $b) => mb_strlen($b) <=> mb_strlen($a));

        foreach ($towns as $town) {
            if (stripos($haystack, $town) !== false) {
                return $town;
            }
        }

        return null;
    }

    public function index(Request $request): View
    {
        /*
           when() hands the CONDITION to the callback, not the value. The old
           line tested `$request->category !== 'All'`, so the callback received
           `true` and searched for a category literally named "1" - which is why
           filtering by category returned an empty table.

           Passing the value itself means the callback receives the value.
        */
        $category = $request->category === 'All' ? null : $request->category;

        $churches = Church::with('churchCategory', 'primaryImage')
            ->withCount(['feedback as comment_count' => fn ($q) => $q->where('status', 'Approved')])
            ->search($request->search)
            ->when($category, fn ($q, $name) => $q->ofCategory($name))
            ->when($request->status === 'active', fn ($q) => $q->where('is_active', true))
            ->when($request->status === 'hidden', fn ($q) => $q->where('is_active', false))
            ->orderBy('name')
            ->paginate($perPage = $this->perPage($request, 10))
            ->withQueryString();

        /* For the map's "needs attention" pins: how many published Masses
           each church has, in the same query as the pins. */
        $all = Church::with('churchCategory', 'primaryImage')
            ->withCount([
                'schedules as live_schedules' => fn ($q) => $q->where('status', 'Published'),
            ])
            ->get();

        return view('admin.destinations', [
            'churches'   => $churches,
            'perPage'    => $perPage,

            /* Counted from the collection already in memory for the map
               pins, so the headline row costs no extra query. */
            'summary' => [
                'total'      => $all->count(),
                'published'  => $all->where('is_active', true)->count(),
                'draft'      => $all->where('is_active', false)->count(),
                'mapped'     => $all->filter(fn (Church $c) => $c->latitude && $c->longitude)->count(),
            ],

            'search'     => $request->search,
            'category'   => $request->category ?? 'All',
            'categories' => ChurchCategory::orderBy('name')->pluck('name')->prepend('All')->all(),

            // Pins on the picker map.
            'markers' => $all
                ->filter(fn (Church $c) => $c->latitude && $c->longitude)
                ->map(fn (Church $c) => [
                    'id'     => $c->id,
                    'name'   => $c->name,
                    'lat'    => (float) $c->latitude,
                    'lng'    => (float) $c->longitude,
                    'image'  => $c->imagePath(),
                    'color'  => $c->color(),
                    'active' => (bool) $c->is_active,
                    'issues' => self::issues($c),
                ])->values()->all(),

            // Full records so clicking edit fills the form without another request.
            'rows' => $all->map(fn (Church $c) => [
                'id'          => $c->id,
                'name'        => $c->name,
                'category'    => $c->category,
                'location'    => $c->location,
                'municipality'=> $c->municipality,
                'major'       => (bool) $c->is_major,
                'address'     => $c->address,
                'phone'       => $c->contact_phone,
                'email'       => $c->contact_email,
                'facebook'    => $c->facebook_url,
                'lat'         => $c->latitude ? (float) $c->latitude : null,
                'lng'         => $c->longitude ? (float) $c->longitude : null,
                'open'        => $c->opening_time ? substr($c->opening_time, 0, 5) : '',
                'close'       => $c->closing_time ? substr($c->closing_time, 0, 5) : '',
                'description' => $c->description,
                'history'     => $c->history,
                'image'       => $c->imagePath(),
                'active'      => (bool) $c->is_active,
            ])->values()->all(),
        ]);
    }

    /** Handles both create and update. The form posts church_id when editing. */
    /**
     * What a church still needs, for the map's "needs attention" pins:
     * photo (only the placeholder), schedule (no published Mass or event),
     * hidden (not shown to devotees).
     */
    public static function issues(Church $c): array
    {
        $issues = [];
        if (str_contains($c->imagePath(), 'placeholder')) $issues[] = 'photo';
        if ((int) ($c->live_schedules ?? $c->schedules()->where('status', 'Published')->count()) === 0) $issues[] = 'schedule';
        if (! $c->is_active) $issues[] = 'hidden';

        return $issues;
    }

    /**
     * Everything the map's side panel shows for one church: its photos, its
     * Masses and events, and its comments (pending first, then the latest).
     */
    public function panel(Church $church): \Illuminate\Http\JsonResponse
    {
        $church->loadCount([
            'schedules as live_schedules' => fn ($q) => $q->where('status', 'Published'),
            'feedback as approved_reviews' => fn ($q) => $q->where('status', 'Approved'),
        ]);

        $schedules = $church->schedules()->orderByRaw('start_time IS NULL, start_time')->get();
        $reviews = $church->feedback()->with('user:id,name')
            ->orderByRaw("CASE WHEN status = 'Pending' THEN 0 ELSE 1 END")
            ->latest('created_at')->limit(8)->get();

        return response()->json([
            'id'       => $church->id,
            'issues'   => self::issues($church),
            'photos'   => $church->images()->orderByDesc('is_primary')->get()
                ->map(fn ($i) => ['url' => $i->path(), 'primary' => (bool) $i->is_primary, 'caption' => $i->caption])->values(),
            'schedule' => [
                'published' => $schedules->where('status', 'Published')->count(),
                'drafts'    => $schedules->where('status', '!=', 'Published')->count(),
                'items'     => $schedules->take(12)->map(fn ($s) => [
                    'name'   => $s->event_name,
                    'type'   => $s->event_type,
                    'when'   => $s->day_label,
                    'time'   => $s->start_time ? $s->timeLabel($s->start_time) : '',
                    'status' => $s->status,
                ])->values(),
                'url' => route('admin.schedules', ['view' => 'church', 'church_id' => $church->id]),
            ],
            // What to see; the first is the "Find the highlight" visit quest.
            'highlights' => [
                'add'   => route('admin.highlights.store', $church),
                'items' => $church->highlights()->get()->map(fn ($h) => [
                    'id'          => $h->id,
                    'title'       => $h->title,
                    'description' => $h->description,
                    'where'       => $h->where_to_look,
                    'order'       => $h->sort_order,
                    'photo'       => $h->image_url ? $h->photo() : null,
                    'update'      => route('admin.highlights.update', $h),
                    'delete'      => route('admin.highlights.destroy', $h),
                ])->values(),
            ],
            // Sacraments and services with their fees (church page, Services tab).
            'services' => \App\Models\ChurchService::ready() ? [
                'add'   => route('admin.services.store', $church),
                'fill'  => route('admin.services.fill', $church),
                // Churches with a list to copy from.
                'from'  => \App\Models\Church::whereKeyNot($church->id)->whereHas('services')->orderBy('name')->get(['id', 'name', 'municipality'])
                    ->map(fn ($c) => ['id' => $c->id, 'name' => $c->name.($c->municipality ? ' ('.$c->municipality.')' : '')])->values(),
                'items' => $church->services()->get()->map(fn ($s) => [
                    'id' => $s->id, 'kind' => $s->kind, 'name' => $s->name, 'title' => $s->title(), 'icon' => $s->icon(),
                    'price' => $s->priceLabel(), 'price_min' => $s->price_min, 'price_max' => $s->price_max,
                    'price_note' => $s->price_note, 'schedule' => $s->schedule, 'requirements' => $s->requirements,
                    'how_to' => $s->how_to, 'active' => $s->is_active, 'estimate' => (bool) $s->is_estimate, 'order' => $s->sort_order,
                    'update' => route('admin.services.update', $s), 'delete' => route('admin.services.destroy', $s),
                ])->values(),
            ] : null,
            // Passport page: the standard badges, and this church's own.
            'passport' => [
                // The quests every church has, as they are at this church.
                'every'    => collect(\App\Support\QuestSetup::BUILT_IN)
                    ->reject(fn ($k) => $k === 'highlight' && $church->highlights->isEmpty())
                    ->map(fn ($k) => ['key' => $k, 'builtin' => true])
                    ->concat(\App\Support\QuestSetup::everywhere()->map(fn ($q) => ['key' => $q->key(), 'builtin' => false]))
                    ->map(function ($row) use ($church) {
                        $k = $row['key'];
                        $usual = $row['builtin'] ? \App\Support\QuestSetup::builtIn()[$k] : null;
                        $here = \App\Support\QuestSetup::here($church, $k);
                        $extra = $row['builtin'] ? null : \App\Support\QuestSetup::extra($k);

                        return [
                            'key'        => $k,
                            'builtin'    => $row['builtin'],
                            'usual'      => \App\Support\QuestSetup::name($k),
                            'usual_sub'  => $row['builtin'] ? (string) \App\Support\QuestSetup::sub($k) : (string) $extra?->description,
                            'on_usual'   => $row['builtin'] ? (bool) $usual['on'] : true,
                            'on'         => $here['on'] ?? ($row['builtin'] ? (bool) $usual['on'] : true),
                            'stamps'     => $row['builtin'] ? ($here['stamps'] ?? (bool) $usual['stamps']) : (bool) $extra?->is_required,
                            'title'      => $here['title'] ?? '',
                            'sub'        => $here['sub'] ?? '',
                            'changed'    => $here !== [],
                            'photo'      => \App\Support\QuestSetup::needsPhoto($k),
                            'save'       => route('admin.church-quests.update', [$church, $k]),
                        ];
                    })->values(),
                'add'      => route('admin.badges.store', $church),
                'standard' => collect(\App\Support\PassportBook::badgesFor($church))
                    ->whereNull('custom')->pluck('title')->values(),
                'stamps'   => \App\Support\PassportBook::ready()
                    ? \App\Models\ChurchStamp::where('church_id', $church->id)->count() : 0,
                'items'    => \App\Support\PassportBook::ready() ? $church->passportBadges()->get()->map(fn ($b) => [
                    'id'          => $b->id,
                    'title'       => $b->title,
                    'description' => $b->description,
                    'photo'       => $b->needs_photo,
                    'icon'        => $b->icon,
                    'required'    => $b->is_required,
                    'order'       => $b->sort_order,
                    'update'      => route('admin.badges.update', $b),
                    'delete'      => route('admin.badges.destroy', $b),
                ])->values() : [],
            ],
            'feedback' => [
                'count'   => (int) $church->approved_reviews,
                'pending' => $church->feedback()->where('status', 'Pending')->count(),
                'items'   => $reviews->map(fn ($f) => [
                    'id'      => $f->id,
                    'comment' => $f->comment,
                    'by'      => $f->user->name ?? 'Devotee',
                    'when'    => optional($f->created_at)->format('M j, Y'),
                    'status'  => $f->status,
                    'update'  => route('admin.feedback.update', $f),
                ])->values(),
            ],
        ]);
    }

    /** A pin dragged to the right spot: save only its coordinates. */
    public function move(Request $request, Church $church): \Illuminate\Http\JsonResponse
    {
        $data = $request->validate([
            'latitude'  => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
        ]);

        $church->update($data);

        return response()->json(['ok' => true, 'message' => 'Moved '.$church->name.'.']);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'church_id'    => ['nullable', 'integer', 'exists:churches,id'],
            'name'         => ['required', 'string', 'max:200'],
            'location'     => ['required', 'string', 'max:200'],
            'municipality' => ['nullable', 'string', 'max:120'],
            'address'      => ['nullable', 'string', 'max:255'],
            'contact_phone' => ['nullable', 'string', 'max:150'],
            'contact_email' => ['nullable', 'email', 'max:150'],
            'facebook_url'  => ['nullable', 'url', 'max:300'],
            'is_major'     => ['nullable', 'boolean'],
            'category'     => ['required', 'string', 'exists:church_categories,name'],
            'status'       => ['nullable', 'in:Published,Draft'],
            'description'  => ['nullable', 'string'],
            'history'      => ['nullable', 'string', 'max:10000'],
            'latitude'     => ['nullable', 'numeric', 'between:-90,90'],
            'longitude'    => ['nullable', 'numeric', 'between:-180,180'],
            'opening_time' => ['nullable', 'date_format:H:i'],
            'closing_time' => ['nullable', 'date_format:H:i'],
            'photo'        => ['nullable', 'image', 'mimes:jpeg,jpg,png,webp', 'max:4096'],
            'caption'      => ['nullable', 'string', 'max:255'],
        ], [
            'photo.image' => 'Choose an image file (JPG, PNG, or WEBP).',
            'photo.max'   => 'Keep the photo under 4 MB.',
        ]);

        $category = ChurchCategory::firstOrCreate(
            ['name' => $data['category']],
            ['created_at' => now(), 'updated_at' => now()]
        );

        $fields = [
            'category_id'  => $category->id,
            'name'         => $data['name'],
            'location'     => $data['location'],

            /* The town, and whether this is its principal church. Left blank,
               the town is read out of the address rather than being lost -
               most of them are written with it in, and a blank municipality
               means a church that no town filter can ever find. */
            'municipality' => ($data['municipality'] ?? null)
                ?: self::townIn($data['location'])
                ?: self::townIn($data['location'].' '.($data['address'] ?? ''))
                ?: trim($data['location']),
            'address'      => $data['address'] ?? null,
            'contact_phone' => $data['contact_phone'] ?? null,
            'contact_email' => $data['contact_email'] ?? null,
            'facebook_url'  => $data['facebook_url'] ?? null,
            'description'  => $data['description'] ?? null,
            'history'      => $data['history'] ?? null,
            'latitude'     => $data['latitude'] ?? null,
            'longitude'    => $data['longitude'] ?? null,
            'opening_time' => $data['opening_time'] ?? null,
            'closing_time' => $data['closing_time'] ?? null,
            'is_active'    => ($data['status'] ?? 'Published') === 'Published',
            'updated_at'   => now(),
        ];

        /* Main church of its town: used by the Visita planner and the map.
           The form no longer asks. An edit keeps what the church already had;
           a new church is the town's main one when it is a basilica,
           cathedral or shrine, or when the town has no main church yet. */
        if ($request->has('is_major')) {
            $fields['is_major'] = $request->boolean('is_major');
        } elseif (empty($data['church_id'])) {
            $fields['is_major'] = in_array($data['category'], ['Basilica', 'Cathedral', 'Shrine'], true)
                || ! Church::where('is_major', true)
                    ->whereRaw('LOWER(municipality) = ?', [mb_strtolower($fields['municipality'])])
                    ->exists();
        }

        if (! empty($data['church_id'])) {
            $church = Church::findOrFail($data['church_id']);
            $church->update($fields);
            $message = $church->name.' updated.';
        } else {
            $church = Church::create($fields + ['created_at' => now()]);
            $message = $church->name.' added.';
        }

        if ($request->hasFile('photo')) {
            try {
                $this->replacePhoto($church, $request->file('photo'), $data['caption'] ?? null);
            } catch (\RuntimeException $e) {
                return back()->with('error', $message.' But the photo could not be uploaded: '.$e->getMessage())
                    ->with('focus_church', $church->id);
            }
        }

        // The map opens on this church again instead of zooming out to Cebu City.
        return back()->with('success', $message)->with('focus_church', $church->id);
    }

    public function import(Request $request): RedirectResponse
    {
        $request->validate([
            'import_file' => ['required', 'file', 'max:10240'],
        ], [
            'import_file.required' => 'Choose a CSV or JSON file to import.',
        ]);

        $file = $request->file('import_file');
        $extension = strtolower($file->getClientOriginalExtension() ?: pathinfo($file->getClientOriginalName(), PATHINFO_EXTENSION));

        if (! in_array($extension, ['csv', 'json'], true)) {
            return back()->with('error', 'Use a CSV or JSON file for destination import.');
        }

        try {
            $rows = $this->parseImportRows($file->getRealPath(), $extension);
        } catch (\Throwable $e) {
            return back()->with('error', 'The file could not be read. Please check that it is valid CSV or JSON.');
        }

        $created = 0;
        $skipped = 0;
        $errors = [];

        foreach ($rows as $index => $row) {
            $data = $this->normalizeImportRow($row);

            if ($data['name'] === '' || $data['location'] === '' || $data['category'] === '') {
                $errors[] = 'Row '.($index + 2).': missing name, location or category.';
                $skipped++;
                continue;
            }

            if ($this->destinationExists($data['name'], $data['location'])) {
                $errors[] = 'Row '.($index + 2).': '.$data['name'].' in '.$data['location'].' already exists.';
                $skipped++;
                continue;
            }

            $category = ChurchCategory::firstOrCreate(
                ['name' => $data['category']],
                ['created_at' => now(), 'updated_at' => now()]
            );

            $church = Church::create([
                'category_id' => $category->id,
                'name' => $data['name'],
                'location' => $data['location'],
                'address' => $data['address'] ?? null,
                'description' => $data['description'] ?? null,
                'history' => $data['history'] ?? null,
                'latitude' => $data['latitude'] ?? null,
                'longitude' => $data['longitude'] ?? null,
                'opening_time' => $data['opening_time'] ?? null,
                'closing_time' => $data['closing_time'] ?? null,
                'is_active' => ($data['status'] ?? 'Published') === 'Published',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            if (! empty($data['image_url']) && filter_var($data['image_url'], FILTER_VALIDATE_URL)) {
                ChurchImage::create([
                    'church_id' => $church->id,
                    'image_url' => $data['image_url'],
                    'caption' => $data['caption'] ?? $church->name,
                    'is_primary' => true,
                    'uploaded_at' => now(),
                    'created_at' => now(),
                ]);
            }

            $created++;
        }

        $message = 'Imported '.$created.' destination'.($created === 1 ? '' : 's').'.';

        if ($skipped > 0) {
            $message .= ' '.$skipped.' row'.($skipped === 1 ? '' : 's').' skipped.';
        }

        if (! empty($errors)) {
            $response = redirect()->route('admin.destinations')->with('success', $message)->with('import_errors', $errors);

            if ($created === 0) {
                $response->with('error', $message);
            }

            return $response;
        }

        return redirect()->route('admin.destinations')->with('success', $message);
    }

    public function updatePhoto(Request $request, Church $church): RedirectResponse
    {
        $request->validate([
            'photo'   => ['required', 'image', 'mimes:jpeg,jpg,png,webp', 'max:4096'],
            'caption' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $this->replacePhoto($church, $request->file('photo'), $request->caption);
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Photo updated for '.$church->name.'.')->with('focus_church', $church->id);
    }

    public function toggle(Church $church): RedirectResponse
    {
        $church->update(['is_active' => ! $church->is_active, 'updated_at' => now()]);

        return back()->with('success', $church->name.($church->is_active ? ' published.' : ' moved to draft.'));
    }

    protected function parseImportRows(string $path, string $extension): array
    {
        if ($extension === 'json') {
            $decoded = json_decode(file_get_contents($path), true);

            if (is_array($decoded) && isset($decoded['destinations']) && is_array($decoded['destinations'])) {
                return $decoded['destinations'];
            }

            if (is_array($decoded)) {
                return $decoded;
            }

            throw new \RuntimeException('Invalid JSON import file.');
        }

        $handle = fopen($path, 'r');
        if ($handle === false) {
            throw new \RuntimeException('Could not open CSV import file.');
        }

        $header = null;
        $rows = [];

        while (($row = fgetcsv($handle)) !== false) {
            if ($row === [null] || count(array_filter($row, fn ($cell) => trim((string) $cell) !== '')) === 0) {
                continue;
            }

            if ($header === null) {
                $header = array_map(fn ($cell) => trim((string) $cell), $row);
                continue;
            }

            $data = [];
            foreach ($header as $index => $key) {
                $data[trim((string) $key)] = $row[$index] ?? '';
            }

            $rows[] = $data;
        }

        fclose($handle);

        return $rows;
    }

    protected function normalizeImportRow(array $row): array
    {
        $normalized = [];

        foreach ($row as $key => $value) {
            $lookup = strtolower(str_replace([' ', '-', '/'], '_', trim((string) $key)));
            $normalized[$lookup] = is_scalar($value) ? trim((string) $value) : (string) $value;
        }

        $aliases = [
            'church_name' => 'name',
            'destination_name' => 'name',
            'title' => 'name',
            'city' => 'location',
            'municipality' => 'location',
            'new_category' => 'category',
            'status_name' => 'status',
            'photo_url' => 'image_url',
            'image' => 'image_url',
        ];

        foreach ($aliases as $from => $to) {
            if (isset($normalized[$from])) {
                $normalized[$to] = $normalized[$from];
            }
        }

        $status = $normalized['status'] ?? 'Published';
        if ($status !== 'Published' && $status !== 'Draft') {
            $status = 'Published';
        }

        $latitude = $this->coerceImportNumber($normalized['latitude'] ?? null, -90, 90);
        $longitude = $this->coerceImportNumber($normalized['longitude'] ?? null, -180, 180);

        return [
            'name' => $normalized['name'] ?? '',
            'category' => $normalized['category'] ?? '',
            'location' => $normalized['location'] ?? '',
            'address' => $normalized['address'] ?? null,
            'latitude' => $latitude,
            'longitude' => $longitude,
            'opening_time' => $this->normalizeImportTime($normalized['opening_time'] ?? null),
            'closing_time' => $this->normalizeImportTime($normalized['closing_time'] ?? null),
            'description' => $normalized['description'] ?? null,
            'history' => $normalized['history'] ?? null,
            'status' => $status,
            'image_url' => $normalized['image_url'] ?? null,
            'caption' => $normalized['caption'] ?? null,
        ];
    }

    protected function destinationExists(string $name, string $location): bool
    {
        return Church::whereRaw('LOWER(name) = ?', [mb_strtolower(trim($name))])
            ->whereRaw('LOWER(location) = ?', [mb_strtolower(trim($location))])
            ->exists();
    }

    protected function coerceImportNumber(?string $value, float $min, float $max): ?float
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }

        $value = trim((string) $value);
        $numeric = is_numeric($value) ? (float) $value : null;

        if ($numeric === null || $numeric < $min || $numeric > $max) {
            return null;
        }

        return $numeric;
    }

    protected function normalizeImportTime(?string $value): ?string
    {
        if (blank($value)) {
            return null;
        }

        $time = trim((string) $value);
        if (preg_match('/^\d{1,2}:\d{2}$/', $time)) {
            return $time;
        }

        $parsed = strtotime($time);

        return $parsed === false ? null : date('H:i', $parsed);
    }

    /**
     * Store the primary photograph for a destination.
     *
     * Files go to public/images/churches, named after the church:
     *
     *     basilica-del-santo-nino.jpg
     *
     * public/ is committed to the repository while storage/app/public is
     * gitignored, so a teammate who clones or pulls gets the photographs rather
     * than a wall of placeholders. Naming the file after the church also means
     * Church::imagePath() can find it even if the ChurchImage row is lost.
     */
    protected function replacePhoto(Church $church, $file, ?string $caption): void
    {
        /* On the hosted app (Vercel/Render) the local disk is wiped on every
           restart, so the photo goes to Supabase Storage instead. Uploaded
           first and the old one removed only after, so a failed upload never
           leaves a church with no photo. */
        Uploads::ensureStorable();

        if (Uploads::cloud()) {
            $url = Uploads::put($file, 'churches/'.Uploads::freshName(static::photoBasename($church), $file));

            foreach ($church->images()->where('is_primary', true)->get() as $old) {
                $this->deleteImageFile($old->image_url);
                $old->delete();
            }

            ChurchImage::create([
                'church_id'   => $church->id,
                'image_url'   => $url,
                'caption'     => $caption ?: $church->name,
                'is_primary'  => true,
                'uploaded_at' => now(),
                'created_at'  => now(),
            ]);

            return;
        }

        $dir = public_path('images/churches');

        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        // Remove whatever this church had before, in either location.
        foreach ($church->images()->where('is_primary', true)->get() as $old) {
            $this->deleteImageFile($old->image_url);
            $old->delete();
        }

        $slug = static::photoBasename($church);

        /* The extension comes from the file's actual content (its MIME type),
           not from its name. A browser-supplied name is whatever the uploader
           typed; the 'image|mimes' rule has already checked the content. */
        $ext = match ($file->guessExtension()) {
            'png'         => 'png',
            'webp'        => 'webp',
            'jpg', 'jpeg' => 'jpg',
            default       => 'jpg',
        };

        // One church, one photo file: a repeatedly edited destination should not
        // leave a trail of orphans behind it.
        foreach (['jpg', 'jpeg', 'png', 'webp'] as $stale) {
            $path = "{$dir}/{$slug}.{$stale}";

            if (! file_exists($path) || $path === "{$dir}/{$slug}.{$ext}") {
                continue;
            }

            if (! @unlink($path)) {
                \Illuminate\Support\Facades\Log::warning("Could not remove old photo: {$path}");
            }
        }

        $file->move($dir, "{$slug}.{$ext}");

        ChurchImage::create([
            'church_id'   => $church->id,
            'image_url'   => "images/churches/{$slug}.{$ext}",
            'caption'     => $caption ?: $church->name,
            'is_primary'  => true,
            'uploaded_at' => now(),
            'created_at'  => now(),
        ]);
    }
        /**
     * The file name (without extension) for a church's photo.
     *
     * Normally just the slug, as before. If another destination has a name
     * that slugs the same ("San Roque Chapel" in two towns), the id is added:
     * otherwise uploading a photo for one deleted the other's - the cleanup
     * loop removes every {slug}.* it finds.
     */
    public static function photoBasename(Church $church): string
    {
        $slug = \Illuminate\Support\Str::slug($church->name);

        $shared = Church::where('id', '!=', $church->id)
            ->get(['id', 'name'])
            ->contains(fn (Church $other) => \Illuminate\Support\Str::slug($other->name) === $slug);

        return $shared ? "{$slug}-{$church->id}" : $slug;
    }

    /** Remove a destination and everything attached to it. */
    public function destroy(Church $church): RedirectResponse
    {
        $name = $church->name;

        foreach ($church->images as $image) {
            $this->deleteImageFile($image->image_url);
        }

        // church_images, itinerary_stops, visit_history, feedback and
        // favorites all cascade in the schema.
        $church->delete();

        return redirect()
            ->route('admin.destinations')
            ->with('success', $name.' deleted.');
    }

    /**
     * Remove an uploaded file from disk.
     *
     * Seeded .svg artwork ships with the repository and is shared, so it is
     * never deleted: only files this admin panel wrote.
     */
    protected function deleteImageFile(?string $url): void
    {
        if (Uploads::owns($url)) {
            Uploads::delete($url);
            return;
        }

        if (! $url || str_starts_with($url, 'http') || str_ends_with($url, '.svg')) {
            return;
        }

        if (str_starts_with($url, 'storage/')) {
            \Illuminate\Support\Facades\Storage::disk('public')->delete(str_replace('storage/', '', $url));
            return;
        }

        $path = public_path($url);

        if (file_exists($path)) {
            unlink($path);
        }
    }
}
