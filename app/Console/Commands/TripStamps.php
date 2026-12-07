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
        $this->line('Trip stamps this week: '.(StampLedger::tripPairThisWeek($user->id) ? 'given' : 'not yet'));

        $trips = Itinerary::where('user_id', $user->id)->where('status', 'Completed')->latest('updated_at')->limit(10)->get();
        if ($trips->isEmpty()) {
            $this->line('No finished trips.');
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
