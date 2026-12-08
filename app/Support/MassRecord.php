<?php

namespace App\Support;

use App\Models\CardStamp;
use App\Models\MassCheckIn;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

/**
 * The record of Mass check-ins for Faith Quests > Mass photos: a summary for
 * a period (and one church, or all), and every check-in with what became of
 * it. Nothing here is ever deleted on its own.
 *
 * Stamps come from card_stamps (they go back before the two-step check-in);
 * check-ins and "left early" from mass_checkins.
 */
final class MassRecord
{
    public const RANGES = ['7' => 'Last 7 days', '30' => 'Last 30 days', 'year' => 'This year', 'all' => 'All time'];

    public static function from(string $range): ?Carbon
    {
        return match ($range) {
            '7'    => now()->subDays(7)->startOfDay(),
            'year' => now()->startOfYear(),
            'all'  => null,
            default => now()->subDays(30)->startOfDay(),
        };
    }

    /** @return array<string, mixed> */
    public static function summary(string $range, ?int $churchId): array
    {
        $from = self::from($range);
        $stamps = CardStamp::where('source', 'mass')
            ->when($from, fn ($q) => $q->where('earned_at', '>=', $from))
            ->when($churchId, fn ($q, $id) => $q->where('church_id', $id))
            ->with('church:id,name')->get(['id', 'user_id', 'church_id', 'earned_at', 'revoked_at']);
        $kept = $stamps->whereNull('revoked_at');

        $checkins = Schema::hasTable('mass_checkins')
            ? MassCheckIn::when($from, fn ($q) => $q->where('checked_in_at', '>=', $from))
                ->when($churchId, fn ($q, $id) => $q->where('church_id', $id))->get()
            : collect();
        $states = $checkins->map->state();

        $tz = config('app.timezone');
        $days = collect(range(0, 6))->mapWithKeys(fn ($d) => [$d => 0])->all();
        foreach ($kept as $s) {
            $days[$s->earned_at->timezone($tz)->dayOfWeek]++;
        }

        return [
            'checkins'  => $checkins->count(),
            'collected' => $kept->count(),
            'left'      => $states->filter(fn ($s) => $s === 'missed')->count(),
            'now'       => $states->filter(fn ($s) => in_array($s, ['waiting', 'collect'], true))->count(),
            'removed'   => $stamps->whereNotNull('revoked_at')->count(),
            'pilgrims'  => $kept->pluck('user_id')->unique()->count(),
            'churches'  => $kept->groupBy('church_id')->map(fn ($g) => ['name' => $g->first()->church->name ?? 'A church', 'n' => $g->count()])
                ->sortByDesc('n')->take(5)->values()->all(),
            'days'      => $days,   // 0 = Sunday
        ];
    }

    /** Every check-in, newest first, with what became of it. */
    public static function checkins(string $range, ?int $churchId)
    {
        $from = self::from($range);

        return MassCheckIn::with('church:id,name', 'user:id,name,email')
            ->when($from, fn ($q) => $q->where('checked_in_at', '>=', $from))
            ->when($churchId, fn ($q, $id) => $q->where('church_id', $id))
            ->latest('checked_in_at');
    }

    /** Collected, Stamp removed, Left early, At Mass, Ready to collect. */
    public static function status(MassCheckIn $c, ?CardStamp $stamp = null): array
    {
        if ($c->collected_at) {
            return $stamp?->revoked_at ? ['Stamp removed', 'badge-suspended'] : ['Collected', 'badge-green'];
        }

        return match ($c->state()) {
            'waiting' => ['At Mass', 'badge-gold'],
            'collect' => ['Ready to collect', 'badge-gold'],
            default   => ['Left early', 'badge-brown'],
        };
    }
}
