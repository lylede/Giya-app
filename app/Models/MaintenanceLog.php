<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One stretch of maintenance mode, from turning it on to turning it off. */
class MaintenanceLog extends Model
{
    protected $table = 'maintenance_history';

    public $timestamps = false;

    protected $fillable = ['started_at', 'ended_at', 'started_by', 'ended_by', 'message', 'back_by'];

    protected $casts = ['started_at' => 'datetime', 'ended_at' => 'datetime', 'back_by' => 'datetime'];

    /** The run that is still going, if any. */
    public static function open(): ?self
    {
        return static::whereNull('ended_at')->latest('started_at')->first();
    }
}
