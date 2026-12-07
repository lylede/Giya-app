<?php

namespace App\Console\Commands;

use App\Support\MassReminders;
use Illuminate\Console\Command;

class SendMassReminders extends Command
{
    protected $signature = 'giya:mass-reminders';

    protected $description = 'Saturday evening: remind pilgrims of Sunday Mass at their parish';

    public function handle(): int
    {
        $this->info(MassReminders::deliverAll().' reminder(s) sent.');

        return self::SUCCESS;
    }
}
