<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A quest on every church's passport page, set by an admin. */
class PassportQuest extends Model
{
    protected $table = 'passport_quests';

    protected $fillable = ['title', 'description', 'needs_photo', 'is_required', 'is_active', 'sort_order'];

    protected function casts(): array
    {
        return ['needs_photo' => 'boolean', 'is_required' => 'boolean', 'is_active' => 'boolean', 'sort_order' => 'integer'];
    }

    public function key(): string
    {
        return 'g'.$this->id;
    }
}
