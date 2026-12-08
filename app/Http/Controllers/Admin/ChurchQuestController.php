<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Church;
use App\Support\QuestSetup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * One church's changes to the quests every church has (Admin > Destinations
 * > a church > Quests): show or hide it here, its name and what to do, and
 * (for the built-in ones) whether it counts for a trip's stamps. Only what
 * differs from the usual is kept, so later changes for every church still
 * reach this one. Quests only this church has: ChurchBadgeController.
 */
class ChurchQuestController extends Controller
{
    public function update(Request $request, Church $church, string $key): RedirectResponse
    {
        $builtIn = in_array($key, QuestSetup::BUILT_IN, true);
        abort_unless($builtIn || QuestSetup::extra($key), 404);

        if ($request->boolean('usual')) {
            QuestSetup::saveHere($church, $key, []);

            return $this->back($church, 'Back to the usual "'.QuestSetup::name($key).'" at '.$church->name.'.');
        }

        $data = $request->validate([
            'title' => ['nullable', 'string', 'max:80'],
            'sub'   => ['nullable', 'string', 'max:200'],
        ]);
        $on = $request->boolean('on');

        // Pilgrims need at least one quest here to mark the church visited.
        $others = collect(QuestSetup::builtIn($church))->except($key)->where('on', true)
            ->reject(fn ($q, $k) => $k === 'highlight' && ! $church->highlights()->exists())->count()
            + QuestSetup::extras($church)->reject(fn ($q) => $q->key() === $key)->count();
        if (! $on && $others === 0) {
            return $this->back($church, null, 'Keep at least one quest at '.$church->name.': pilgrims need one to mark it visited.');
        }

        // Keep only what differs from every church's setup.
        $usual = $builtIn ? QuestSetup::builtIn()[$key] : ['on' => true, 'stamps' => null, 'title' => null, 'sub' => null];
        $stamps = $builtIn ? ($on && $request->boolean('stamps')) : null;
        $title = trim((string) ($data['title'] ?? ''));
        $sub = trim((string) ($data['sub'] ?? ''));

        QuestSetup::saveHere($church, $key, [
            'on'     => $on !== (bool) $usual['on'] ? $on : null,
            'stamps' => $builtIn && $stamps !== (bool) $usual['stamps'] ? $stamps : null,
            'title'  => $title !== '' && $title !== ($usual['title'] ?? '') ? $title : null,
            'sub'    => $sub !== '' && $sub !== ($usual['sub'] ?? '') ? $sub : null,
        ]);

        return $this->back($church, 'Saved "'.QuestSetup::name($key, $church->fresh()).'" at '.$church->name.'.');
    }

    private function back(Church $church, ?string $message, ?string $error = null): RedirectResponse
    {
        $previous = url()->previous();
        $base = str_starts_with($previous, route('admin.destinations')) ? $previous : route('admin.destinations');
        parse_str((string) parse_url($base, PHP_URL_QUERY), $query);
        $query = array_merge($query, ['focus' => $church->id, 'panel' => 'passport']);
        $to = redirect(strtok($base, '?').'?'.http_build_query(array_filter($query, fn ($v) => $v !== null && $v !== '')));

        return $error ? $to->with('error', $error) : $to->with('success', $message);
    }
}
