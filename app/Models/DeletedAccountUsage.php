<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * How many free itineraries a deleted account had used, found again by a
 * keyed hash of its email. The email itself is not stored.
 */
class DeletedAccountUsage extends Model
{
    protected $table = 'deleted_account_usage';

    public $timestamps = false;

    protected $fillable = ['email_hash', 'itineraries_used', 'deleted_at'];

    public static function hash(string $email): string
    {
        return hash_hmac('sha256', mb_strtolower(trim($email)), (string) config('app.key'));
    }

    /** Keep the most this email has ever used. */
    public static function remember(string $email, int $used): void
    {
        if ($used <= 0) {
            return;
        }

        $row = static::firstOrNew(['email_hash' => static::hash($email)]);
        $row->itineraries_used = max((int) $row->itineraries_used, $used);
        $row->deleted_at = now();
        $row->save();
    }

    public static function usedBy(string $email): int
    {
        return (int) static::where('email_hash', static::hash($email))->value('itineraries_used');
    }
}
