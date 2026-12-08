<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Church;
use App\Models\ChurchBadge;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Quests only one church has (Admin > Destinations > a church > Quests),
 * shown after the usual ones on a trip (QuestSetup, key b<id>). One marked
 * "Counts for a trip's stamps" must be done there for the trip's stamps.
 * After saving, the panel reopens on the same tab.
 */
class ChurchBadgeController extends Controller
{
    private function rules(): array
    {
        return [
            'title'       => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'needs_photo' => ['nullable', 'boolean'],
            'icon'        => ['nullable', 'string', 'in:'.implode(',', \App\Support\QuestArt::keys())],
            'is_required' => ['nullable', 'boolean'],
            'sort_order'  => ['nullable', 'integer', 'min:0', 'max:999'],
        ];
    }

    public function store(Request $request, Church $church): RedirectResponse
    {
        $badge = new ChurchBadge(['church_id' => $church->id]);
        $this->fill($badge, $request->validate($this->rules()), $request)->save();

        return $this->back($church, 'Added the quest "'.$badge->title.'" to '.$church->name.'.');
    }

    public function update(Request $request, ChurchBadge $badge): RedirectResponse
    {
        $this->fill($badge, $request->validate($this->rules()), $request)->save();

        return $this->back($badge->church, 'Saved "'.$badge->title.'".');
    }

    public function destroy(ChurchBadge $badge): RedirectResponse
    {
        $church = $badge->church;
        \App\Models\PassportBadge::where('church_id', $badge->church_id)->where('badge', $badge->key())->delete();
        $badge->delete();

        return $this->back($church, 'Removed the quest "'.$badge->title.'".');
    }

    private function fill(ChurchBadge $badge, array $data, Request $request): ChurchBadge
    {
        $badge->title = $data['title'];
        $badge->description = $data['description'] ?? null;
        $badge->needs_photo = $request->boolean('needs_photo');
        $badge->icon = ($data['icon'] ?? null) ?: null;
        $badge->is_required = $request->boolean('is_required');
        $badge->sort_order = (int) ($data['sort_order'] ?? $badge->sort_order ?? 0);

        return $badge;
    }

    private function back(?Church $church, string $message): RedirectResponse
    {
        $previous = url()->previous();
        $base = str_starts_with($previous, route('admin.destinations')) ? $previous : route('admin.destinations');
        parse_str((string) parse_url($base, PHP_URL_QUERY), $query);
        $query = array_merge($query, ['focus' => $church?->id, 'panel' => 'passport']);

        return redirect(strtok($base, '?').'?'.http_build_query(array_filter($query, fn ($v) => $v !== null && $v !== '')))
            ->with('success', $message);
    }
}
