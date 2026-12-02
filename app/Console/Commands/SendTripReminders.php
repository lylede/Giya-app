<?php

namespace App\Console\Commands;

use App\Support\TripReminders;
use Illuminate\Console\Command;

class SendTripReminders extends Command
{
    protected $signature = 'giya:trip-reminders';

    protected $description = 'Push reminders for itineraries planned for a later date (6 PM before, 5 AM and 6 AM on the day, Cebu time)';

    public function handle(): int
    {
        $this->info(TripReminders::deliverDue().' reminder(s) sent.');

        return self::SUCCESS;
    }
}
