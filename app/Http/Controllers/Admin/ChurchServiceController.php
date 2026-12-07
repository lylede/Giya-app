<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Church;
use App\Models\ChurchService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * A church's sacraments and services with their fees (Admin > Destinations >
 * a church > Services). After saving, the panel reopens on the same tab.
 */
class ChurchServiceController extends Controller
{
    private function rules(): array
    {
        return [
            'kind'         => ['required', Rule::in(array_keys(ChurchService::KINDS))],
            'name'         => ['nullable', 'string', 'max:120', 'required_if:kind,other'],
            'price_min'    => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'price_max'    => ['nullable', 'numeric', 'min:0', 'max:9999999', 'gte:price_min'],
            'price_note'   => ['nullable', 'string', 'max:120'],
            'schedule'     => ['nullable', 'string', 'max:160'],
            'requirements' => ['nullable', 'string', 'max:2000'],
            'how_to'       => ['nullable', 'string', 'max:300'],
            'sort_order'   => ['nullable', 'integer', 'min:0', 'max:999'],
        ];
    }

    private function messages(): array
    {
        return [
            'name.required_if' => 'Name the service.',
            'price_max.gte'    => 'The highest price cannot be below the lowest.',
        ];
    }

    public function store(Request $request, Church $church): RedirectResponse
    {
        $data = $request->validate($this->rules(), $this->messages());
        $service = $church->services()->create($this->clean($data, $request) + [
            'sort_order' => $data['sort_order'] ?? $church->services()->count(),
        ]);

        return $this->back($church, 'Added '.$service->title().' to '.$church->name.'.');
    }

    public function update(Request $request, ChurchService $service): RedirectResponse
    {
        $data = $request->validate($this->rules(), $this->messages());
        $service->update($this->clean($data, $request) + ['sort_order' => $data['sort_order'] ?? $service->sort_order]);

        return $this->back($service->church, 'Saved '.$service->title().'.');
    }

    public function destroy(ChurchService $service): RedirectResponse
    {
        $church = $service->church;
        $title = $service->title();
        $service->delete();

        return $this->back($church, 'Removed '.$title.'.');
    }

    /**
     * Add the usual services (baptism, confirmation, wedding, funeral) that
     * the church does not list yet, with no price: the page says to ask the
     * parish office until a fee is filled in. Or copy another church's list.
     */
    public function fill(Request $request, Church $church): RedirectResponse
    {
        $from = $request->integer('from');
        $have = $church->services()->pluck('kind')->all();
        $added = 0;

        if ($from) {
            $source = Church::findOrFail($from);
            foreach ($source->services()->get() as $s) {
                if ($s->kind !== 'other' && in_array($s->kind, $have, true)) {
                    continue;
                }
                $church->services()->create($s->only(['kind', 'name', 'price_min', 'price_max', 'price_note', 'schedule', 'requirements', 'how_to', 'is_active', 'sort_order']));
                $added++;
            }

            return $this->back($church, 'Copied '.$added.' '.\Illuminate\Support\Str::plural('service', $added).' from '.$source->name.'. Check the prices and times for this parish.');
        }

        foreach (ChurchService::TYPICAL as $i => $kind) {
            if (! in_array($kind, $have, true)) {
                $church->services()->create(['kind' => $kind, 'sort_order' => $i, 'is_active' => true]);
                $added++;
            }
        }

        return $this->back($church, 'Added '.$added.' usual '.\Illuminate\Support\Str::plural('service', $added).'. Fill in their fees and requirements.');
    }

    private function clean(array $data, Request $request): array
    {
        return [
            'kind'         => $data['kind'],
            'name'         => trim((string) ($data['name'] ?? '')) ?: null,
            'price_min'    => $data['price_min'] ?? null,
            'price_max'    => $data['price_max'] ?? null,
            'price_note'   => trim((string) ($data['price_note'] ?? '')) ?: null,
            'schedule'     => trim((string) ($data['schedule'] ?? '')) ?: null,
            'requirements' => trim((string) ($data['requirements'] ?? '')) ?: null,
            'how_to'       => trim((string) ($data['how_to'] ?? '')) ?: null,
            'is_active'    => $request->boolean('is_active', true),
        ];
    }

    private function back(?Church $church, string $message): RedirectResponse
    {
        $previous = url()->previous();
        $base = str_starts_with($previous, route('admin.destinations')) ? $previous : route('admin.destinations');
        parse_str((string) parse_url($base, PHP_URL_QUERY), $query);
        $query = array_merge($query, ['focus' => $church?->id, 'panel' => 'services']);

        return redirect(strtok($base, '?').'?'.http_build_query(array_filter($query, fn ($v) => $v !== null && $v !== '')))
            ->with('success', $message);
    }
}
