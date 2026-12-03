<?php

namespace App\Console\Commands;

use App\Support\EventPushReminders;
use Illuminate\Console\Command;

class SendEventReminders extends Command
{
    protected $signature = 'giya:event-reminders';

    protected $description = 'Push upcoming fiestas and events (6 PM the day before and 6 AM on the day, Cebu time)';

    public function handle(): int
    {
        $this->info(EventPushReminders::deliverDue().' reminder(s) sent.');

        return self::SUCCESS;
    }
}
