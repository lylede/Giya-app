<?php

namespace App\Console\Commands;

use App\Models\CardStamp;
use App\Models\Itinerary;
use App\Models\User;
use App\Support\StampLedger;
use Illuminate\Console\Command;

/**
 * Why a finished trip did or did not give its 2 card stamps. Brings the
 * pilgrim's card up to date first, then lists their finished trips.
 *
 *   php artisan giya:trip-stamps pilgrim@example.com
 */
class TripStamps extends Command
{
    protected $signature = 'giya:trip-stamps {email : The pilgrim\'s email}';

    protected $description = 'Check a pilgrim\'s finished trips for their 2 card stamps';

    public function handle(): int
    {
        $user = User::where('email', $this->argument('email'))->first();
        if (! $user) {
            $this->error('No account with that email.');

            return self::FAILURE;
        }

        StampLedger::sync($user);
        $this->line('Account: '.$user->name.' (#'.$user->id.')');
        $this->line('Trip stamps this week: '.(StampLedger::tripPairThisWeek($user->id) ? 'given' : 'not yet'));
        $this->line('Card stamps kept: '.CardStamp::kept()->where('user_id', $user->id)->count());

        /* Every trip on the account, so a trip that is not "Completed" (still
           Active, or deleted with End Pilgrimage) shows up with the reason. */
        $all = Itinerary::withTrashed()->where('user_id', $user->id)->latest('updated_at')->limit(15)->get();
        $this->newLine();
        $this->line('All trips (newest first):');
        foreach ($all as $t) {
            $stops = $t->stops()->count();
            $done = $t->stops()->where('is_visited', true)->count();
            $this->line(sprintf('  #%d %s: %s, %d of %d visited%s, updated %s',
                $t->id, $t->name, $t->status, $done, $stops, $t->trashed() ? ', DELETED' : '', $t->updated_at?->toDayDateTimeString()));
        }
        if ($all->isEmpty()) {
            $this->line('  none: check that this is the account you planned the trip with.');
        }

        $trips = Itinerary::where('user_id', $user->id)->where('status', 'Completed')->latest('updated_at')->limit(10)->get();
        if ($trips->isEmpty()) {
            $this->newLine();
            $this->line('No finished trips (status Completed), so no trip stamps to give.');
        }

        foreach ($trips as $trip) {
            $s = StampLedger::tripStatus($trip);
            $stamps = CardStamp::kept()->where('source', 'trip')->where('source_id', $trip->id)->count();
            $this->newLine();
            $this->info($trip->name.' (#'.$trip->id.', '.$trip->type.')');
            $this->line('  churches: '.$s['churches'].' (needs '.StampLedger::TRIP_MIN_CHURCHES.'), finished: '.($s['at']?->toDayDateTimeString() ?? 'no'));
            foreach ($s['missing'] as $church => $left) {
                $this->line('  missing at '.$church.': '.implode(', ', $left));
            }
            $this->line('  stamps: '.$stamps.($stamps ? '' : ($s['qualifies'] ? ' (qualifies; only one trip pair a week, for a trip finished this week)' : ' (does not qualify)')));
        }

        return self::SUCCESS;
    }
}
