<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OfflineAiPackTest extends TestCase
{
    use RefreshDatabase;

    public function test_signed_in_devotee_gets_the_offline_pack_with_faqs(): void
    {
        $user = User::create([
            'name' => 'Giya Devotee', 'email' => 'devotee@example.com', 'password_hash' => bcrypt('secret'),
            'role' => 'devotee', 'status' => 'Active', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($user)
            ->getJson(route('chatbot.offline'))
            ->assertOk()
            ->assertJsonStructure(['version', 'churches', 'faqs' => [['k', 'a']]]);
    }

    public function test_offline_pack_needs_sign_in(): void
    {
        $this->getJson('/chatbot/offline-pack')->assertUnauthorized();
    }
}
