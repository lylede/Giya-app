<?php

namespace App\Http\Controllers;

use App\Models\StampReward;
use App\Support\Certificate;
use Illuminate\View\View;

/** A Pilgrim Certificate from a full stamp card, to print or save as a PDF. */
class CertificateController extends Controller
{
    public function show(StampReward $reward): View
    {
        $user = auth()->user();
        abort_unless($reward->type === 'certificate' && ($reward->user_id === $user->id || $user->isAdmin()), 404);

        return view('rewards.certificate', ['c' => Certificate::for($reward), 'preview' => false]);
    }
}
