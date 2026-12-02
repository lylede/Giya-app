<?php

namespace App\Http\Controllers;

use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\Itinerary;
use App\Services\GiyaAssistant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;

class ChatbotController extends Controller
{
    public function __construct(protected GiyaAssistant $assistant)
    {
    }

    public function index(): View
    {
        return $this->page($this->currentSession());
    }

    /** A past chat, read-only, with "Continue this chat". */
    public function show(int $chat): View
    {
        return $this->page($this->owned($chat));
    }

    /** Make a past chat the open one again; the open one is kept in History. */
    public function resume(int $chat): RedirectResponse
    {
        $past = $this->owned($chat);

        ChatSession::where('user_id', Auth::id())->where('status', 'Active')->whereKeyNot($past->id)->get()
            ->each(fn (ChatSession $s) => $s->messages()->exists() ? $s->end() : $s->delete());

        $past->update(['status' => 'Active', 'ended_at' => null]);

        return redirect()->route('chatbot');
    }

    public function destroy(int $chat): RedirectResponse
    {
        $this->owned($chat)->delete();   // its messages go with it (cascade)

        return redirect()->route('chatbot')->with('success', __('giya.chat.deleted_chat'));
    }

    /** Clear chat history: every chat of this devotee. */
    public function clear(): RedirectResponse
    {
        ChatSession::where('user_id', Auth::id())->delete();

        return redirect()->route('chatbot')->with('success', __('giya.chat.cleared'));
    }

    /** One of the signed-in devotee's chats; anyone else's is "not found". */
    protected function owned(int $id): ChatSession
    {
        return ChatSession::where('user_id', Auth::id())->findOrFail($id);
    }

    protected function page(ChatSession $session): View
    {
        // History: chats that have messages, newest first.
        $past = ChatSession::where('user_id', Auth::id())
            ->whereHas('messages')
            ->withCount('messages')
            ->orderByDesc('started_at')->orderByDesc('id')
            ->take(100)
            ->get();

        return view('chatbot', [
            'session'   => $session,
            'messages'  => $session->messages,
            'viewing'   => $session->status !== 'Active',
            'past'      => $past,
            'online'    => $this->assistant->configured(),
            // Translated here rather than in the view: the same four strings
            // are both the button label and the question that gets asked, so
            // a devotee reading Cebuano should also be asking in Cebuano.
            'starters'  => [
                __('giya.chat.suggest_1'),
                __('giya.chat.suggest_2'),
                __('giya.chat.suggest_3'),
                __('giya.chat.suggest_4'),
            ],
        ]);
    }

    /**
     * The conversation so far, for the pop-up chat.
     *
     * The pop-up is drawn fresh on every page, so without this it started
     * empty after moving to another page or refreshing, although the
     * conversation was saved all along. Read-only: no session is created
     * just by looking.
     */
    public function history(): JsonResponse
    {
        $session = $this->openSession();

        $messages = $session
            // reorder(): the relation is already ordered by created_at (oldest first), which would make
            // "the newest 30" the OLDEST 30 and the pop-up stop at an old message in a longer chat.
            ? $session->messages()->reorder()->orderByDesc('id')->take(30)->get()->reverse()->values()
                ->map(fn (ChatMessage $m) => [
                    'id'       => $m->id,
                    'from'     => $m->sender_type === 'user' ? 'user' : 'bot',
                    'text'     => $m->message,
                    'mood'     => $m->mood,
                    'plan_url' => $m->planLink(),
                ])
            : collect();

        // Never from a browser's copy: the pop-up must always see the latest conversation.
        return response()->json(['ok' => true, 'messages' => $messages, 'last_id' => $messages->last()['id'] ?? null])
            ->header('Cache-Control', 'no-store');
    }

    /**
     * GIYA's churches and FAQs for the phone to keep, so Giya AI can still
     * answer in a church with no signal. Same for everyone, no personal data.
     */
    public function offlinePack(): JsonResponse
    {
        return response()->json($this->assistant->offlinePack())
            ->header('Cache-Control', 'private, max-age=3600');
    }

    /**
     * Questions asked and answered with no internet (from GIYA's saved
     * information on the phone). Once the phone has signal again they are
     * added to the open conversation, so they show in the chat and in
     * History like any other message. No AI is called for these.
     */
    public function syncOffline(Request $request): JsonResponse
    {
        $data = $request->validate([
            'turns'     => ['required', 'array', 'max:50'],
            'turns.*.q' => ['required', 'string', 'max:1000'],
            'turns.*.a' => ['required', 'string', 'max:5000'],
        ]);

        $session = $this->currentSession();

        foreach ($data['turns'] as $turn) {
            ChatMessage::create([
                'session_id' => $session->id, 'sender_type' => 'user',
                'message' => $turn['q'], 'created_at' => now(),
            ]);
            ChatMessage::create([
                'session_id' => $session->id, 'sender_type' => 'assistant',
                'message' => $turn['a'], 'mood' => 'happy', 'created_at' => now(),
            ]);
        }

        if (! $session->title && isset($data['turns'][0]['q'])) {
            $session->update(['title' => \Illuminate\Support\Str::limit($data['turns'][0]['q'], 60)]);
        }

        return response()->json(['ok' => true, 'saved' => count($data['turns'])]);
    }

    public function send(Request $request): JsonResponse
    {
        $data = $request->validate([
            'message' => ['required', 'string', 'min:2', 'max:1000'],
        ]);

        // A free Groq tier is a shared resource; keep one devotee from draining it.
        $key = 'giya-chat:'.Auth::id();

        if (RateLimiter::tooManyAttempts($key, 20)) {
            return response()->json([
                'ok'    => false,
                'reply' => 'That is a lot of questions in a short time. Try again in a minute.',
            ], 429);
        }

        RateLimiter::hit($key, 60);

        /** @var \App\Models\User $user */
        $user = Auth::user();
        $free = ! $user->is_premium && ! $user->isAdmin();

        /* Free devotees get DAILY_FREE questions a day (Cebu time); Premium
           and admins are unlimited. The question is not kept, so the
           conversation does not fill with unanswered questions. */
        if ($free && $this->questionsToday($user->id) >= self::DAILY_FREE) {
            return response()->json([
                'ok'       => false,
                'reason'   => 'daily_limit',
                'mood'     => 'sorry',
                'reply'    => __('giya.chat.daily_limit', ['limit' => self::DAILY_FREE]),
                'plan_url' => route('upgrade', [], false),
            ]);
        }

        $session = $this->currentSession();

        $question = ChatMessage::create([
            'session_id'  => $session->id,
            'sender_type' => 'user',
            'message'     => $data['message'],
            'created_at'  => now(),
        ]);

        return $this->answer($session, $question, $user, $free);
    }

    /** Answer a question already saved in the open chat, and save the answer. */
    protected function answer(ChatSession $session, ChatMessage $question, \App\Models\User $user, bool $free): JsonResponse
    {
        // Prior turns give the model context for follow-up questions. Only recent ones:
        // yesterday's talk about one place should not steer today's question.
        $history = $session->messages()
            ->where('id', '<', $question->id)
            ->where('created_at', '>=', now()->subHours(6))
            ->reorder()          // newest first; the relation's own order is oldest first
            ->orderByDesc('id')
            ->take(8)
            ->get()
            ->reverse()
            ->map(fn (ChatMessage $m) => [
                'role'    => $m->sender_type === 'user' ? 'user' : 'assistant',
                'content' => $m->message,
            ])
            ->values()
            ->all();

        // A question that never got a reply is not asked again: otherwise the next answer
        // starts by answering it ("best church" turning up inside a reply about Danao).
        $history = collect($history)
            ->filter(fn ($m, $i) => $m['role'] !== 'user' || ($history[$i + 1]['role'] ?? 'user') !== 'user')
            ->values()
            ->all();

        /* Questions in a row: this conversation's questions in the last half
           hour. Every few, Giya says (playfully) that it needs a breather. */
        $streak = $session->messages()
            ->where('sender_type', 'user')
            ->where('created_at', '>=', now()->subMinutes(30))
            ->count();

        $result = $this->assistant
            ->atItineraryLimit($free && Itinerary::atFreeLimit($user))
            ->ask($question->message, $history, $streak);

        /* "Giya is catching its breath" is not an answer. Neither it nor the
           question is kept, so "Ask again" does not leave the question twice
           in the conversation (or in what the model sees next time). */
        if (($result['reason'] ?? null) === 'busy') {
            $question->delete();

            return response()->json([
                'ok'          => false,
                'reason'      => 'busy',
                'mood'        => $result['mood'] ?? 'tired',
                'retry_after' => $result['retry_after'],
                'reply'       => $result['reply'],
            ]);
        }

        $answer = ChatMessage::create([
            'session_id'  => $session->id,
            'sender_type' => 'assistant',
            'message'     => $result['reply'],
            'mood'        => $result['mood'] ?? null,
            'plan_url'    => $result['plan_url'] ?? null,
            'created_at'  => now(),
        ]);

        // Name the conversation after its first question.
        if (! $session->title) {
            $session->update(['title' => str($question->message)->limit(60)]);
        }

        return response()->json([
            'ok'      => $result['ok'],
            'reason'  => $result['reason'] ?? null,
            'mood'    => $result['mood'] ?? 'happy',
            // A route reply: opens its stops in the planner.
            'plan_url' => $result['plan_url'] ?? null,
            'reply'   => $answer->message,
            'when'    => $answer->created_at->format('g:i A'),
            // Free devotees: how many questions are left today (null when unlimited).
            'left'    => $free ? max(0, self::DAILY_FREE - $this->questionsToday($user->id)) : null,
        ]);
    }

    /** Questions a free devotee may ask Giya AI per day. */
    public const DAILY_FREE = 20;

    /** This devotee's questions since midnight in Cebu, across all conversations. */
    protected function questionsToday(int $userId): int
    {
        // Midnight in Cebu, in the app's own timezone (the one created_at is written in).
        $midnight = now()->timezone('Asia/Manila')->startOfDay()->timezone(config('app.timezone'));

        return ChatMessage::where('sender_type', 'user')
            ->where('created_at', '>=', $midnight)
            ->whereIn('session_id', ChatSession::where('user_id', $userId)->select('id'))
            ->count();
    }

    public function reset(): RedirectResponse
    {
        $this->currentSession()->end();

        return redirect()->route('chatbot')->with('success', 'Started a new conversation.');
    }

    /**
     * The devotee's open conversation, or a fresh one.
     */
    protected function currentSession(): ChatSession
    {
        return $this->openSession() ?? ChatSession::create([
            'user_id' => Auth::id(), 'status' => 'Active', 'started_at' => now(), 'created_at' => now(),
        ]);
    }

    /**
     * The open conversation: the Active chat with the newest message, or null when there is none.
     * A devotee should have only one open chat, but if an old duplicate is still open the chat page,
     * the pop-up and the answers must all agree on the same one (before, each could pick a different
     * one, so the pop-up showed an older conversation). The others are moved to History.
     */
    protected function openSession(): ?ChatSession
    {
        $open = ChatSession::where('user_id', Auth::id())->where('status', 'Active')->get();

        if ($open->count() < 2) {
            return $open->first();
        }

        $keep = $open->sortByDesc(fn (ChatSession $s) => $s->messages()->max('id') ?? 0)->first();

        $open->reject(fn (ChatSession $s) => $s->is($keep))
            ->each(fn (ChatSession $s) => $s->messages()->exists() ? $s->end() : $s->delete());

        return $keep;
    }
}
