<?php

namespace Tests\Feature;

use App\Models\DeletedAccountUsage;
use App\Models\Itinerary;
use App\Models\ItineraryType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Deleting your account and signing up again does not give back the free itineraries. */
class DeletedAccountFreeLimitTest extends TestCase
{
    use RefreshDatabase;

    private function signUp(string $email): User
    {
        return User::create(['name' => 'D', 'email' => $email, 'password_hash' => Hash::make('secret123'),
            'role' => 'user', 'status' => 'Active', 'email_verified_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
    }

    private function trips(User $u, int $n): void
    {
        $type = ItineraryType::firstOrCreate(['name' => 'Custom'], ['is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        for ($i = 0; $i < $n; $i++) {
            Itinerary::create(['user_id' => $u->id, 'itinerary_type_id' => $type->id, 'name' => "T$i",
                'status' => 'Upcoming', 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function test_the_same_email_keeps_what_it_used(): void
    {
        $u = $this->signUp('Again@Example.com');
        $this->trips($u, 2);

        $this->actingAs($u)->delete(route('profile.destroy'), ['password' => 'secret123']);
        $this->assertNull(User::find($u->id));
        // Only a hash is kept, never the email.
        $this->assertDatabaseMissing('deleted_account_usage', ['email_hash' => 'again@example.com']);

        $again = $this->signUp('again@example.com');
        $this->assertSame(2, Itinerary::countingAgainstFreeLimit($again->id));
        $this->assertFalse(Itinerary::atFreeLimit($again));

        $this->trips($again, 1);
        $this->assertTrue(Itinerary::atFreeLimit($again->fresh()));
    }

    public function test_a_different_email_starts_fresh(): void
    {
        DeletedAccountUsage::remember('old@example.com', 3);

        $this->assertSame(0, Itinerary::countingAgainstFreeLimit($this->signUp('new@example.com')->id));
    }

    public function test_deleting_again_does_not_lower_the_count(): void
    {
        DeletedAccountUsage::remember('x@example.com', 3);
        DeletedAccountUsage::remember('x@example.com', 1);

        $this->assertSame(3, DeletedAccountUsage::usedBy('x@example.com'));
    }

    public function test_the_delete_dialog_tells_a_free_user_the_used_itineraries_stay_counted(): void
    {
        $u = $this->signUp('warn@example.com');

        $this->actingAs($u)->get(route('profile', ['tab' => 'preferences']))->assertOk()
            ->assertSee(__('giya.profile.delete_free_kept'));
    }
}
