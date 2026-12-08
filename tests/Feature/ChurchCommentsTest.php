<?php

namespace Tests\Feature;

use App\Models\Church;
use App\Models\ChurchCategory;
use App\Models\Feedback;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Comments on a church page, as on Facebook: write, post, shown at once. */
class ChurchCommentsTest extends TestCase
{
    use RefreshDatabase;

    private function person(string $email, string $role = 'devotee'): User
    {
        return User::create(['name' => 'Juan dela Cruz', 'email' => $email, 'password_hash' => bcrypt('secret'),
            'role' => $role, 'status' => 'Active', 'email_verified_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
    }

    private function church(): Church
    {
        $cat = ChurchCategory::create(['name' => 'Church']);

        return Church::create(['name' => 'Santo Niño', 'category_id' => $cat->id, 'location' => 'Cebu', 'latitude' => 10.29, 'longitude' => 123.9,
            'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_a_comment_shows_at_once_and_the_writer_can_delete_it(): void
    {
        $church = $this->church();
        $me = $this->person('me@example.com');
        $other = $this->person('other@example.com');

        $this->actingAs($me)->get(route('churches.show', $church))->assertOk()
            ->assertSee(__('giya.comments.placeholder'))->assertSee(__('giya.comments.first'));

        // Posted from the box: the page gets the new comment back to show.
        $res = $this->actingAs($me)->postJson(route('churches.comments.store', $church), ['comment' => "Peaceful morning.\nBring water."])
            ->assertOk()->assertJsonPath('count', 1);
        $this->assertStringContainsString('Peaceful morning.<br />', $res->json('html'));
        $this->assertSame('Approved', Feedback::sole()->status);

        $this->get(route('churches.show', $church))->assertSee('Peaceful morning.')->assertSee(__('giya.comments.delete'));
        $this->actingAs($other)->get(route('churches.show', $church))->assertSee('Peaceful morning.')->assertDontSee('cm-delete', false);

        // Only the writer deletes it.
        $comment = Feedback::sole();
        $this->actingAs($other)->delete(route('churches.comments.destroy', $comment))->assertForbidden();
        $this->actingAs($me)->deleteJson(route('churches.comments.destroy', $comment))->assertOk()->assertJsonPath('count', 0);
        $this->assertSame(0, Feedback::count());
    }

    public function test_a_hidden_comment_leaves_the_page_and_guests_cannot_post(): void
    {
        $church = $this->church();
        $me = $this->person('me@example.com');
        $this->actingAs($me)->post(route('churches.comments.store', $church), ['comment' => 'Not nice words here'])
            ->assertRedirect(route('churches.show', $church).'#church-reviews');
        $this->actingAs($me)->post(route('churches.comments.store', $church), ['comment' => 'x'])->assertSessionHasErrors('comment');

        Feedback::sole()->update(['status' => 'Flagged']);   // the admin hides it
        $this->actingAs($me)->get(route('churches.show', $church))->assertDontSee('Not nice words here');

        auth()->logout();
        $this->get(route('churches.show', $church))->assertRedirect(route('login'));   // church pages need an account
        $this->post(route('churches.comments.store', $church), ['comment' => 'Guest words'])->assertRedirect(route('login'));
    }
}
