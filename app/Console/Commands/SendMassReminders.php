<?php

namespace App\Console\Commands;

use App\Support\MassReminders;
use Illuminate\Console\Command;

class SendMassReminders extends Command
{
    protected $signature = 'giya:mass-reminders';

    protected $description = 'Remind pilgrims an hour before a Mass they asked to be reminded of';

    public function handle(): int
    {
        $this->info(MassReminders::deliverAll().' reminder(s) sent.');
        $this->info(\App\Support\Notifier::massCollect().' "collect your Mass stamp" note(s) sent.');

        return self::SUCCESS;
    }
}
