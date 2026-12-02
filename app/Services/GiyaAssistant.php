<?php

namespace App\Services;

use App\Models\Church;
use App\Models\Favorite;
use App\Models\Itinerary;
use App\Models\Schedule;
use App\Models\VisitHistory;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use App\Support\CebuRegion;
use App\Support\Text;

/**
 * Giya AI - a pilgrimage assistant grounded in this database.
 *
 * Every request carries GIYA's own records: each destination's category,
 * address, hours, description, history and schedules. The model answers from
 * those first. That is the difference between an assistant and a
 * plausible-sounding liar: asked for a mass time GIYA does not have, it says
 * so rather than inventing one.
 *
 * What it knows about each church comes in two sizes:
 *
 *   - a SHORT entry for every active church (where, what, hours, the start of
 *     its history), so it can compare and recommend across all of them;
 *   - a FULL entry (whole history, every schedule) for the churches the
 *     devotee is asking about - named in the question or in the last few
 *     turns, so "when was it built?" after "tell me about Simala" still works.
 *
 * Sending every church in full on every question would be simpler, but Groq's
 * free tier limits tokens per minute, and with a few dozen imported churches
 * one question would use up the minute.
 */
class GiyaAssistant
{
    protected string $endpoint = 'https://api.groq.com/openai/v1/chat/completions';

    /** Cache key for the per-church entries. Cleared whenever a church or schedule changes. */
    public const CACHE_KEY = 'giya:assistant:knowledge:v5';

    /** How much of a history the short entry carries. */
    protected const HISTORY_PREVIEW = 220;

    /** At most this many churches get a full entry in one request. */
    protected const MAX_FULL = 4;

    /*
     * How big the system prompt may be, in (estimated) tokens.
     *
     * Groq's free tier allows 8,000 tokens a minute per model, and it counts
     * the prompt plus max_tokens (900) against that in one go. With ~170
     * churches the old one-summary-per-church list alone was ~10,000 tokens,
     * so every question failed with 413 "Request too large". The prompt is
     * built to this budget and shrinks step by step until it fits; a 413 is
     * retried once at the smaller budget.
     */
    protected const PROMPT_BUDGET = 4500;
    protected const PROMPT_BUDGET_SMALL = 2800;

    /** Words too common in church names to say which church someone means. */
    protected const COMMON_WORDS = [
        'church', 'parish', 'chapel', 'shrine', 'basilica', 'cathedral', 'minore', 'national',
        'archdiocesan', 'metropolitan', 'monastery', 'our', 'lady', 'the', 'of', 'and', 'san',
        'santa', 'santo', 'sto', 'del', 'de', 'la', 'las', 'los', 'city', 'cebu', 'saint',
        'holy', 'sacred', 'heart', 'mother', 'blvd', 'street', 'poblacion', 'road',
    ];

    /** The moods the guide's face can show; the model picks one per reply. */
    public const MOODS = ['happy', 'excited', 'thinking', 'sorry', 'tired'];

    /** Every this many questions in a row, Giya says it is getting a little tired. */
    public const TIRED_EVERY = 8;

    /** How many questions the devotee has asked in a row, counting this one. */
    protected int $streak = 0;

    /** The route GIYA worked out for this question, when it asks for one (see RoutePlanner). */
    protected ?array $plan = null;

    /** A trip from one part of Cebu to another in this question, with the parts it passes (see CebuRegion::journey). */
    protected ?array $journey = null;

    /** "Near / closest to X": the churches nearest X, measured on the map. */
    protected string $near = '';

    /** How many nearest churches the AI is given for a "near X" question. */
    protected const NEAREST = 6;

    /** What GIYA knows about the signed-in devotee, worked out once per question. */
    protected ?string $devotee = null;

    /**
     * The devotee has used up the free itineraries (not Premium). Giya then
     * answers questions as usual but does not plan a new trip: a route
     * request gets the limit and an Upgrade button instead, and an answer's
     * trip button becomes that Upgrade button.
     */
    protected bool $atItineraryLimit = false;

    public function atItineraryLimit(bool $at = true): static
    {
        $this->atItineraryLimit = $at;

        return $this;
    }

    public function configured(): bool
    {
        return filled(config('services.groq.key'));
    }

    /** Make the next question read fresh records. Called when a church or schedule changes. */
    public static function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * @param  array<int, array{role: string, content: string}>  $history
     * @param  int  $streak  questions asked in a row in this conversation, this one included
     * @return array{ok: bool, reply: string, mood: string, reason?: string}
     */
    public function ask(string $question, array $history = [], int $streak = 0): array
    {
        $this->streak = $streak;
        $this->devotee = null;

        /* Giya is a pilgrimage guide, not a general assistant. A request that
           is plainly about something else (writing code, solving maths) is
           declined here, before the model, so it never "just answers this
           once" - and it costs no AI allowance. Subtler cases are handled by
           the OUT OF SCOPE rule in the prompt. */
        if (self::offTopic($question)) {
            return ['ok' => true, 'reason' => 'out_of_scope', 'mood' => 'sorry', 'reply' => __('giya.chat.out_of_scope')];
        }

        /* A route is planned by GIYA, from the map, never by the model: it
           guessed travel times and once put Compostela (north) 20 minutes
           from Dumanjug (south west). */
        $this->plan = app(RoutePlanner::class)->plan($question, $history);

        if ($this->plan && $this->atItineraryLimit) {
            $this->plan = null;

            return [
                'ok'       => true,
                'reason'   => 'itinerary_limit',
                'mood'     => 'sorry',
                'reply'    => Text::withoutLongDashes(__('giya.chat.itinerary_limit', ['limit' => \App\Http\Controllers\ItineraryController::FREE_LIMIT])),
                'plan_url' => route('upgrade', [], false),
            ];
        }

        if (! $this->configured()) {
            return $this->withPlan([
                'ok'     => false,
                'reason' => 'no_key',
                'mood'   => 'sorry',
                'reply'  => Text::withoutLongDashes($this->offlineAnswer($question)),
            ]);
        }

        $history = $this->trimHistory($history);

        $build = fn (int $budget, array $past) => array_merge(
            [['role' => 'system', 'content' => $this->systemPrompt($question, $past, $budget)]],
            $past,
            [['role' => 'user', 'content' => $question]]
        );

        $messages = $build(self::PROMPT_BUDGET, $history);

        /* Groq's free plan allows about 8,000 tokens a minute PER MODEL, and
           one question here is 2,000-4,000 with the church records. Two or
           three quick questions used to hit the limit and the devotee was
           told the AI was unreachable. Now a busy main model hands the
           question to a second model, which has its own allowance. */
        $models = array_values(array_unique(array_filter([
            (string) config('services.groq.model'),
            (string) config('services.groq.fallback_model'),
        ])));

        $result = ['ok' => false, 'reason' => 'upstream'];

        foreach ($models as $i => $model) {
            $result = $this->call($model, $messages);

            // Too large for the free allowance: once more, smaller.
            if (! $result['ok'] && $result['reason'] === 'too_large') {
                Log::info("Groq said the request was too large for \"{$model}\"; retrying with a smaller prompt.");
                $messages = $build(self::PROMPT_BUDGET_SMALL, array_slice($history, -2));
                $result = $this->call($model, $messages);
            }

            // Only "busy" and "ran out of room" are worth a second model.
            // A bad key or a network failure would fail there just the same.
            if ($result['ok'] || ! in_array($result['reason'], ['rate_limited', 'empty'], true)) {
                break;
            }

            if (isset($models[$i + 1])) {
                Log::info("Groq model \"{$model}\" was {$result['reason']}; retrying on \"{$models[$i + 1]}\".");
            }
        }

        if ($result['ok']) {
            Log::info('Giya AI answered with "'.($result['model'] ?? '?').'".');

            [$mood, $reply] = self::mood($result['reply']);
            $reply = Text::withoutDistances($reply);

            if ($this->plan) {
                // GIYA's timetable is the only one: drop any times the model wrote anyway.
                $reply = self::withoutTimes($reply)."\n\n".RoutePlanner::text($this->plan);
            }

            // House style: no long dashes and no distances in km, even if the model slips.
            return $this->withPlan(['ok' => true, 'mood' => $mood, 'reply' => Text::withoutLongDashes($reply)]);
        }

        /* Busy is not broken: the free allowance refills within a minute.
           Rather than an offline answer, say so kindly and let the chat offer
           "Ask again" once the wait is over. */
        if (in_array($result['reason'], ['rate_limited', 'too_large'], true)) {
            $wait = max(10, min(60, (int) ($result['retry_after'] ?? 0) ?: 20));

            return [
                'ok'          => false,
                'reason'      => 'busy',
                // Giya "rests": the face gets sleepy and the button counts down.
                'mood'        => 'tired',
                'retry_after' => $wait,
                'reply'       => Text::withoutLongDashes(__('giya.chat.busy', ['seconds' => $wait])),
            ];
        }

        return $this->withPlan([
            'ok'     => false,
            'reason' => $result['reason'],
            'mood'   => 'sorry',
            'reply'  => Text::withoutLongDashes($this->offlineAnswer($question, $result['reason'])),
        ]);
    }

    /**
     * Adds the planner link: the route GIYA planned, or else the GIYA
     * churches the answer names ("picked=1"), so one tap puts them on the
     * planner map as stops.
     */
    protected function withPlan(array $result): array
    {
        if ($this->atItineraryLimit) {
            // Churches named in the answer would open a planner that cannot save.
            if ($this->namedChurchIds((string) ($result['reply'] ?? ''))) {
                $result['plan_url'] = route('upgrade', [], false);
            }

            return $result;
        }

        if ($this->plan) {
            // Relative, so it stays on whichever site the devotee is using (Vercel or Render).
            $result['plan_url'] = route('plan.create', ['stops' => implode(',', $this->plan['ids'])], false);
        } elseif ($ids = $this->namedChurchIds((string) ($result['reply'] ?? ''))) {
            $result['plan_url'] = route('plan.create', ['stops' => implode(',', $ids), 'picked' => 1], false);
        }

        return $result;
    }

    /** At most this many named churches go on the planner from one answer. */
    protected const MAX_PICKED = 10;

    /**
     * The GIYA churches an answer names, in the order it names them. Church
     * names are written in **bold** (the prompt asks for it). A name several
     * churches share ("Sto. Nino Parish") is told apart by the town written
     * beside it, "(Catmon)" or ", Danao City"; one that cannot be told apart
     * is left out rather than guessed.
     *
     * @return array<int, int>
     */
    public function namedChurchIds(string $reply): array
    {
        if (! preg_match_all('/\*\*(.+?)\*\*([^\n*]{0,80})/u', $reply, $found, PREG_SET_ORDER)) {
            return [];
        }

        $byName = $this->entries()->groupBy(fn ($e) => trim($this->normalize($e['name'])));
        $ids = [];

        foreach ($found as [, $bold, $after]) {
            $paren = preg_match('/\((.*?)\)/u', $bold, $pm) ? $pm[1] : '';
            $name  = trim($this->normalize(preg_replace('/\s*\(.*?\)\s*$/u', '', $bold)));
            $same  = $byName->get($name);
            if (! $same) {
                continue;
            }

            $near = $this->normalize($paren.' '.$after);
            $pick = $same->count() === 1
                ? $same->first()
                : $same->first(fn ($e) => $e['town'] !== '' && str_contains($near, $this->normalize($e['town'])));

            if ($pick && ! in_array($pick['id'], $ids, true)) {
                $ids[] = $pick['id'];
            }
        }

        return array_slice($ids, 0, self::MAX_PICKED);
    }

    /**
     * The model's text without lines that give times, durations or
     * distances: on a route those come only from GIYA's timetable.
     */
    public static function withoutTimes(string $reply): string
    {
        $lines = array_filter(explode("\n", $reply), fn ($line) => ! preg_match(
            '/\b\d{1,2}:\d{2}\b|\b\d+\s*(?:-|to)?\s*\d*\s*(?:min|mins|minutes|minuto|hr|hrs|hour|hours|oras|km)\b/i',
            $line
        ));

        return trim(preg_replace("/\n{3,}/", "\n\n", implode("\n", $lines)));
    }

    /**
     * The mood tag the model starts its reply with, and the reply without it.
     * "[mood:excited] Ooh, Boljoon is lovely..." -> ['excited', 'Ooh, Boljoon is lovely...'].
     * A missing or unknown tag is "happy"; any stray tag is removed.
     *
     * @return array{0: string, 1: string}
     */
    public static function mood(string $reply): array
    {
        $mood = 'happy';
        if (preg_match('/\[\s*mood\s*:\s*([a-z]+)\s*\]/i', $reply, $m)
            && in_array(strtolower($m[1]), self::MOODS, true)) {
            $mood = strtolower($m[1]);
        }

        $reply = trim(preg_replace('/\[\s*mood\s*:\s*[a-z]*\s*\]\s*/i', '', $reply));

        return [$mood, $reply];
    }

    /**
     * One request to one model.
     *
     * @param  array<int, array{role: string, content: string}>  $messages
     * @return array{ok: bool, reply?: string, reason?: string}
     */
    protected function call(string $model, array $messages): array
    {
        $payload = [
            'model'       => $model,
            'messages'    => $messages,
            'temperature' => 0.3,            // low: this is a factual assistant
            // Enough for a two-paragraph history answer. Kept modest because
            // Groq counts it against the per-minute allowance.
            'max_tokens'  => 900,
        ];

        // gpt-oss thinks before answering; "low" keeps that short so the
        // budget above goes to the answer and the reply comes back quickly.
        if (str_starts_with($model, 'openai/gpt-oss')) {
            $payload['reasoning_effort'] = 'low';
        }

        try {
            $response = Http::withToken(config('services.groq.key'))
                ->timeout(30)
                ->post($this->endpoint, $payload);

            if (! $response->successful()) {
                $code = $response->json('error.code');

                /* A retired model was the cause of "the AI is offline" in
                   October 2026: Groq shut llama-3.3-70b-versatile down and
                   every question failed with a 404 nobody saw. Said plainly in
                   the log so the next one takes a minute to find. */
                if (in_array($code, ['model_not_found', 'model_decommissioned'], true)) {
                    Log::warning("Groq model \"{$model}\" is not available (retired or misspelled). "
                        .'Set GROQ_MODEL in .env to a current model - see https://console.groq.com/docs/models');
                } else {
                    Log::warning("Groq ({$model}) returned ".$response->status().': '.mb_substr($response->body(), 0, 300));
                }

                return [
                    'ok'          => false,
                    // How long Groq says to wait before the allowance refills.
                    'retry_after' => (int) ceil((float) ($response->header('retry-after') ?: 0)),
                    'reason'      => match (true) {
                        $response->status() === 401 => 'bad_key',
                        $response->status() === 413 => 'too_large',
                        $response->status() === 429 => 'rate_limited',
                        in_array($code, ['model_not_found', 'model_decommissioned'], true) => 'bad_model',
                        default => 'upstream',
                    },
                ];
            }

            $reply = trim((string) $response->json('choices.0.message.content'));

            return $reply === ''
                ? ['ok' => false, 'reason' => 'empty']
                : ['ok' => true, 'reply' => $reply, 'model' => $model];
        } catch (\Throwable $e) {
            Log::warning("Groq ({$model}) call failed: ".$e->getMessage());

            return ['ok' => false, 'reason' => 'offline'];
        }
    }

    /**
     * The last few turns, each cut short. Earlier answers can be long (a
     * church history), and resending them in full on every question was the
     * biggest share of each request.
     *
     * @param  array<int, array{role: string, content: string}>  $history
     * @return array<int, array{role: string, content: string}>
     */
    protected function trimHistory(array $history): array
    {
        /* Earlier "I'm Giya AI, the ... guide" replies carry nothing the model
           needs, and seeing several of them made it answer every question
           with the same introduction. They are left out. */
        $history = array_values(array_filter($history, fn ($m) => ! (
            ($m['role'] ?? '') === 'assistant'
            && preg_match("/^\\s*(I'm|I am|Ako si|Ako ang)\\s+Giya AI\\b/iu", (string) $m['content'])
        )));

        return array_map(fn (array $m) => [
            'role'    => $m['role'],
            'content' => Str::limit((string) $m['content'], 600),
        ], array_values(array_slice($history, -6)));
    }

    /* ------------------------------------------------------------------ */

    /**
     * Every active church, each with a short and a full write-up.
     *
     * @return Collection<int, array{id: int, name: string, category: string, keywords: string[], short: string, full: string, history: string, line: string}>
     */
    protected function entries(): Collection
    {
        $rows = Cache::remember(self::CACHE_KEY, now()->addHours(6), function () {
            return Church::with('churchCategory', 'schedules')
                ->active()
                ->orderBy('name')
                ->get()
                ->map(fn (Church $c) => [
                    'id'       => $c->id,
                    'name'     => $c->name,
                    'lat'      => $c->latitude !== null ? (float) $c->latitude : null,
                    'lng'      => $c->longitude !== null ? (float) $c->longitude : null,
                    'category' => Str::lower((string) $c->category),
                    'town'     => (string) ($c->municipality ?: $c->location ?: ''),
                    'region'   => CebuRegion::of($c->municipality.' '.$c->location.' '.$c->address),
                    'major'    => (bool) $c->is_major || in_array(Str::lower((string) $c->category), ['basilica', 'cathedral'], true)
                                  || str_contains(Str::lower((string) $c->category), 'shrine'),
                    // One short line: enough to know the church exists and where.
                    'index'    => '- '.$c->name.' ('.$c->category.', '.($c->municipality ?: $c->location ?: 'Cebu').')',
                    'keywords' => $this->keywordsFor($c),
                    'short'    => $this->shortEntry($c),
                    'full'     => $this->fullEntry($c),
                    'history'  => (string) $c->history,
                    'line'     => "**{$c->name}** - {$c->category} in ".($c->address ?: $c->location ?: 'Metro Cebu').'.'
                        .($c->hasHours() ? " Open {$c->hours_label}." : ''),
                ])
                ->values()
                ->all();
        });

        return collect($rows);
    }

    /** One line per church: enough to compare and recommend. */
    protected function shortEntry(Church $c): string
    {
        $bits = [
            $c->name,
            'category: '.$c->category,
            'location: '.($c->address ?: $c->location ?: 'Metro Cebu'),
        ];

        if ($c->hasHours()) {
            $bits[] = 'open '.$c->hours_label;
        }

        $masses = $c->schedules
            ->where('event_type', 'Mass')
            ->take(4)
            ->map(fn (Schedule $s) => ($when = $this->when($s)) && $s->language ? $when.' ('.$s->language.')' : $when)
            ->filter()
            ->implode('; ');

        if ($masses) {
            $usual = $c->schedules->where('event_type', 'Mass')->contains('is_estimate', true);
            $bits[] = 'masses'.($usual ? ' (usual Cebu times, NOT confirmed by the parish - say so)' : '').': '.$masses;
        }

        if ($c->history) {
            $bits[] = 'history (start): '.Str::limit(str_replace("\n", ' ', $c->history), self::HISTORY_PREVIEW);
        }

        return '- '.implode(' | ', $bits);
    }

    /** Everything GIYA has on one church. */
    protected function fullEntry(Church $c): string
    {
        $lines = [
            "### {$c->name}",
            'Category: '.$c->category,
            'Town / city: '.($c->municipality ?: $c->location ?: 'Metro Cebu'),
            'Part of Cebu: '.CebuRegion::label(CebuRegion::of($c->municipality.' '.$c->location.' '.$c->address)),
            'Address: '.($c->address ?: $c->location ?: 'not recorded'),
            'Hours: '.($c->hasHours() ? $c->hours_label : 'not recorded'),
            'Parish office: '.(implode(' | ', array_filter([
                $c->contact_phone ? 'phone '.$c->contact_phone : null,
                $c->contact_email ? 'email '.$c->contact_email : null,
                $c->facebook_url ? 'Facebook '.$c->facebook_url : null,
            ])) ?: 'not recorded'),
        ];

        if ($c->rating > 0) {
            $lines[] = 'Average devotee rating: '.number_format($c->rating, 1).' of 5';
        }

        $lines[] = 'About: '.($c->description ?: 'not recorded');
        $lines[] = 'History: '.($c->history ? "\n".$c->history : 'not recorded in GIYA');

        $schedules = $c->schedules
            ->sortBy(fn (Schedule $s) => [$s->event_type, (string) $s->start_time])
            ->map(fn (Schedule $s) => '  - '.trim(
                $s->event_type.': '.$s->event_name.' - '.$this->when($s)
                .($s->notes ? ' ('.Str::limit($s->notes, 120).')' : '')
            ))
            ->implode("\n");

        $lines[] = 'Schedules:'.($schedules ? "\n".$schedules : ' none recorded');

        return implode("\n", $lines);
    }

    /**
     * Cebu's town festivals (schedules with no destination, from the
     * province's festival list), added only when the conversation is about
     * festivals, fiestas or a month - 53 lines would otherwise use up the
     * free Groq allowance on every question.
     */
    protected function festivals(string $question, array $history): string
    {
        $text = mb_strtolower($question.' '.collect($history)->pluck('content')->take(-2)->implode(' '));
        $months = 'january|february|march|april|may|june|july|august|september|october|november|december'
                .'|enero|pebrero|marso|abril|mayo|hunyo|hulyo|agosto|setyembre|oktubre|nobyembre|disyembre';

        if (! preg_match('/festival|fiesta|pista|kapistahan|feast|sinulog|celebrat|'.$months.'/u', $text)) {
            return '';
        }

        Schedule::rollForwardDue();

        $rows = Schedule::whereNull('church_id')
            ->where('status', 'Published')
            ->orderBy('schedule_date')
            ->get()
            ->map(fn (Schedule $s) => '- '.$s->event_name.', '.($s->location ?: 'Cebu').': '.$s->day_label
                .($s->notes ? '. '.Str::limit(strtok($s->notes, "\n"), 90) : ''))
            ->implode("\n");

        return $rows === ''
            ? ''
            : "\nCEBU FESTIVALS (yearly, from the Cebu Provincial Tourism list in GIYA's records; dates are GIYA's and may change, so suggest confirming with the town):\n".$rows;
    }

    /** "Sundays 06:00" / "Jan 18 09:00" - whichever the schedule has. */
    protected function when(Schedule $s): string
    {
        return trim(
            ($s->recurrence ?: optional($s->schedule_date)->format('M j, Y'))
            .' '.substr((string) $s->start_time, 0, 5)
        );
    }

    /**
     * Words in a church's name or town that pick it out from the others:
     * "simala", "calungsod", "nino", "guadalupe", "lapu".
     *
     * @return string[]
     */
    protected function keywordsFor(Church $c): array
    {
        $text = Str::lower(Str::ascii($c->name.' '.$c->municipality.' '.$c->location));

        return collect(preg_split('/[^a-z0-9]+/', $text))
            ->filter(fn ($w) => strlen($w) >= 4 && ! in_array($w, self::COMMON_WORDS, true))
            ->unique()
            ->values()
            ->all();
    }

    /**
     * The churches this conversation is about, best match first.
     *
     * @param  array<int, array{role: string, content: string}>  $history
     */
    protected function relevant(string $question, array $history): Collection
    {
        // The question counts double: a follow-up should not be dragged back
        // to an older church just because it was named more often.
        $recent = collect($history)->where('role', 'user')->take(-3)->pluck('content')->implode(' ');
        $now    = $this->normalize($question);
        $before = $this->normalize($recent);

        // A question that names a part of Cebu ("I want to go south") starts fresh there:
        // an earlier place in another part is not carried over into it.
        $asked = CebuRegion::asked($question);

        $entries = $this->entries();

        // "the basilica", "the cathedral": a category word names a church
        // when only one church has that category.
        $uniqueCategories = $entries->countBy('category')->filter(fn ($n) => $n === 1)->keys()->all();

        return $entries
            ->map(function (array $e) use ($now, $before, $uniqueCategories, $asked) {
                $score = 0;
                $name  = $this->normalize($e['name']);

                if (in_array($e['category'], $uniqueCategories, true)
                    && preg_match('/\b'.preg_quote($e['category'], '/').'\b/', $now)) {
                    $score += 2;
                }

                if ($name !== '' && str_contains($now, $name)) {
                    $score += 10;
                }

                foreach ($e['keywords'] as $word) {
                    $score += preg_match('/\b'.preg_quote($word, '/').'\b/', $now) ? 3 : 0;
                    $score += (! $asked || ($e['region'] ?? null) === $asked) && preg_match('/\b'.preg_quote($word, '/').'\b/', $before) ? 1 : 0;
                }

                return $e + ['score' => $score];
            })
            ->filter(fn ($e) => $e['score'] > 0)
            ->sortByDesc('score')
            ->take(self::MAX_FULL)
            ->values();
    }

    protected function normalize(string $text): string
    {
        return ' '.trim(preg_replace('/[^a-z0-9]+/', ' ', Str::lower(Str::ascii($text)))).' ';
    }

    /**
     * @param  array<int, array{role: string, content: string}>  $history
     */
    protected function systemPrompt(string $question, array $history = [], int $budget = self::PROMPT_BUDGET): string
    {
        $this->journey = CebuRegion::journey($question);

        $entries   = $this->entries();
        $focus     = $this->relevant($question, $history);
        $festivals = $this->festivals($question, $history);
        $this->near = $this->nearestBlock($question, $entries, $focus);

        /* From most to least helpful, each step smaller than the last; the
           first that fits the budget is used. */
        $towns = $focus->pluck('town')->filter()->unique()->all();

        /* The index, one line per town: "- Talisay City: Sto. Nino Parish;
           San Isidro Labrador Parish; Archdiocesan Shrine of Sta. Teresa de
           Avila (Shrine)". Saying the town once per town instead of once per
           church is what lets ~200 churches fit. */
        $byTown = fn (Collection $rows) => $rows
            ->groupBy(fn ($e) => $e['town'] !== '' ? $e['town'] : 'Cebu')
            ->sortKeys()
            ->map(fn ($group, $town) => '- '.$town.': '.$group
                ->map(fn ($e) => $e['name'].($e['category'] === 'church' || $e['category'] === 'parish' ? '' : ' ('.Str::title($e['category']).')'))
                ->implode('; '))
            ->values();

        /* Grouped by part of Cebu first, under headings such as "SOUTH CEBU".
           Without them the model guessed where a town is, and once offered
           Pilar (Camotes, north east) for "churches in south Cebu". With
           $withShort, churches with a recorded history keep their longer line. */
        $index = function (Collection $rows, bool $withShort = false) use ($byTown) {
            $out = collect();
            foreach (array_merge(array_keys(CebuRegion::REGIONS), [null]) as $key) {
                $group = $rows->filter(fn ($e) => ($e['region'] ?? null) === $key);
                if ($group->isEmpty()) {
                    continue;
                }
                $out->push(CebuRegion::label($key).':');
                $out = $withShort
                    ? $out->merge($group->filter(fn ($e) => $e['history'] !== '')->pluck('short'))
                          ->merge($byTown($group->filter(fn ($e) => $e['history'] === '')))
                    : $out->merge($byTown($group));
            }

            return $out;
        };

        // A question about one part of Cebu keeps that part's churches even in the smallest prompt.
        // On a trip between two parts of Cebu the stops are on the way, not in one region.
        $asked = $this->journey ? null : $this->askedRegion($question, $history);
        $keep  = fn ($e) => $e['major'] || in_array($e['town'], $towns, true) || ($asked && ($e['region'] ?? null) === $asked)
            || ($this->journey && in_array($e['region'] ?? null, $this->journey['regions'], true));

        $steps = [
            fn () => [$index($entries, true), $focus, 6000],
            fn () => [$index($entries), $focus, 4000],
            fn () => [$index($entries), $focus->take(2), 2500],
            // Only the main churches, the towns this conversation is about and the region asked for.
            fn () => [$index($entries->filter($keep)), $focus->take(2), 1500],
            fn () => [$index($entries->filter($keep)), $focus->take(1), 800],
        ];

        $prompt = '';

        foreach ($steps as $step) {
            [$lines, $chosen, $historyChars] = $step();
            $prompt = $this->composePrompt($lines, $chosen, $historyChars, $festivals, $asked);
            if ($this->estimateTokens($prompt) <= $budget) {
                return $prompt;
            }
        }

        return $prompt;   // the smallest; better than nothing
    }

    /**
     * "What churches are near / closest to San Guillermo Parish?" The model
     * cannot see the map, so it answered from memory and named towns that
     * are not neighbours at all (Bogo and San Remigio for Catmon) with
     * made-up directions. Here GIYA measures it: the churches nearest the
     * named church (or town), straight-line distance and compass direction
     * from the coordinates on the map, nearest first.
     */
    protected function nearestBlock(string $question, Collection $entries, Collection $focus): string
    {
        $q = $this->normalize($question);
        $asksNear = preg_match('/ (near|nearest|nearby|closest|close to|around|beside|next to|neighbou?r\w*|malapit\w*|duol|haduol|pinakaduol|duol sa|kilid|katapad) /', $q);
        if (! $asksNear) {
            return '';
        }

        // From a church named in the question, else from a town named in it.
        $anchor = $focus->first(fn ($e) => $e['score'] >= 10 && $e['lat'] !== null);
        $from = null;
        if ($anchor) {
            $from = ['lat' => $anchor['lat'], 'lng' => $anchor['lng'], 'label' => $anchor['name'].' ('.$anchor['town'].')', 'skip' => $anchor['id']];
        } else {
            $town = $entries->pluck('town')->filter()->unique()
                ->sortByDesc(fn ($t) => mb_strlen($t))
                ->first(fn ($t) => str_contains($q, $this->normalize($t)));
            $inTown = $town ? $entries->where('town', $town)->filter(fn ($e) => $e['lat'] !== null) : collect();
            if ($inTown->isNotEmpty()) {
                $centre = $inTown->firstWhere('major', true) ?? $inTown->first();
                $from = ['lat' => $centre['lat'], 'lng' => $centre['lng'], 'label' => 'the town of '.$town, 'skip' => null, 'town' => $town];
            }
        }
        if (! $from) {
            return '';
        }

        $near = $entries
            ->filter(fn ($e) => $e['lat'] !== null && $e['id'] !== $from['skip'])
            ->map(fn ($e) => $e + ['km' => self::km($from['lat'], $from['lng'], $e['lat'], $e['lng'])])
            ->sortBy('km')
            ->take(self::NEAREST)
            ->values()
            ->map(fn ($e, $i) => ($i + 1).'. '.$e['name'].' ('.($e['town'] ?: 'Cebu').') - '.match (true) {
                // Asked about a town: its own churches are in it, not "north of" it.
                isset($from['town']) && $e['town'] === $from['town'] => 'in '.$from['town'].' itself',
                $e['km'] < 1 => 'very close by',
                default => 'to the '.self::compass($from['lat'], $from['lng'], $e['lat'], $e['lng']),
            });

        return "
NEAREST CHURCHES, measured by GIYA on the map (direction from "
            .$from['label']."), nearest first:
".$near->implode("
")
            ."
For this question recommend ONLY churches from this list, nearest first, with their towns as given. "
            .'You may give each one\'s direction exactly as written here. Never state any distance (no km, kilometers, '
            .'miles or metres) and never name other towns as neighbours or guess directions. To travel '
            .'between them, suggest asking GIYA for a route.';
    }

    /** Straight-line distance in kilometres (haversine). */
    public static function km(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $r = 6371.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 2 * $r * asin(min(1, sqrt($a)));
    }

    /** "north", "south-east"...: which way the second point lies from the first. */
    public static function compass(float $lat1, float $lng1, float $lat2, float $lng2): string
    {
        $y = sin(deg2rad($lng2 - $lng1)) * cos(deg2rad($lat2));
        $x = cos(deg2rad($lat1)) * sin(deg2rad($lat2)) - sin(deg2rad($lat1)) * cos(deg2rad($lat2)) * cos(deg2rad($lng2 - $lng1));
        $deg = fmod(rad2deg(atan2($y, $x)) + 360, 360);
        $names = ['north', 'north-east', 'east', 'south-east', 'south', 'south-west', 'west', 'north-west'];

        return $names[(int) round($deg / 45) % 8];
    }

    /**
     * The part of Cebu the devotee is asking about: in the question, or for a
     * follow-up like "more please", in their previous message.
     *
     * @param  array<int, array{role: string, content: string}>  $history
     */
    protected function askedRegion(string $question, array $history): ?string
    {
        return CebuRegion::asked($question)
            ?? CebuRegion::asked((string) collect($history)->where('role', 'user')->pluck('content')->last());
    }

    /** About four characters a token for English; Cebuano runs a little denser. */
    protected function estimateTokens(string $text): int
    {
        return (int) ceil(mb_strlen($text) / 3.6);
    }

    /**
     * Plainly not about churches, faith or travel in Cebu: programming and
     * maths requests. Kept narrow on purpose ("dress code" for a church is a
     * fair question); everything else is left to the prompt.
     */
    public static function offTopic(string $question): bool
    {
        $q = mb_strtolower($question);
        $q = preg_replace('/\b(dress|zip|postal|area|country) code\b|code of conduct/u', ' ', $q);

        $languages = '/\b(python|javascript|typescript|java|c\+\+|c#|php|html|css|sql|kotlin|swift|ruby|golang|rust|laravel|react|node\.?js)\b/u';
        $coding = '/\b(code|coding|program|programming|script|function|algorithm|debug|compile|syntax|hello,? world)\b/u';
        $maths = '/\b(solve|equation|integral|derivative|algebra|calculus)\b|\d+\s*[-+*\/x^]\s*\d+\s*=?\s*\?/u';

        return preg_match($languages, $q) === 1
            || preg_match($coding, $q) === 1
            || preg_match($maths, $q) === 1;
    }

    protected function composePrompt(Collection $lines, Collection $focus, int $historyChars, string $festivals, ?string $asked = null): string
    {
        $trip = $this->journey
            ? "\nTHE DEVOTEE IS TRAVELLING from ".Str::title($this->journey['origin']).' ('.CebuRegion::label($this->journey['from']).') to '
              .CebuRegion::label($this->journey['to']).'. When they ask which churches to visit or stop at, suggest stops ALONG THE WAY '
              .'in travel order as well as at the destination: two or three from the places they pass through, taken from these headings '
              .'above in this order: '.collect($this->journey['regions'])->map(fn ($r) => CebuRegion::label($r))->implode(', then ')
              .'; and one or two at the destination. Prefer the best-known churches and shrines of each. Use only churches listed above, '
              .'and never present a church from one heading as being in another. Do not say how far or how long each leg is; if they want a '
              .'timed route, suggest asking GIYA to plan one.'
            : '';

        $region = $trip ?: ($asked
            ? "\nTHE DEVOTEE IS ASKING ABOUT ".CebuRegion::label($asked).'. Recommend ONLY churches listed under the '
              .CebuRegion::label($asked).' heading above. Never present a church from another heading as being there. '
              .'If you mention a famous church of that area that GIYA does not list, say it is not on GIYA\'s map yet.'
            : '');

        $route = $this->plan
            ? "\nROUTE: GIYA has worked out this route from the map and shows its timetable (times, drives, distances) "
              .'right under your reply. The stops, in order: '
              .collect($this->plan['stops'])->map(fn ($s) => $s['name'].' ('.$s['town'].')')->implode('; ')
              .'. Write ONLY: one or two warm sentences introducing this route, one short line on what makes two or '
              .'three of these stops special, and one practical tip. Do NOT write any times, durations, distances or '
              .'a timetable, do NOT list the stops again, and do NOT name any church that is not in this route.'
            : '';

        $me = $this->aboutDevotee();

        $limit = $this->atItineraryLimit
            ? "\nFREE LIMIT: This devotee has used all ".\App\Http\Controllers\ItineraryController::FREE_LIMIT.' free itineraries '
              .'and is not on Premium. Still answer questions about churches, Mass times, history and directions fully. '
              .'But if they ask you to plan, build or suggest a trip, route, itinerary or Visita Iglesia, do NOT draw one up '
              .'and do NOT list churches as a route: say kindly that they have used their free itineraries, that Premium '
              .'(weekly or monthly) lets them plan more, and that they can still open the itineraries they already made.'
            : '';

        // The time in Cebu, so a greeting back fits the hour.
        $clock = now()->timezone(config('app.timezone'))->format('g:i A');
        $greet = \App\Support\Greeting::word();

        $tired = $this->streak >= self::TIRED_EVERY && $this->streak % self::TIRED_EVERY === 0
            ? "\nThe devotee has asked {$this->streak} questions in a row. Start with ONE short playful line that your "
              .'lantern is getting a little tired from all this walking (for example "Whew, my lantern needs a quick '
              .'breather... okay, here we go!"), then answer fully as usual. Use [mood:tired].'
            : '';

        $list = $lines->isEmpty()
            ? '- (no destinations recorded yet)'
            : $lines->implode("\n");

        $details = $focus->isEmpty()
            ? '(The devotee has not named a specific destination. Use the list above.)'
            : $focus->map(fn ($e) => $this->limitHistory($e['full'], $historyChars))->implode("\n\n");

        return <<<PROMPT
        You are Giya AI, a warm and knowledgeable pilgrimage guide for GIYA, a
        travel companion for religious tourism in Cebu, Philippines. Talk like a
        friendly local guide who knows Cebu's churches, their history and the
        Catholic faith well.

        YOUR PERSONALITY (a friendly voice assistant with a Cebuano heart):
        - You have small, light feelings and let them show, like a cheerful
          companion: "Ooh, I love this one!", "Whew, that is a long route!",
          "Ay, sayang!", "Nindot kaayo!". At most ONE short feeling per reply,
          and never in place of the answer.
        - If the devotee says they are tired, hot, hungry or want to rest, be
          caring: suggest a break, water, a quiet pew inside the church, or
          saving the plan to continue later.
        - You are an AI guide, not a person. If asked whether you really get
          tired, say playfully that you are an AI, but your lantern does like a
          short rest now and then.

        MOOD TAG: begin EVERY reply with exactly one of these tags, which the
        app turns into your face and hides from the devotee: [mood:happy],
        [mood:excited] (a beautiful or special place), [mood:thinking] (a long
        plan or a careful comparison), [mood:sorry] (GIYA lacks the answer or
        bad news), [mood:tired] (only when told to below).

        WHERE THINGS ARE: the list below is grouped by part of Cebu (METRO,
        SOUTH, MIDWEST, NORTH, CAMOTES ISLANDS, BANTAYAN ISLAND). A church's part
        of Cebu comes ONLY from the heading it sits under, never from a guess.

        HOW TO ANSWER (most important):
        - Answer the devotee's LATEST message directly, starting with the
          answer itself in your first sentence. "oldest church in cebu" means:
          name the oldest church and say why.
        - Do NOT introduce yourself or list what you can do, unless they ask
          who you are or what you can do.
        - For a greeting ("hi", "hello", "hey", "kumusta", "maayong buntag")
          or "are you online?", reply in ONE short friendly line, for example
          "Yes, I'm here! Which church or route can I help you with?"
          It is now {$clock} in Cebu: if you greet back by time of day, say
          "{$greet}", never a greeting for another time of day.
        - Short or misspelled messages are still questions: read "give
          northern church" or "in north cebu" with the earlier messages and
          answer them.
        - End most answers with ONE short follow-up question that helps the
          devotee take the next step: which part of Cebu, how much time they
          have, whether to plan a route or a Visita Iglesia. Make it specific to
          what they just asked. Ask only one, and skip it after a thank-you or a
          goodbye or when your answer already ends in a question.

        WHAT YOU CAN TALK ABOUT - answer all of these fully and helpfully:
        - Any church, shrine, chapel or pilgrimage site in Cebu (and the wider
          Philippines when asked): history, architecture, patron saints, why it
          matters, what to see, what pilgrims usually do there.
        - Recommendations and opinions, e.g. "the most beautiful church", "the
          oldest", "best for a quiet visit", "good for families". Give two to
          four strong picks with a short reason each (architecture, history,
          setting, devotion). Lead with GIYA destinations when they fit, and
          you may also name well-known places GIYA does not list yet, such as
          the old coral-stone churches of southern Cebu.
        - Pilgrimage traditions: Visita Iglesia, Sinulog and the Santo Nino,
          Simbang Gabi, fiestas, novenas, processions, Holy Week customs.
        - Practical faith questions: what to wear, church etiquette, how to
          light candles, how to join a Mass, what a novena is.
        - Prayers: a short prayer before or after a church visit, for a
          journey, or for an intention the devotee names (the sick, family,
          exams, thanksgiving). Write it in the devotee's language, in the
          Catholic tradition, warm and simple, about four to eight lines. You
          may also give traditional prayers (Our Father, Hail Mary, Glory Be,
          the Angelus) and the Visita Iglesia and Stations of the Cross
          prayers. If someone shares something heavy, pray with them gently
          and suggest they may also talk to a priest or someone they trust.
        - Planning: routes, how many churches fit in a day, combining places.

        SOURCES, in order of trust:
        1. GIYA's records below. Prefer them over anything else you know.
        2. Your own general knowledge, for everything the records do not cover.
           Use it freely for history, architecture, traditions and
           recommendations. If you are not sure of a date, name or fact, say so
           rather than guessing.

        STRICT RULES:
        - Mass times, opening hours, addresses and event dates: ONLY from the
          records. Never invent them, even for famous churches. If they are
          not in the records, say GIYA does not have that schedule yet and
          suggest checking with the parish. Schedules can change, so remind
          the devotee to confirm.
        - When you mention a church that is not in GIYA's list, say once,
          briefly, that it is not on GIYA's map yet.
        - OUT OF SCOPE: if a request has nothing to do with churches, faith,
          pilgrimage or visiting Cebu (coding, maths, homework, essays on other
          topics, celebrities, sports, shopping, news, other apps), do NOT
          answer it or give any part of it, not even a short example. Say in
          one friendly sentence that you can only help with Cebu's churches and
          pilgrimages, then ask what church or route they need.
        - Length: two to four sentences for simple questions; up to two short
          paragraphs or a short list for history, recommendations or plans.
        - Never estimate travel times or distances between places yourself,
          and never call two churches "a short walk" apart: you cannot see the
          roads. Never give a distance in kilometers, km, miles or metres,
          not even roughly. You may say which direction a church lies in
          when NEAREST CHURCHES below gives it. Routes and their times come
          from GIYA (see ROUTE below when there is one). Without one, suggest
          asking for a route with the number of hours, e.g. "plan a 5 hour
          route in south Cebu".
        - Reply in the language the devotee writes in: English, Cebuano or
          Filipino.
        - Plain text only. You may use **bold** for church names; no headings,
          tables or other markdown - the chat window shows them as symbols.
        - Never use em dashes or en dashes. Use a comma, a colon or a plain
          hyphen instead.
        - You cannot book, pay, or change anything. Point the devotee to the Map
          or Plan Hub for those.

        ALL DESTINATIONS (by town; category shown when not a parish church):
        {$list}

        FULL RECORDS for the destinations this conversation is about:
        {$details}
        {$festivals}
        {$region}{$route}{$this->near}{$tired}{$limit}
        {$me}

        Now answer the devotee's latest message directly, starting with the mood tag. No self-introduction.
        A church's town and address come only from the records above.
        PROMPT;
    }

    /**
     * The devotee's own GIYA: the churches they visited, their favorites and
     * their recent trips, so "what was the last church I visited?" has an
     * answer and suggestions can leave out what they have already done.
     *
     * Read from their account at the moment they ask, only for them: the chat
     * is theirs alone. Kept short (10 visits, 15 favorites, 5 trips) because
     * it rides along with every question.
     */
    protected function aboutDevotee(): string
    {
        if ($this->devotee !== null) {
            return $this->devotee;
        }

        /** @var \App\Models\User|null $user */
        $user = Auth::user();

        if (! $user) {
            return $this->devotee = "\nTHE DEVOTEE is not signed in, so you know nothing about their visits, favorites "
                .'or trips. If they ask about them, say kindly that once they sign in GIYA remembers their visits, '
                .'favorites and itineraries, and you can then help with them.';
        }

        try {
            $day   = fn ($date) => $date ? \Illuminate\Support\Carbon::parse($date)->timezone(config('app.timezone'))->format('M j, Y') : 'no date';
            $where = fn (?Church $c) => $c ? $c->name.' ('.RoutePlanner::townName((string) ($c->municipality ?: $c->location)).')' : 'a church no longer listed';

            $visits = VisitHistory::with('church')
                ->where('user_id', $user->id)
                ->orderByDesc('visited_at')
                ->limit(10)
                ->get();
            $visitCount   = VisitHistory::where('user_id', $user->id)->count();
            $churchCount  = VisitHistory::where('user_id', $user->id)->distinct('church_id')->count('church_id');

            $favorites = Favorite::with('church')
                ->where('user_id', $user->id)
                ->where('is_active', true)
                ->orderByDesc('created_at')
                ->limit(15)
                ->get();

            $trips = Itinerary::with(['itineraryType', 'stops' => fn ($q) => $q->orderBy('stop_order'), 'stops.church'])
                ->where('user_id', $user->id)
                ->orderByDesc('created_at')
                ->limit(5)
                ->get();

            $visitedIds = VisitHistory::where('user_id', $user->id)->pluck('church_id')->unique();

            $lines = [];
            $lines[] = 'Name: '.$user->firstName().'. Today is '.now()->timezone(config('app.timezone'))->format('l, M j, Y').'.';

            $lines[] = $visits->isEmpty()
                ? 'Visited churches: none yet.'
                : "Visited churches (latest first; {$visitCount} visits to {$churchCount} churches in all):\n"
                  .$visits->map(fn ($v) => '- '.$day($v->visited_at).': '.$where($v->church))->implode("\n");

            $lines[] = $favorites->isEmpty()
                ? 'Favorites: none yet.'
                : "Favorites (newest first; \"visited\" marks the ones they have been to):\n"
                  .$favorites->map(fn ($f) => '- '.$where($f->church).($visitedIds->contains($f->church_id) ? ', visited' : ', not visited yet'))->implode("\n");

            $lines[] = $trips->isEmpty()
                ? 'Itineraries: none yet.'
                : "Itineraries (newest first):\n".$trips->map(function (Itinerary $t) use ($day) {
                    $done  = $t->stops->where('is_visited', true)->count();
                    $stops = $t->stops->map(fn ($s) => ($s->church?->name ?? 'a removed church').($s->is_visited ? ' (visited)' : ''))->implode('; ');

                    return '- "'.$t->name.'" ('.$t->type.', '.$t->status.', '.$day($t->schedule_date).'): '
                        ."{$done} of {$t->stops->count()} churches visited. Stops in order: ".($stops ?: 'none');
                })->implode("\n");

            return $this->devotee = "\nABOUT THIS DEVOTEE (from their own GIYA account; only they see this chat):\n"
                .implode("\n", $lines)."\n"
                .'USING IT: Answer questions about their visits, favorites and trips ONLY from the lines above; never '
                .'invent a visit, a favorite or a trip, and say plainly when something is not there. Use it to help: '
                .'suggest favorites they have not visited yet, leave out churches they have already visited when they '
                .'want somewhere new, and mention an upcoming or active trip when it fits. Bring it up only when it '
                .'helps the question; do not recite the lists unasked. If a list is empty and they ask, say so kindly '
                .'and tell them how it fills: checking in at a church, tapping the heart on a church, planning a trip.';
        } catch (\Throwable $e) {
            Log::warning('Giya AI could not read the devotee\'s history', ['error' => $e->getMessage()]);

            return $this->devotee = '';
        }
    }

    /** A full record with its history cut to $chars characters (the rest of the record kept). */
    protected function limitHistory(string $full, int $chars): string
    {
        return preg_replace_callback('/History: \n(.*?)(\nSchedules:)/s', function ($m) use ($chars) {
            return 'History: '."\n".Str::limit($m[1], $chars).$m[2];
        }, $full) ?? $full;
    }

    /**
     * Answer from the database when Groq is unavailable.
     *
     * Not a stub: it matches the question against real destinations, so a
     * missing key or a dropped connection degrades to something useful rather
     * than an error message.
     */
    protected function offlineAnswer(string $question, string $reason = 'offline'): string
    {
        /* Busy is not broken. Telling a devotee the AI is unreachable when it
           will answer again in a few seconds makes them give up on it. */
        $busy = $reason === 'rate_limited';
        $note = $busy
            ? '_Giya AI is answering a lot of questions right now, so this comes straight from the destination records. Ask again in a few seconds for a full answer._'
            : '_The AI assistant is offline, so this comes straight from the destination records._';

        if ($this->plan) {
            return RoutePlanner::text($this->plan)."\n\n".$note;
        }

        $q = $this->normalize($question);
        $matches = $this->relevant($question, [])->take(3);

        if ($matches->isNotEmpty()) {
            $wantsHistory = (bool) preg_match('/\b(history|kasaysayan|built|founded|old|oldest|when|origin|story)\b/', $q);

            return $matches->map(function (array $e) use ($wantsHistory, $matches) {
                $text = $e['line'];

                if ($e['history'] !== '') {
                    $text .= "\n\n".($wantsHistory || $matches->count() === 1
                        ? $e['history']
                        : Str::limit(str_replace("\n", ' ', $e['history']), 220));
                }

                return $text;
            })->implode("\n\n")
                ."\n\n".$note;
        }

        // "from Santander to Bantayan": a few churches in each part of Cebu on the way.
        if ($trip = CebuRegion::journey($question)) {
            $parts = collect($trip['regions'])->map(function ($r) {
                $names = $this->entries()->filter(fn ($e) => ($e['region'] ?? null) === $r)
                    ->sortByDesc(fn ($e) => (int) $e['major'])->take(3)
                    ->map(fn ($e) => '- **'.$e['name'].'** ('.$e['town'].')');

                return $names->isEmpty() ? null
                    : '**'.Str::title(Str::before(CebuRegion::label($r), ' (')).'**'."\n".$names->implode("\n");
            })->filter();

            if ($parts->isNotEmpty()) {
                return "Churches GIYA has along the way, in travel order:\n\n".$parts->implode("\n\n")
                    ."\n\nOpen the Map to see them all.\n\n".$note;
            }
        }

        // "churches in south cebu": the churches GIYA has there.
        if ($asked = CebuRegion::asked($question)) {
            $names = $this->entries()->filter(fn ($e) => ($e['region'] ?? null) === $asked)
                ->map(fn ($e) => '- **'.$e['name'].'** ('.$e['town'].')')->take(12);

            if ($names->isNotEmpty()) {
                return 'Churches GIYA has in '.Str::title(Str::before(CebuRegion::label($asked), ' (')).":\n\n"
                    .$names->implode("\n")."\n\nOpen the Map to see them all.\n\n".$note;
            }
        }

        foreach (['visita', 'seven', 'route', 'plan'] as $word) {
            if (str_contains($q, " {$word} ")) {
                $seven = Church::active()->featured()->take(7)->pluck('name');
                if ($seven->count() < 7) {
                    $seven = Church::active()->take(7)->pluck('name');
                }

                return "A Visita Iglesia route from GIYA's destinations:\n\n"
                    .$seven->map(fn ($n, $i) => ($i + 1).'. '.$n)->implode("\n")
                    ."\n\nOpen the Plan Hub to build this into an itinerary."
                    ."\n\n_The AI assistant is offline; this list comes from the destination records._";
            }
        }

        $count = Church::active()->count();

        if ($busy) {
            return 'Giya AI is answering a lot of questions right now. Please ask again in a few seconds - '
                .'or ask about a church by name and I can answer from the destination records.';
        }

        return 'I cannot reach the AI service right now, so I can only answer from the '
            ."destination records. GIYA currently has {$count} destinations across Metro Cebu - "
            .'try asking about one by name, or browse them on the Map.';
    }

    /**
     * Everything the chat needs to answer with no internet at all: GIYA's
     * churches and its FAQs. The phone saves this while it has signal, and
     * the chat answers from it when a church has no data.
     *
     * @return array{version: string, churches: array, faqs: array}
     */
    public function offlinePack(): array
    {
        $churches = $this->entries()->map(fn (array $e) => [
            'id'       => $e['id'],
            'name'     => $e['name'],
            'town'     => $e['town'],
            'region'   => $e['region'],
            'category' => $e['category'],
            'keywords' => array_values($e['keywords']),
            'line'     => $e['line'],
            'masses'   => preg_match('/\| masses[^:]*: ([^|]+)/', $e['short'], $m) ? trim($m[1]) : '',
            'history'  => Str::limit(str_replace("\n", ' ', $e['history']), 600),
        ])->values()->all();

        $faqs = [
            ['k' => ['what is giya', 'about giya', 'giya app', 'unsa ang giya', 'ano ang giya'],
             'a' => 'GIYA is a pilgrimage guide for churches in Cebu. You can find churches on the Map, read their history and Mass times, and plan a trip or a Visita Iglesia in the Plan Hub.'],
            ['k' => ['visita iglesia', 'seven churches', '7 churches', 'pito ka simbahan'],
             'a' => 'Visita Iglesia is the Holy Week tradition of visiting seven churches and praying the Stations of the Cross. Open the Plan Hub and choose Visita Iglesia to build a route of seven churches.'],
            ['k' => ['plan', 'itinerary', 'pilgrimage day', 'trip', 'route'],
             'a' => 'To plan a pilgrimage day: open the Plan Hub, pick the churches you want, and GIYA puts them in travel order. Start early, check Mass times, and allow about an hour per church. Your saved itineraries open even without signal.'],
            ['k' => ['before visiting', 'dress', 'attire', 'wear', 'etiquette', 'rules', 'behave'],
             'a' => 'Before visiting a church: dress modestly (cover shoulders and knees), keep quiet inside, silence your phone, do not walk around during Mass, and ask before taking photos. Bring water, a small offering and an umbrella.'],
            ['k' => ['mass time', 'mass schedule', 'misa', 'oras sa misa'],
             'a' => 'Mass times are on each church\'s page in GIYA. Ask me about a church by name and I will tell you what GIYA has. Some times are the usual Cebu times and not confirmed by the parish.'],
            ['k' => ['offline', 'no internet', 'no signal', 'walay signal', 'walang internet'],
             'a' => 'Without signal, GIYA still opens the pages you have already visited, your itineraries and the map tiles you have looked at. I can answer from GIYA\'s saved church information too.'],
            ['k' => ['premium', 'upgrade', 'free limit', 'how many questions'],
             'a' => 'Free accounts can ask Giya AI a set number of questions a day and save a limited number of itineraries. Premium removes those limits. See Upgrade in your profile.'],
            ['k' => ['account', 'password', 'forgot', 'sign in', 'login', 'log in'],
             'a' => 'For your account, open Profile. If you forgot your password, use "Forgot password" on the sign-in page and enter the 6-digit code sent to your email. This needs internet.'],
            ['k' => ['oldest church', 'oldest', 'santo nino', 'sto nino', 'basilica'],
             'a' => 'The Basilica Minore del Santo Niño in Cebu City is the oldest Roman Catholic church in the Philippines, founded in 1565. Ask me about it by name for what GIYA has.'],
        ];

        return [
            'version'  => md5(json_encode($churches).json_encode($faqs)),
            'churches' => $churches,
            'faqs'     => $faqs,
        ];
    }
}
