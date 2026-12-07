<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SiteSetting;
use App\Models\StampReward;
use App\Models\SubscriptionPlan;
use App\Models\Transaction;
use App\Support\StampCard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TransactionController extends Controller
{
    public function index(Request $request): View
    {
        if ($request->query('view') === 'plans') {
            return view('admin.plans', [
                'plans' => SubscriptionPlan::query()
                    ->withCount([
                        'transactions as paid_count'    => fn ($q) => $q->where('status', 'Paid'),
                        'transactions as pending_count' => fn ($q) => $q->where('status', 'Pending'),
                        'transactions as all_count',
                    ])
                    ->orderByDesc('is_active')->orderBy('price')->get(),
                'min' => PlanController::MIN_PRICE,
                'max' => PlanController::MAX_PRICE,
                'maxDays' => PlanController::MAX_DAYS,
            ]);
        }

        if ($request->query('view') === 'stamps') {
            [$type, $value] = StampCard::reward();
            $ladder = StampCard::ladder();

            return view('admin.stamps', [
                'type'    => $type,
                'value'   => $value,
                'ladder'  => $ladder,
                'ready'   => StampReward::ready(),
                'rewards' => StampReward::ready()
                    ? StampReward::with('user:id,name,email')->orderByDesc('granted_at')->orderByDesc('id')->paginate(15)->withQueryString()
                    : null,
                'counts'  => StampReward::ready() ? [
                    'given'   => StampReward::count(),
                    'pilgrims'=> StampReward::distinct('user_id')->count('user_id'),
                ] : ['given' => 0, 'pilgrims' => 0],
            ]);
        }

        $transactions = Transaction::with('user')
            // when() passes the CONDITION to the callback. Testing a boolean
            // here meant $s was `true` and the filter matched nothing.
            ->when($request->status === 'All' ? null : $request->status,
                fn ($q, $status) => $q->where('status', $status))
            ->orderByDesc('created_at')
            ->paginate($perPage = $this->perPage($request, 10))
            ->withQueryString();

        return view('admin.transactions', [
            'transactions' => $transactions,
            'perPage'      => $perPage,
            'status'       => $request->status ?? 'All',
            'summary'      => [
                'revenue' => (float) Transaction::where('status', 'Paid')->sum('amount'),
                'paid'    => Transaction::where('status', 'Paid')->count(),
                'pending' => Transaction::where('status', 'Pending')->count(),
            ],
        ]);
    }

    /** The reward the next full stamp card gives. Cards already filled keep theirs. */
    /**
     * The reward for each card: Card 1, Card 2, Card 3, and Card 4 and
     * after. Cards already filled keep what they gave.
     */
    public function stampReward(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'levels'           => ['required', 'array', 'size:'.StampCard::LEVELS],
            'levels.*.type'    => ['required', 'in:'.implode(',', StampReward::TYPES)],
            'levels.*.value'   => ['nullable', 'integer', 'min:1', 'max:90'],
            'levels.*.title'   => ['nullable', 'string', 'max:40'],
        ], ['levels.*.title.max' => 'Keep the title under 40 characters.']);

        $ladder = collect(array_values($data['levels']))->map(fn ($r) => StampCard::clean($r))->all();
        SiteSetting::write([
            'stamp_reward_ladder' => json_encode($ladder),
            // Kept for anything that still reads one reward: the first card's.
            'stamp_reward_type'   => $ladder[0]['type'],
            'stamp_reward_value'  => (string) $ladder[0]['value'],
        ]);

        return redirect()->route('admin.transactions', ['view' => 'stamps'])->with('success', 'Saved the rewards for each card.');
    }

    /* ── The Pilgrim Certificate's wording ─────────────────────────────── */

    public function certificate(): View
    {
        return view('admin.certificate', ['tpl' => \App\Support\Certificate::template(), 'sample' => \App\Support\Certificate::sample()]);
    }

    public function saveCertificate(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'heading'    => ['required', 'string', 'max:60'],
            'intro'      => ['required', 'string', 'max:80'],
            'body'       => ['required', 'string', 'max:400'],
            'verse'      => ['nullable', 'string', 'max:200'],
            'verse_ref'  => ['nullable', 'string', 'max:40'],
            'signer'     => ['nullable', 'string', 'max:60'],
            'signer_role'=> ['nullable', 'string', 'max:60'],
        ]);
        \App\Support\Certificate::save($data);

        return redirect()->route('admin.certificate')->with('success', 'Saved. Every certificate, old and new, now shows this wording.');
    }

    /** The certificate as a pilgrim prints it, with sample details. */
    public function certificatePreview(): View
    {
        return view('rewards.certificate', ['c' => \App\Support\Certificate::sample(), 'preview' => true]);
    }
}
