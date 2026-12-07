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

            return view('admin.stamps', [
                'type'    => $type,
                'value'   => $value,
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
    public function stampReward(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'type'  => ['required', 'in:'.implode(',', StampReward::TYPES)],
            'value' => ['nullable', 'integer', 'min:1', 'max:90'],
        ]);

        $value = match ($data['type']) {
            'itinerary'     => max(1, min(10, (int) ($data['value'] ?? 1))),
            'discount'      => max(5, min(90, (int) ($data['value'] ?? 20))),
            'premium_week'  => 7,
            'premium_month' => 30,
        };

        SiteSetting::write(['stamp_reward_type' => $data['type'], 'stamp_reward_value' => (string) $value]);

        return redirect()->route('admin.transactions', ['view' => 'stamps'])
            ->with('success', 'Saved. A full card now gives: '.StampReward::describe($data['type'], $value).'.');
    }
}
