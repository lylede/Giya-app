<?php

namespace Tests\Feature;

use App\Models\Church;
use App\Models\ChurchCategory;
use App\Models\Feedback;
use App\Models\User;
use App\Models\VisitHistory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChurchReviewsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_church_page_shows_only_approved_reviews(): void
    {
        $church = $this->createChurch();
        $approvedReviewer = $this->createUser('Approved Reviewer');
        $pendingReviewer = $this->createUser('Pending Reviewer');
        $flaggedReviewer = $this->createUser('Flagged Reviewer');

        Feedback::create([
            'user_id' => $approvedReviewer->id,
            'church_id' => $church->id,
            'comment' => 'A peaceful place to visit.',
            'status' => 'Approved',
            'created_at' => '2026-08-20 10:00:00',
        ]);
        Feedback::create([
            'user_id' => $pendingReviewer->id,
            'church_id' => $church->id,
            'comment' => 'This review is still pending.',
            'status' => 'Pending',
            'created_at' => '2026-08-21 10:00:00',
        ]);
        Feedback::create([
            'user_id' => $flaggedReviewer->id,
            'church_id' => $church->id,
            'comment' => 'This review was flagged.',
            'status' => 'Flagged',
            'created_at' => '2026-08-22 10:00:00',
        ]);

        $response = $this->actingAs($this->createUser('Visitor'))
                         ->get(route('churches.show', $church));

        $response->assertOk()
            ->assertSee('Approved Reviewer')
            ->assertSee('A peaceful place to visit.')
            ->assertSee('August 20, 2026')
            ->assertDontSee('Pending Reviewer')
            ->assertDontSee('This review is still pending.')
            ->assertDontSee('Flagged Reviewer')
            ->assertDontSee('This review was flagged.');
    }

    public function test_the_church_page_shows_an_empty_state_without_approved_reviews(): void
    {
        $church = $this->createChurch();
        $reviewer = $this->createUser('Unpublished Reviewer');

        Feedback::create([
            'user_id' => $reviewer->id,
            'church_id' => $church->id,
            'comment' => 'Waiting for moderation.',
            'status' => 'Pending',
        ]);

        $response = $this->actingAs($this->createUser('Visitor'))
                         ->get(route('churches.show', $church));

        $response->assertOk()
            ->assertSee('No comments yet')
            ->assertDontSee('Unpublished Reviewer')
            ->assertDontSee('Waiting for moderation.');
    }

    public function test_inactive_churches_do_not_show_public_reviews(): void
    {
        $church = $this->createChurch(false);

        $this->actingAs($this->createUser('Visitor'))
             ->get(route('churches.show', $church))->assertNotFound();
    }

    public function test_the_church_page_has_no_star_rating(): void
    {
        $html = $this->actingAs($this->createUser('Visitor'))
                     ->get(route('churches.show', $this->createChurch()))->assertOk()->getContent();

        $this->assertStringNotContainsString('No ratings yet', $html);
        $this->assertStringNotContainsString('church-rating', $html);
        $this->assertStringNotContainsString('bi-star-fill', $html);
    }

    public function test_an_empty_comment_is_refused(): void
    {
        $church = $this->createChurch();
        $pilgrim = $this->createUser('Quiet Pilgrim');
        $pilgrim->forceFill(['email_verified_at' => now()])->save();
        $visit = VisitHistory::create([
            'user_id' => $pilgrim->id, 'church_id' => $church->id,
            'visited_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($pilgrim)->post(route('profile.review'), ['visit_id' => $visit->id, 'comment' => ''])
             ->assertSessionHasErrors('comment');
        $this->assertSame(0, Feedback::count());
    }

    public function test_comments_are_written_from_visit_history_with_a_photo(): void
    {
        $church = $this->createChurch();
        $pilgrim = $this->createUser('Visiting Pilgrim');
        $pilgrim->forceFill(['email_verified_at' => now()])->save();
        $visit = VisitHistory::create([
            'user_id' => $pilgrim->id, 'church_id' => $church->id,
            'visited_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        // The church page has no comment box, only the way to Visit History.
        $this->actingAs($pilgrim)->get(route('churches.show', $church))->assertOk()
            ->assertDontSee('name="visit_id"', false)
            ->assertSee(__('giya.church.comment_from_history'));

        $this->actingAs($pilgrim)->get(route('profile', ['tab' => 'visits']))->assertOk()
            ->assertSee(__('giya.profile.add_photo'));

        $this->actingAs($pilgrim)->from(route('profile', ['tab' => 'visits']))
            ->post(route('profile.review'), ['visit_id' => $visit->id, 'comment' => 'The choir at dawn was lovely.',
                'photo' => \Illuminate\Http\UploadedFile::fake()->image('choir.jpg', 800, 600)])
            ->assertRedirect(route('profile', ['tab' => 'visits']));

        $fb = Feedback::sole();
        $this->assertSame('Pending', $fb->status);
        $this->assertNotNull($fb->photo_url);

        // Approved: shown on the church page with its photo.
        $fb->update(['status' => 'Approved']);
        $this->actingAs($pilgrim)->get(route('churches.show', $church))
            ->assertSee('The choir at dawn was lovely.')->assertSee('church-review-photo', false);

        // Editing keeps the photo unless it is removed.
        $this->actingAs($pilgrim)->post(route('profile.review'), ['visit_id' => $visit->id, 'comment' => 'Edited.']);
        $this->assertNotNull($fb->fresh()->photo_url);
        $this->actingAs($pilgrim)->post(route('profile.review'), ['visit_id' => $visit->id, 'comment' => 'Edited.', 'remove_photo' => '1']);
        $this->assertNull($fb->fresh()->photo_url);
    }

    private function createChurch(bool $isActive = true): Church
    {
        $category = ChurchCategory::create(['name' => 'Church']);

        return Church::create([
            'category_id' => $category->id,
            'name' => 'Test Church',
            'location' => 'Test Location',
            'is_active' => $isActive,
        ]);
    }

    private function createUser(string $name): User
    {
        return User::create([
            'name' => $name,
            'email' => strtolower(str_replace(' ', '.', $name)).'@example.com',
            'password_hash' => 'hashed-password',
        ]);
    }
}
