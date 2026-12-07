<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** "Remind me" on one Mass: a note an hour before, weekly for a weekly Mass. */
class MassReminder extends Model
{
    protected $table = 'mass_reminders';

    public $timestamps = false;

    protected $fillable = ['user_id', 'schedule_id', 'weekday', 'created_at'];

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(Schedule::class);
    }
}
