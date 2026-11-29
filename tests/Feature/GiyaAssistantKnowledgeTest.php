<?php

namespace Tests\Feature;

use App\Models\Church;
use App\Models\ChurchCategory;
use App\Models\Schedule;
use App\Models\User;
use App\Services\GiyaAssistant;
use Database\Seeders\ChurchHistorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Giya AI answers about every church and its history.
 *
 * The model itself cannot run in a test, so these check what it is GIVEN:
 * the request GIYA sends to Groq. If the history is not in the request, the
 * model cannot answer from it.
 */
class GiyaAssistantKnowledgeTest extends TestCase
{
    use RefreshDatabase;

    private function church(string $name, string $category, array $extra = []): Church
    {
        $cat = ChurchCategory::firstOrCreate(['name' => $category], ['created_at' => now(), 'updated_at' => now()]);

        return Church::create(array_merge([
            'name' => $name, 'category_id' => $cat->id, 'location' => 'Cebu City',
            'latitude' => 10.29, 'longitude' => 123.90, 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ], $extra));
    }

    /** Fake Groq, ask, and return the system prompt GIYA sent. */
    private function promptFor(string $question, array $history = []): string
    {
        config(['services.groq.key' => 'gsk-test', 'services.groq.model' => 'openai/gpt-oss-120b']);

        Http::fake(['api.groq.com/*' => Http::response([
            'choices' => [['message' => ['content' => 'An answer.']]],
        ])]);

        $result = app(GiyaAssistant::class)->ask($question, $history);
        $this->assertTrue($result['ok']);

        $sent = null;
        Http::assertSent(function (Request $request) use (&$sent) {
            $sent = $request->data();

            return true;
        });

        return $sent['messages'][0]['content'];
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->church('Simala Shrine', 'Shrine', [
            'location' => 'Lindogon, Sibonga, Cebu',
            'description' => 'A castle-like shrine in Sibonga.',
            'history' => "Established in 1998 by the Marian Monks of Eucharistic Adoration.\n\nThe image is reported to have wept in 1998.",
        ]);

        $basilica = $this->church('Basilica del Santo Niño', 'Basilica', [
            'history' => 'Founded on April 28, 1565 by Andrés de Urdaneta. '.str_repeat('Long history text. ', 40).'ENDMARKER',
        ]);

        Schedule::create([
            'church_id' => $basilica->id, 'event_name' => 'Sunday Mass', 'event_type' => 'Mass',
            'start_time' => '06:00', 'recurrence' => 'Sundays', 'is_recurring' => true, 'created_at' => now(),
        ]);
        Schedule::create([
            'church_id' => $basilica->id, 'event_name' => 'Fiesta Señor Santo Niño', 'event_type' => 'Feast Day',
            'schedule_date' => '2027-01-17', 'start_time' => '09:00', 'created_at' => now(),
        ]);

        $this->church('Redemptorist Church', 'Church');
    }

    public function test_a_named_church_is_sent_with_its_whole_history_and_all_schedules(): void
    {
        $prompt = $this->promptFor('What is the history of the Santo Niño basilica?');

        $this->assertStringContainsString('ENDMARKER', $prompt, 'The full history was not sent.');
        $this->assertStringContainsString('Feast Day: Fiesta Señor Santo Niño', $prompt);
        $this->assertStringContainsString('Sunday Mass', $prompt);
    }

    public function test_every_church_is_listed_but_unnamed_ones_only_in_short(): void
    {
        $prompt = $this->promptFor('Tell me about Simala');

        $this->assertStringContainsString('The image is reported to have wept in 1998', $prompt);
        $this->assertStringContainsString('Basilica del Santo Niño', $prompt);
        $this->assertStringContainsString('Founded on April 28, 1565', $prompt, 'The short entry should start the history.');
        $this->assertStringNotContainsString('ENDMARKER', $prompt, 'An unnamed church was sent in full.');
    }

    public function test_a_follow_up_question_keeps_the_church_from_the_previous_turn(): void
    {
        $prompt = $this->promptFor('When was it built?', [
            ['role' => 'user', 'content' => 'Tell me about the Basilica del Santo Niño'],
            ['role' => 'assistant', 'content' => 'It is the oldest church in the Philippines.'],
        ]);

        $this->assertStringContainsString('ENDMARKER', $prompt);
    }

    public function test_a_church_without_history_says_so_and_the_rules_allow_general_background(): void
    {
        $prompt = $this->promptFor('Tell me about the Redemptorist Church');

        $this->assertStringContainsString('History: not recorded in GIYA', $prompt);
        $this->assertStringContainsString('Your own general knowledge', $prompt);
    }

    /** "What is the most beautiful church in Cebu?" got "I don't know". */
    public function test_the_assistant_may_answer_opinion_and_general_pilgrimage_questions(): void
    {
        $prompt = $this->promptFor('What is the most beautiful church in Cebu?');

        $this->assertStringContainsString('the most beautiful church', $prompt);
        $this->assertStringContainsString('Give two to', $prompt);
        $this->assertStringContainsString('Visita Iglesia, Sinulog', $prompt);
        $this->assertStringContainsString('what to wear', $prompt);
        $this->assertStringNotContainsString('say GIYA does not have it yet', $prompt, 'The old "records only" rule is gone.');
    }

    /** Opening up the topics must not open up invented schedules. */
    public function test_mass_times_and_hours_still_come_only_from_the_records(): void
    {
        $prompt = $this->promptFor('What time is Mass at Simala?');

        $this->assertStringContainsString('Mass times, opening hours, addresses and event dates: ONLY from the', $prompt);
        $this->assertStringContainsString('Never invent them, even for famous churches', $prompt);
    }

    public function test_gpt_oss_is_asked_to_think_briefly(): void
    {
        $this->promptFor('Hello');

        Http::assertSent(fn (Request $r) => $r['model'] === 'openai/gpt-oss-120b'
            && $r['reasoning_effort'] === 'low'
            && $r['max_tokens'] >= 800 && $r['max_tokens'] <= 1000);
    }

    /** Free plan: ~8,000 tokens a minute per model. A busy main model must not mean "offline". */
    public function test_a_busy_main_model_hands_the_question_to_the_fallback(): void
    {
        config(['services.groq.key' => 'gsk-test', 'services.groq.model' => 'openai/gpt-oss-120b',
                'services.groq.fallback_model' => 'openai/gpt-oss-20b']);

        Http::fake(['api.groq.com/*' => Http::sequence()
            ->push(['error' => ['message' => 'Rate limit reached', 'code' => 'rate_limit_exceeded']], 429)
            ->push(['choices' => [['message' => ['content' => 'Simala is in Sibonga.']]]])]);

        $result = app(GiyaAssistant::class)->ask('Where is Simala?');

        $this->assertTrue($result['ok']);
        $this->assertSame('Simala is in Sibonga.', $result['reply']);
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $r) => $r['model'] === 'openai/gpt-oss-20b');
    }

    public function test_when_both_models_are_busy_the_devotee_is_told_it_is_busy_not_offline(): void
    {
        config(['services.groq.key' => 'gsk-test', 'services.groq.fallback_model' => 'openai/gpt-oss-20b']);
        Http::fake(['api.groq.com/*' => Http::response(['error' => ['code' => 'rate_limit_exceeded']], 429, ['retry-after' => '14'])]);

        $result = app(GiyaAssistant::class)->ask('who are you');

        $this->assertFalse($result['ok']);
        $this->assertSame('busy', $result['reason']);
        $this->assertSame(14, $result['retry_after'], 'The wait Groq asked for.');
        $this->assertSame(__('giya.chat.busy', ['seconds' => 14]), $result['reply']);
        $this->assertStringNotContainsString('offline', $result['reply']);
    }

    /** A busy reply is not kept: "Ask again" must not leave the question in the chat twice. */
    public function test_a_busy_reply_is_not_saved_in_the_conversation(): void
    {
        config(['services.groq.key' => 'gsk-test', 'services.groq.fallback_model' => null]);
        Http::fake(['api.groq.com/*' => Http::response(['error' => ['code' => 'rate_limit_exceeded']], 429)]);

        $user = User::create([
            'name' => 'Lyle', 'email' => 'busy@example.com', 'password_hash' => bcrypt('secret'),
            'role' => 'devotee', 'status' => 'Active', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($user)->postJson(route('chatbot.send'), ['message' => 'What is the oldest church?'])
            ->assertOk()
            ->assertJsonPath('reason', 'busy')
            ->assertJsonPath('retry_after', 20);

        $this->assertSame(0, \App\Models\ChatMessage::count());
    }

    /** "create a code using python for hello world" was answered with code. */
    public function test_an_off_topic_request_is_declined_without_asking_the_model(): void
    {
        config(['services.groq.key' => 'gsk-test']);
        Http::fake();

        $user = User::create([
            'name' => 'Lyle', 'email' => 'scope@example.com', 'password_hash' => bcrypt('secret'),
            'role' => 'devotee', 'status' => 'Active', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $reply = $this->actingAs($user)->postJson(route('chatbot.send'), ['message' => 'create a code using python for hello world'])
            ->assertOk()->json('reply');

        $this->assertSame(__('giya.chat.out_of_scope'), $reply);
        $this->assertStringNotContainsString('print(', $reply);
        Http::assertNothingSent();
    }

    public function test_the_prompt_forbids_answering_out_of_scope_requests(): void
    {
        $prompt = (new \ReflectionMethod(GiyaAssistant::class, 'composePrompt'))
            ->invoke(app(GiyaAssistant::class), collect(), collect(), 500, '');

        $this->assertStringContainsString('do NOT', $prompt);
        $this->assertStringContainsString('not even a short example', $prompt);
    }

    public function test_a_bad_key_is_not_retried_on_another_model(): void
    {
        config(['services.groq.key' => 'gsk-test', 'services.groq.fallback_model' => 'openai/gpt-oss-20b']);
        Http::fake(['api.groq.com/*' => Http::response(['error' => ['code' => 'invalid_api_key']], 401)]);

        $this->assertSame('bad_key', app(GiyaAssistant::class)->ask('hello')['reason']);
        Http::assertSentCount(1);
    }

    public function test_only_the_last_few_turns_are_resent_and_each_is_cut_short(): void
    {
        $history = [];
        for ($i = 0; $i < 10; $i++) {
            $history[] = ['role' => 'user', 'content' => "question {$i}"];
            $history[] = ['role' => 'assistant', 'content' => str_repeat('long answer ', 200)];
        }

        $this->promptFor('Tell me about Simala', $history);

        Http::assertSent(function (Request $r) {
            $turns = array_slice($r['messages'], 1, -1);   // minus system and the new question

            return count($turns) === 6
                && max(array_map(fn ($m) => mb_strlen($m['content']), $turns)) <= 603;
        });
    }

    public function test_long_dashes_are_cleaned_out_of_ai_replies(): void
    {
        config(['services.groq.key' => 'gsk-test']);
        Http::fake(['api.groq.com/*' => Http::response(['choices' => [['message' => ['content' =>
            "**San Guillermo Parish (Catmon Church)** \u{2013} Catmon, northern Cebu.\n\u{2014} Masses 9\u{2013}11 AM\nA shrine\u{2014}built in 1998."]]]])]);

        $reply = app(GiyaAssistant::class)->ask('schedule for catmon church')['reply'];

        $this->assertStringNotContainsString("\u{2013}", $reply);
        $this->assertStringNotContainsString("\u{2014}", $reply);
        $this->assertSame(
            "**San Guillermo Parish (Catmon Church)**, Catmon, northern Cebu.\n- Masses 9-11 AM\nA shrine, built in 1998.",
            $reply
        );
    }

    public function test_the_prompt_tells_the_model_not_to_use_long_dashes(): void
    {
        $this->assertStringContainsString('Never use em dashes or en dashes', $this->promptFor('Hello'));
    }

    public function test_no_long_dashes_remain_in_giyas_own_text(): void
    {
        foreach (['resources', 'lang', 'app', 'database', 'public/assets/js'] as $dir) {
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path($dir), \FilesystemIterator::SKIP_DOTS));

            foreach ($files as $file) {
                if ($file->getFilename() === 'leaflet.js' || ! preg_match('/\.(php|js|css)$/', $file->getFilename())) {
                    continue;
                }

                $text = file_get_contents($file->getPathname());
                $this->assertDoesNotMatchRegularExpression('/\x{2013}|\x{2014}|\\\\u201[34]|&[mn]dash;/u', $text, $file->getPathname());
            }
        }
    }

    public function test_the_default_model_is_not_the_retired_one(): void
    {
        $config = file_get_contents(config_path('services.php'));

        $this->assertStringNotContainsString("'llama-3.3-70b-versatile')", $config);
    }

    public function test_a_retired_model_is_reported_as_such_and_the_offline_answer_still_has_history(): void
    {
        config(['services.groq.key' => 'gsk-test', 'services.groq.model' => 'gone-model']);
        Http::fake(['api.groq.com/*' => Http::response([
            'error' => ['message' => 'The model does not exist', 'code' => 'model_not_found'],
        ], 404)]);

        $result = app(GiyaAssistant::class)->ask('What is the history of Simala?');

        $this->assertFalse($result['ok']);
        $this->assertSame('bad_model', $result['reason']);
        $this->assertStringContainsString('Marian Monks of Eucharistic Adoration', $result['reply']);
        $this->assertStringContainsString('The image is reported to have wept in 1998', $result['reply']);
    }

    /** The cache used to keep old details for up to six hours. */
    public function test_editing_a_church_reaches_the_assistant_on_the_next_question(): void
    {
        $this->promptFor('Tell me about Simala');

        Church::where('name', 'Simala Shrine')->first()->update(['history' => 'A brand-new history line.']);

        $this->assertStringContainsString('A brand-new history line.', $this->promptFor('Tell me about Simala'));
    }

    public function test_the_history_seeder_fills_only_empty_histories(): void
    {
        $this->church('Cebu Metropolitan Cathedral', 'Cathedral');
        $this->church("Magellan's Cross Chapel", 'Heritage', ['history' => 'Written by our admin.']);

        $this->seed(ChurchHistorySeeder::class);

        $this->assertStringContainsString('St. Vitalis', Church::where('name', 'Cebu Metropolitan Cathedral')->value('history'));
        $this->assertSame('Written by our admin.', Church::where('name', "Magellan's Cross Chapel")->value('history'));
    }

    public function test_the_church_page_shows_the_history(): void
    {
        $user = User::create([
            'name' => 'Lyle', 'email' => 'lyle@example.com', 'password_hash' => bcrypt('secret'),
            'role' => 'devotee', 'status' => 'Active', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($user)
            ->get(route('churches.show', Church::where('name', 'Simala Shrine')->first()))
            ->assertOk()
            ->assertSee('Marian Monks of Eucharistic Adoration');
    }

    public function test_an_admin_can_save_a_history(): void
    {
        $admin = User::create([
            'name' => 'Admin', 'email' => 'admin@example.com', 'password_hash' => bcrypt('secret'),
            'role' => 'admin', 'status' => 'Active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $church = Church::where('name', 'Redemptorist Church')->first();

        $this->actingAs($admin)->post(route('admin.destinations.store'), [
            'church_id' => $church->id, 'name' => $church->name, 'location' => 'Cebu City',
            'category' => 'Church', 'history' => 'The Redemptorists arrived in Cebu in 1906.',
        ])->assertSessionHasNoErrors();

        $this->assertSame('The Redemptorists arrived in Cebu in 1906.', $church->fresh()->history);
    }

    /**
     * Groq's free tier allows 8,000 tokens a minute. With every parish of the
     * archdiocese imported the old prompt was ~12,500 and every question
     * failed with 413. The prompt is now built to a budget.
     */
    public function test_the_prompt_stays_within_the_free_allowance_with_many_churches(): void
    {
        for ($i = 1; $i <= 200; $i++) {
            $this->church("Parish of Saint Example Number {$i}", 'Church', [
                'location' => 'Town '.($i % 25), 'municipality' => 'Town '.($i % 25),
                'description' => 'A Catholic parish of the Archdiocese of Cebu, in the Vicariate of Example (District 3). Feast day: May 15. Source: The Roman Catholic Archdiocese of Cebu.',
            ]);
        }
        GiyaAssistant::forget();

        $prompt = $this->promptFor('Tell me the history of the Basilica del Santo Niño');

        $this->assertLessThanOrEqual(4500, (int) ceil(mb_strlen($prompt) / 3.6), 'The system prompt must leave room for history and the answer.');
        $this->assertStringContainsString('Parish of Saint Example Number 200', $prompt, 'Every church is still listed, briefly.');
        $this->assertStringContainsString('Founded on April 28, 1565', $prompt, 'The church asked about keeps its record.');
    }

    /** "Request too large" (413) is retried once with a smaller prompt instead of failing. */
    public function test_a_too_large_request_is_retried_smaller(): void
    {
        config(['services.groq.key' => 'gsk-test', 'services.groq.model' => 'openai/gpt-oss-120b', 'services.groq.fallback_model' => null]);

        Http::fakeSequence('api.groq.com/*')
            ->push(['error' => ['message' => 'Request too large for model', 'type' => 'tokens']], 413)
            ->push(['choices' => [['message' => ['content' => 'Here is a smaller answer.']]]]);

        $result = app(GiyaAssistant::class)->ask('What churches are in Cebu City?');

        $this->assertTrue($result['ok']);
        $this->assertSame('Here is a smaller answer.', $result['reply']);

        $sizes = [];
        Http::assertSent(function (Request $request) use (&$sizes) {
            $sizes[] = mb_strlen($request->data()['messages'][0]['content']);
            return true;
        });
        $this->assertCount(2, $sizes);
        $this->assertLessThanOrEqual($sizes[0], $sizes[1], 'The retry is not larger than the first try.');
    }

    /** Every answer was the same self-introduction; the model was copying its own earlier replies. */
    public function test_earlier_self_introductions_are_left_out_and_the_question_comes_first(): void
    {
        config(['services.groq.key' => 'gsk-test', 'services.groq.model' => 'openai/gpt-oss-120b']);
        Http::fake(['api.groq.com/*' => Http::response(['choices' => [['message' => ['content' => 'The Basilica del Santo Niño.']]]])]);

        $intro = "I'm Giya AI, the warm, local pilgrimage guide built for GIYA. I know the history of Cebu's churches.";
        app(GiyaAssistant::class)->ask('oldest church in cebu', [
            ['role' => 'user', 'content' => 'hehy'],
            ['role' => 'assistant', 'content' => $intro],
            ['role' => 'user', 'content' => 'are you online?'],
            ['role' => 'assistant', 'content' => $intro],
        ]);

        $sent = null;
        Http::assertSent(function (Request $request) use (&$sent) { $sent = $request->data(); return true; });

        $roles = array_column($sent['messages'], 'role');
        $this->assertSame(['system', 'user', 'user', 'user'], $roles, 'The introductions are not sent back to the model.');
        $this->assertSame('oldest church in cebu', end($sent['messages'])['content']);

        $system = $sent['messages'][0]['content'];
        $this->assertStringContainsString('HOW TO ANSWER', $system);
        $this->assertStringContainsString('Do NOT introduce yourself', $system);
        $this->assertStringEndsWith("A church's town and address come only from the records above.", trim($system));
    }

    /** A real answer from Giya stays in the history (only introductions are dropped). */
    public function test_real_answers_stay_in_the_history(): void
    {
        config(['services.groq.key' => 'gsk-test', 'services.groq.model' => 'openai/gpt-oss-120b']);
        Http::fake(['api.groq.com/*' => Http::response(['choices' => [['message' => ['content' => 'It opens at 5 AM.']]]])]);

        app(GiyaAssistant::class)->ask('when does it open?', [
            ['role' => 'user', 'content' => 'oldest church in cebu'],
            ['role' => 'assistant', 'content' => 'The **Basilica del Santo Niño**, founded in 1565.'],
        ]);

        $sent = null;
        Http::assertSent(function (Request $request) use (&$sent) { $sent = $request->data(); return true; });
        $this->assertSame(['system', 'user', 'assistant', 'user'], array_column($sent['messages'], 'role'));
    }

    /** The pop-up chat reloads the saved conversation on any page; only your own, and looking creates nothing. */
    public function test_the_popup_can_reload_your_own_conversation(): void
    {
        $mk = fn ($email) => User::create([
            'name' => 'U', 'email' => $email, 'password_hash' => bcrypt('secret'),
            'role' => 'devotee', 'status' => 'Active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $me = $mk('me@example.com');
        $other = $mk('other@example.com');

        // Looking before any chat creates no session.
        $this->actingAs($me)->getJson(route('chatbot.history'))->assertOk()->assertJsonPath('messages', []);
        $this->assertSame(0, \App\Models\ChatSession::count());

        $session = \App\Models\ChatSession::create(['user_id' => $me->id, 'status' => 'Active', 'started_at' => now(), 'created_at' => now()]);
        \App\Models\ChatMessage::create(['session_id' => $session->id, 'sender_type' => 'user', 'message' => 'oldest church in cebu', 'created_at' => now()]);
        \App\Models\ChatMessage::create(['session_id' => $session->id, 'sender_type' => 'assistant', 'message' => 'The Basilica del Santo Niño.', 'created_at' => now()]);

        $this->actingAs($me)->getJson(route('chatbot.history'))->assertOk()
            ->assertJsonPath('messages.0.from', 'user')
            ->assertJsonPath('messages.0.text', 'oldest church in cebu')
            ->assertJsonPath('messages.1.from', 'bot')
            ->assertJsonPath('messages.1.text', 'The Basilica del Santo Niño.')
            ->assertJsonPath('last_id', \App\Models\ChatMessage::orderByDesc('id')->value('id'));

        $this->actingAs($other)->getJson(route('chatbot.history'))->assertOk()->assertJsonPath('messages', []);
    }

    public function test_the_assistant_is_told_to_end_with_one_follow_up_question(): void
    {
        $prompt = $this->promptFor('Tell me about Simala');

        $this->assertStringContainsString('End most answers with ONE short follow-up question', $prompt);
    }

    /** The pop-up stopped at the 30th message of a longer chat: the newest 30 were the oldest 30. */
    public function test_the_popup_gets_the_newest_messages_of_a_long_chat(): void
    {
        $user = User::create([
            'name' => 'Lyle', 'email' => 'long@example.com', 'password_hash' => bcrypt('secret'),
            'role' => 'devotee', 'status' => 'Active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $session = \App\Models\ChatSession::create(['user_id' => $user->id, 'status' => 'Active', 'started_at' => now(), 'created_at' => now()]);

        foreach (range(1, 40) as $i) {
            \App\Models\ChatMessage::create([
                'session_id' => $session->id, 'sender_type' => $i % 2 ? 'user' : 'assistant',
                'message' => "m-$i", 'created_at' => now()->subMinutes(100 - $i),
            ]);
        }

        $this->actingAs($user)->getJson(route('chatbot.history'))->assertOk()
            ->assertJsonCount(30, 'messages')
            ->assertJsonPath('messages.0.text', 'm-11')
            ->assertJsonPath('messages.29.text', 'm-40');
    }

    /** The AI was shown the oldest messages of a long chat instead of the latest. */
    public function test_the_ai_is_shown_the_latest_messages_of_a_long_chat(): void
    {
        config(['services.groq.key' => 'gsk-test']);
        Http::fake(['api.groq.com/*' => Http::response(['choices' => [['message' => ['content' => 'Ok.']]]])]);

        $user = User::create([
            'name' => 'Lyle', 'email' => 'longai@example.com', 'password_hash' => bcrypt('secret'),
            'role' => 'devotee', 'status' => 'Active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $session = \App\Models\ChatSession::create(['user_id' => $user->id, 'status' => 'Active', 'started_at' => now(), 'created_at' => now()]);

        foreach (range(1, 20) as $i) {
            \App\Models\ChatMessage::create([
                'session_id' => $session->id, 'sender_type' => $i % 2 ? 'user' : 'assistant',
                'message' => ($i % 2 ? 'q-' : 'a-').$i, 'created_at' => now()->subMinutes(60 - $i),
            ]);
        }

        $this->actingAs($user)->postJson(route('chatbot.send'), ['message' => 'tell me about Simala'])->assertOk();

        $sent = null;
        Http::assertSent(function (Request $request) use (&$sent) { $sent = $request->data(); return true; });
        $said = array_column($sent['messages'], 'content');

        $this->assertContains('a-20', $said);
        $this->assertNotContains('q-1', $said);
    }

    /** The chat page and the pop-up showed different conversations when two chats were left open. */
    public function test_with_two_open_chats_the_one_used_last_is_the_open_one_everywhere(): void
    {
        $user = User::create([
            'name' => 'Lyle', 'email' => 'two@example.com', 'password_hash' => bcrypt('secret'),
            'role' => 'devotee', 'status' => 'Active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $mk = fn () => \App\Models\ChatSession::create(['user_id' => $user->id, 'status' => 'Active', 'started_at' => now(), 'created_at' => now()]);
        [$first, $second] = [$mk(), $mk()];
        $say = fn ($session, $from, $text) => \App\Models\ChatMessage::create(['session_id' => $session->id, 'sender_type' => $from, 'message' => $text, 'created_at' => now()]);

        $say($second, 'user', 'what is the best church');
        $say($first, 'user', 'this is my last conversation');
        $say($first, 'assistant', 'Thank you for using GIYA!');

        $this->actingAs($user)->getJson(route('chatbot.history'))->assertOk()
            ->assertJsonPath('messages.0.text', 'this is my last conversation')
            ->assertJsonPath('messages.1.text', 'Thank you for using GIYA!');

        $this->assertSame(1, \App\Models\ChatSession::where('user_id', $user->id)->where('status', 'Active')->count());
        $this->actingAs($user)->get(route('chatbot'))->assertOk()->assertSee('this is my last conversation');
    }

    /** "explore the churches in south cebu" got Pilar, which is on Camotes (north east). */
    public function test_a_south_cebu_question_gets_churches_grouped_by_region(): void
    {
        $this->church('Our Lady of the Pillar Parish', 'Parish', ['municipality' => 'Pilar']);
        $this->church('Patrocinio de Maria Parish', 'Parish', ['municipality' => 'Boljoon']);
        $this->church('Sto. Tomas de Villanueva Parish', 'Parish', ['municipality' => 'Daanbantayan']);

        $prompt = $this->promptFor('i want to explore the churches in south cebu');

        $this->assertStringContainsString('THE DEVOTEE IS ASKING ABOUT SOUTH CEBU', $prompt);

        // Each church sits under its own heading, in the right part of Cebu.
        $south   = strpos($prompt, "\nSOUTH CEBU");
        $camotes = strpos($prompt, "\nCAMOTES ISLANDS");
        $north   = strpos($prompt, "\nNORTH CEBU");
        $this->assertNotFalse($south);
        $this->assertNotFalse($camotes);
        $this->assertNotFalse($north);

        $section = fn (string $name) => collect(['south' => $south, 'north' => $north, 'camotes' => $camotes])
            ->filter(fn ($at) => $at < strpos($prompt, $name))->sort()->keys()->last();

        $this->assertSame('south', $section('Patrocinio de Maria Parish'));
        $this->assertSame('camotes', $section('Our Lady of the Pillar Parish'));
        $this->assertSame('north', $section('Sto. Tomas de Villanueva Parish'));
        $this->assertSame('south', $section('Simala Shrine'));   // Lindogon, Sibonga
    }

    public function test_a_follow_up_keeps_the_region_from_the_previous_question(): void
    {
        $prompt = $this->promptFor('more please', [
            ['role' => 'user', 'content' => 'churches in north cebu'],
            ['role' => 'assistant', 'content' => 'Here are some.'],
        ]);

        $this->assertStringContainsString('THE DEVOTEE IS ASKING ABOUT NORTH CEBU', $prompt);
    }

    public function test_a_question_without_a_region_gets_no_region_rule(): void
    {
        $this->assertStringNotContainsString('THE DEVOTEE IS ASKING ABOUT', $this->promptFor('What is the oldest church?'));
    }

    public function test_the_mood_tag_becomes_the_mood_and_is_hidden_from_the_reply(): void
    {
        $this->assertSame(['excited', 'Ooh, Boljoon is lovely.'], GiyaAssistant::mood('[mood:excited] Ooh, Boljoon is lovely.'));
        $this->assertSame(['tired', 'Whew!'], GiyaAssistant::mood('[Mood: Tired]Whew!'));
        $this->assertSame(['happy', 'No tag here.'], GiyaAssistant::mood('No tag here.'));
        $this->assertSame(['happy', 'Unknown.'], GiyaAssistant::mood('[mood:angry] Unknown.'));
    }

    public function test_the_chat_sends_the_mood_with_the_reply(): void
    {
        config(['services.groq.key' => 'gsk-test']);
        Http::fake(['api.groq.com/*' => Http::response([
            'choices' => [['message' => ['content' => '[mood:excited] Nindot kaayo ang Simala!']]],
        ])]);

        $user = User::create([
            'name' => 'Lyle', 'email' => 'mood@example.com', 'password_hash' => bcrypt('secret'),
            'role' => 'devotee', 'status' => 'Active', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($user)->postJson(route('chatbot.send'), ['message' => 'Tell me about Simala'])
            ->assertOk()
            ->assertJsonPath('mood', 'excited')
            ->assertJsonPath('reply', 'Nindot kaayo ang Simala!');

        // The saved answer has no tag either, so it never shows when the chat reloads.
        $this->assertSame('Nindot kaayo ang Simala!', \App\Models\ChatMessage::where('sender_type', 'assistant')->value('message'));
    }

    public function test_a_busy_ai_rests_with_a_tired_face(): void
    {
        config(['services.groq.key' => 'gsk-test', 'services.groq.fallback_model' => null]);
        Http::fake(['api.groq.com/*' => Http::response(['error' => ['code' => 'rate_limit_exceeded']], 429)]);

        $result = app(GiyaAssistant::class)->ask('What is the oldest church?');

        $this->assertSame('busy', $result['reason']);
        $this->assertSame('tired', $result['mood']);
        $this->assertStringContainsString('rest', $result['reply']);
    }

    public function test_after_many_questions_in_a_row_giya_says_it_is_a_little_tired(): void
    {
        config(['services.groq.key' => 'gsk-test', 'services.groq.model' => 'openai/gpt-oss-120b']);
        Http::fake(['api.groq.com/*' => Http::response(['choices' => [['message' => ['content' => 'Ok.']]]])]);

        app(GiyaAssistant::class)->ask('What is the oldest church?', [], GiyaAssistant::TIRED_EVERY);
        app(GiyaAssistant::class)->ask('What is the oldest church?', [], 3);

        $prompts = [];
        Http::assertSent(function (Request $r) use (&$prompts) {
            $prompts[] = $r->data()['messages'][0]['content'];

            return true;
        });

        $this->assertStringContainsString('questions in a row', $prompts[0]);
        $this->assertStringNotContainsString('questions in a row', $prompts[1]);
    }

    public function test_the_prompt_gives_giya_a_personality_and_a_mood_tag(): void
    {
        $prompt = $this->promptFor('Hello');

        $this->assertStringContainsString('YOUR PERSONALITY', $prompt);
        $this->assertStringContainsString('[mood:excited]', $prompt);
        $this->assertStringContainsString('want to rest', $prompt);
    }

    private function southAndNorthChurches(): void
    {
        $this->church('Archdiocesan Shrine of St. Catherine of Alexandria', 'Shrine',
            ['municipality' => 'City of Carcar', 'latitude' => 10.106019, 'longitude' => 123.640161]);
        $this->church('Our Lady of Lourdes Parish', 'Parish',
            ['municipality' => 'City of Carcar', 'latitude' => 10.064705, 'longitude' => 123.628137]);
        $this->church('Our Lady of the Holy Rosary Parish', 'Parish',
            ['municipality' => 'Dumanjug', 'latitude' => 10.040855, 'longitude' => 123.506557]);
        $this->church('Archdiocesan Shrine of St. James the Apostle', 'Shrine',
            ['municipality' => 'Compostela', 'latitude' => 10.453832, 'longitude' => 124.011032]);
        $this->church('St. Francis Xavier Parish', 'Parish',
            ['municipality' => 'Pilar', 'latitude' => 10.81, 'longitude' => 124.40]);
        Church::where('name', 'Simala Shrine')->update(['latitude' => 10.0041, 'longitude' => 123.5760]);
    }

    public function test_an_earlier_place_is_not_carried_into_a_question_about_another_part_of_cebu(): void
    {
        $this->southAndNorthChurches();
        $history = [
            ['role' => 'user', 'content' => 'Tell me about the Compostela shrine'],
            ['role' => 'assistant', 'content' => 'Sure.'],
        ];

        $south = $this->promptFor('I want to go to south cebu tomorrow', $history);
        $this->assertStringContainsString('The devotee has not named a specific destination', $south);

        $followUp = $this->promptFor('tell me more about it', $history);
        $this->assertStringNotContainsString('The devotee has not named a specific destination', $followUp);
    }

    /** Reported: "from Santander going to Bantayan, what churches to stop at" got only Bantayan churches. */
    public function test_a_trip_between_two_parts_of_cebu_gets_stops_on_the_way(): void
    {
        $this->southAndNorthChurches();

        $prompt = $this->promptFor('if im from santander and im going to bantayan island what churches do you suggest to stop');

        $this->assertStringContainsString('THE DEVOTEE IS TRAVELLING from Santander', $prompt);
        $this->assertStringContainsString('SOUTH CEBU (south east and south west coasts), then METRO CEBU, then NORTH CEBU', $prompt);
        $this->assertStringNotContainsString('Recommend ONLY churches listed under the BANTAYAN', $prompt);
    }

    /** The reported answer: a "5 hours" south route that drove to Compostela in 20 minutes. */
    public function test_a_route_is_planned_by_giya_and_stays_in_the_part_of_cebu_asked_for(): void
    {
        $this->southAndNorthChurches();
        config(['services.groq.key' => 'gsk-test']);
        Http::fake(['api.groq.com/*' => Http::response(['choices' => [['message' => ['content' =>
            "[mood:excited] Here is a lovely southern route!\nDrive 20 min to Compostela.\nBring water."]]]])]);

        $result = app(GiyaAssistant::class)->ask('can you plan me a 5 hours itinerary route', [
            ['role' => 'user', 'content' => 'i want to explore the churches in south cebu'],
            ['role' => 'assistant', 'content' => 'Sure!'],
        ]);

        // GIYA's timetable, in the south only.
        $this->assertStringContainsString('Your 5-hour South Cebu church route', $result['reply']);
        $this->assertStringContainsString('St. Catherine of Alexandria', $result['reply']);
        $this->assertStringNotContainsString('St. James the Apostle', $result['reply']);
        $this->assertStringNotContainsString('St. Francis Xavier', $result['reply']);

        // The model's own times are dropped; its words stay.
        $this->assertStringNotContainsString('20 min to Compostela', $result['reply']);
        $this->assertStringContainsString('Bring water.', $result['reply']);

        // One tap opens the stops in the planner, on this site.
        $this->assertStringStartsWith('/plan/create?stops=', $result['plan_url']);

        // The model was told the route and not to make up times.
        $prompt = null;
        Http::assertSent(function (Request $r) use (&$prompt) { $prompt = $r->data()['messages'][0]['content']; return true; });
        $this->assertStringContainsString('ROUTE: GIYA has worked out this route', $prompt);
        $this->assertStringContainsString('Do NOT write any times', $prompt);
    }

    public function test_the_route_timetable_follows_the_hours_asked_for(): void
    {
        $this->southAndNorthChurches();
        $plan = app(\App\Services\RoutePlanner::class)->plan('plan a 1 hour route in south cebu');

        $this->assertNotNull($plan);
        $this->assertLessThanOrEqual(2, count($plan['stops']));
        foreach ($plan['stops'] as $stop) {
            $this->assertNotSame('Compostela', $stop['town']);
        }
    }

    public function test_without_the_ai_the_route_still_comes_from_the_map(): void
    {
        $this->southAndNorthChurches();
        config(['services.groq.key' => null]);

        $result = app(GiyaAssistant::class)->ask('plan a 5 hour route in south cebu');

        $this->assertStringContainsString('South Cebu church route', $result['reply']);
        $this->assertArrayHasKey('plan_url', $result);
    }

    public function test_a_plain_question_gets_no_route(): void
    {
        $this->southAndNorthChurches();
        config(['services.groq.key' => 'gsk-test']);
        Http::fake(['api.groq.com/*' => Http::response(['choices' => [['message' => ['content' => 'It is in Sibonga.']]]])]);

        $result = app(GiyaAssistant::class)->ask('Where is Simala Shrine?');

        $this->assertArrayNotHasKey('plan_url', $result);
        $this->assertSame('It is in Sibonga.', $result['reply']);
    }

    public function test_the_prompt_forbids_the_model_from_guessing_travel_times(): void
    {
        $this->assertStringContainsString('Never estimate travel times', $this->promptFor('Hello'));
    }

    /** North Cebu, with the real positions of the towns. */
    private function northCebu(): void
    {
        $this->church('San Guillermo Parish', 'Church', ['location' => 'Catmon', 'municipality' => 'Catmon', 'latitude' => 10.7186, 'longitude' => 124.0130]);
        $this->church('St. Michael Parish', 'Church', ['location' => 'Carmen', 'municipality' => 'Carmen', 'latitude' => 10.5870, 'longitude' => 124.0218]);
        $this->church('St. James the Apostle Parish', 'Church', ['location' => 'Sogod', 'municipality' => 'Sogod', 'latitude' => 10.7520, 'longitude' => 124.0050]);
        $this->church('St. Thomas of Villanueva Parish', 'Church', ['location' => 'Danao City', 'municipality' => 'Danao City', 'latitude' => 10.5200, 'longitude' => 124.0270]);
        $this->church('Archdiocesan Shrine of San Vicente Ferrer', 'Shrine', ['location' => 'Bogo City', 'municipality' => 'Bogo City', 'latitude' => 11.0500, 'longitude' => 124.0050]);
    }

    public function test_closest_churches_are_measured_on_the_map(): void
    {
        $this->northCebu();

        $prompt = $this->promptFor('What churches are closest to San Guillermo Parish in Catmon?');

        $this->assertStringContainsString('NEAREST CHURCHES, measured by GIYA on the map', $prompt);
        $this->assertStringContainsString('1. St. James the Apostle Parish (Sogod) - to the north', $prompt);
        $this->assertStringContainsString('2. St. Michael Parish (Carmen) - to the south', $prompt);
        // Bogo is the farthest, so it comes last, not as a "neighbour".
        $near = substr($prompt, strpos($prompt, 'NEAREST CHURCHES, measured'));
        $this->assertGreaterThan(strpos($near, 'Danao City'), strpos($near, 'Bogo City'));
        $this->assertStringNotContainsString('1. San Guillermo Parish', $near);
    }

    public function test_near_a_town_works_in_cebuano(): void
    {
        $this->northCebu();

        $prompt = $this->promptFor('Unsa nga simbahan ang duol sa Carmen?');

        $this->assertStringContainsString('from the town of Carmen', $prompt);
        $this->assertStringContainsString('1. St. Michael Parish (Carmen) - in Carmen itself', $prompt);
        $this->assertStringContainsString('2. St. Thomas of Villanueva Parish (Danao City) - to the south', $prompt);
    }

    public function test_the_nearest_list_gives_no_distances(): void
    {
        $this->northCebu();

        $prompt = $this->promptFor('What churches are closest to San Guillermo Parish in Catmon?');
        $near = substr($prompt, strpos($prompt, 'NEAREST CHURCHES, measured'));
        $near = substr($near, 0, strpos($near, 'ALL DESTINATIONS') ?: strlen($near));

        $this->assertDoesNotMatchRegularExpression('/\d\s*km/i', $near);
        $this->assertStringContainsString('Never state any distance', $near);
        $this->assertStringContainsString('Never give a distance in kilometers', $prompt);
    }

    public function test_a_distance_in_the_models_reply_is_taken_out(): void
    {
        $this->northCebu();
        config(['services.groq.key' => 'gsk-test']);
        Http::fake(['api.groq.com/*' => Http::response(['choices' => [['message' => [
            'content' => '[mood:happy] **St. James the Apostle Parish** (Sogod) is about 3.2 km north of Catmon, and it is 3 km away.',
        ]]]])]);

        $result = app(GiyaAssistant::class)->ask('What churches are closest to San Guillermo Parish in Catmon?');

        $this->assertStringNotContainsString('km', $result['reply']);
        $this->assertStringContainsString('north of Catmon', $result['reply']);
    }

    public function test_a_planned_route_shows_times_but_no_kilometres(): void
    {
        $this->southAndNorthChurches();
        config(['services.groq.key' => null]);

        $result = app(GiyaAssistant::class)->ask('plan a 5 hour route in south cebu');

        $this->assertStringContainsString('South Cebu church route', $result['reply']);
        $this->assertMatchesRegularExpression('/(drive|walk) about/', $result['reply']);
        $this->assertDoesNotMatchRegularExpression('/\bkm\b/i', $result['reply']);
    }

    public function test_no_nearest_list_when_nothing_is_asked_about_nearness(): void
    {
        $this->northCebu();

        $this->assertStringNotContainsString('NEAREST CHURCHES, measured', $this->promptFor('Tell me the history of San Guillermo Parish'));
    }
}
