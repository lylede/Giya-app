<?php

namespace App\Http\Controllers;

use App\Models\Feedback;
use App\Models\Itinerary;
use App\Models\User;
use App\Models\VisitHistory;
use App\Models\Favorite;
use App\Models\Transaction;
use App\Support\Uploads;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;
use Illuminate\Support\Facades\Storage;

class ProfileController extends Controller
{  public function index(): View
    {
        /** @var \App\Models\User $user */
        $user = Auth::user();

        // In case a visit was recorded somewhere that did not hand out its reward.
        \App\Support\StampLedger::sync($user);

        return view('profile', [
            'user'        => $user,
            // The pilgrim stamp card at the top of Overview.
            'stampCard'   => \App\Support\StampCard::for($user),
            // When their Premium runs out, so the overview can say so rather
            // than only that they have it. Null for a free account.
            'premiumUntil' => Transaction::premiumExpiryByUser([$user->id])[$user->id] ?? null,
            // Includes deleted itineraries: the free tier is three per account
            // for the life of the account, so deleting one does not give the
            // slot back. The list below deliberately excludes them.
            'itinerariesUsed' => Itinerary::countingAgainstFreeLimit($user->id),
            'visits'      => VisitHistory::with('church', 'feedback')
                                ->where('user_id', $user->id)
                                ->orderByDesc('visited_at')->get(),
            'itineraries' => Itinerary::with('itineraryType')
                                ->where('user_id', $user->id)
                                ->orderByDesc('created_at')->get(),
            'favorites'   => Favorite::with('church.churchCategory')
                                ->where('user_id', $user->id)
                                ->where('is_active', true)
                                ->orderByDesc('created_at')->get(),
            'reviewCount' => Feedback::where('user_id', $user->id)->count(),
            'prefs'       => $user->preferencesOrDefault(),
            // The Pilgrim Passport tab: stamps, badges and visit photos.
            'passport'    => [
                'stats'  => \App\Support\PilgrimPassport::stats($user),
                'badges' => \App\Support\PilgrimPassport::badges($user),
                // Every kept stamp (trips, events, Mass) and the trips under way.
                'ledger' => \App\Support\StampLedger::stamps($user->id)->load('church'),
                // Trips under way, and trips finished this week that have not
                // given their stamps yet (a quest missing), so the pilgrim sees why.
                'trips'  => \App\Models\Itinerary::where('user_id', $user->id)
                    ->where(fn ($q) => $q->where('status', 'Active')
                        ->orWhere(fn ($q) => $q->where('status', 'Completed')
                            ->where('updated_at', '>=', now()->subWeek())
                            ->whereNotIn('id', \App\Models\CardStamp::where('user_id', $user->id)->where('source', 'trip')->select('source_id'))))
                    ->latest('updated_at')->limit(3)->get()
                    ->map(fn ($t) => ['trip' => $t, 'status' => \App\Support\StampLedger::tripStatus($t)]),
                // Events running now (a scavenger hunt, a selfie with the priest) and those finished.
                // What full cards gave: certificates to print, titles, Premium.
                'rewards'    => \App\Models\StampReward::ready()
                    ? \App\Models\StampReward::where('user_id', $user->id)->whereNotNull('card_number')->latest('granted_at')->latest('id')->get()
                    : collect(),
                // Every card stamp, removed ones too, newest first: the stamp history.
                'history'    => \App\Support\StampLedger::ready()
                    ? \App\Models\CardStamp::with('church')->where('user_id', $user->id)->latest('earned_at')->latest('id')->limit(60)->get()
                    : collect(),
                // What is waiting for an administrator, or was sent back.
                'submissions' => collect()
                    ->concat(\App\Support\PassportEvents::ready()
                        ? \App\Models\PassportEventCompletion::with('event')->where('user_id', $user->id)
                            ->whereIn('status', ['Pending', 'Rejected'])->latest('completed_at')->get()->filter(fn ($c) => $c->event)
                            ->map(fn ($c) => ['kind' => 'event', 'state' => $c->status, 'title' => $c->event->title, 'note' => $c->review_note,
                                'url' => route('passport.event', $c->event), 'at' => $c->completed_at])
                        : [])
                    ->concat(\Illuminate\Support\Facades\Schema::hasTable('trip_stories')
                        ? \App\Models\TripStory::where('user_id', $user->id)->whereIn('status', ['Pending', 'Rejected'])->latest('updated_at')->get()
                            ->map(fn ($st) => ['kind' => 'story', 'state' => $st->status, 'title' => $st->title, 'note' => null,
                                'url' => route('plan.story', $st->itinerary_id), 'at' => $st->updated_at])
                        : [])
                    ->values(),
                'events'     => \App\Support\PassportEvents::running($user),
                'eventsDone' => \App\Support\PassportEvents::finished($user),
                'photos' => \App\Support\PassportBook::ready()
                    ? \App\Models\PassportBadge::with('church')->where('user_id', $user->id)
                        ->whereNotNull('photo_url')->latest('completed_at')->limit(60)->get()
                    : collect(),
            ],
        ]);
    }


    /** A pilgrim removes one of their visit photos; the quest stays done. */
    public function removePhoto(\App\Models\PassportBadge $photo): RedirectResponse
    {
        abort_unless($photo->user_id === Auth::id(), 404);
        \App\Support\VisitPhotos::remove($photo);

        return redirect()->route('profile', ['tab' => 'stamps'])->withFragment('ppPhotos')->with('success', __('giya.photos.removed_own'));
    }

    public function update(Request $request): RedirectResponse
    {
        /** @var \App\Models\User $user */
        $user = Auth::user();

        $data = $request->validate([
            'name'   => ['required', 'string', 'max:100'],
            'email'  => ['required', 'email', 'max:150', 'unique:devotees,email,' . $user->id],
            'avatar' => ['nullable', 'image', 'mimes:jpeg,jpg,png,webp', 'max:2048'],
        ], [
            'email.unique' => 'That email address is already in use by another account.',
            'avatar.image' => 'Choose an image file (JPG, PNG, or WEBP).',
            'avatar.max'   => 'Keep the photo under 2 MB.',
        ]);

        $changes = [
            'name'       => $data['name'],
            'email'      => $data['email'],
            'updated_at' => now(),
        ];

        if ($request->hasFile('avatar')) {
            $file = $request->file('avatar');

            try {
                Uploads::ensureStorable();
            } catch (\RuntimeException $e) {
                return back()->withInput()->withErrors(['avatar' => 'Photo uploads are not available right now - please tell the admin.']);
            }

            if (Uploads::cloud()) {
                // Hosted app: the local disk is wiped on restart, so Supabase.
                try {
                    $changes['avatar_url'] = Uploads::put($file, 'avatars/'.Uploads::freshName('user-'.$user->id, $file));
                } catch (\RuntimeException $e) {
                    return back()->withInput()->withErrors(['avatar' => 'The photo could not be uploaded - please try again.']);
                }
            } else {
                $changes['avatar_url'] = 'storage/' . $file->store('avatars', 'public');
            }

            // Drop the old file so uploads don't pile up.
            $this->deleteAvatarFile($user->avatar_url);
        }

        // A new email address has to be confirmed again (when that is switched on).
        $newEmail = strcasecmp($data['email'], $user->email) !== 0;
        if ($newEmail && \App\Actions\Auth\EmailVerification::enabled()) {
            $changes['email_verified_at'] = null;
        }

        User::where('id', $user->id)->update($changes);

        if ($newEmail && \App\Actions\Auth\EmailVerification::enabled()) {
            app(\App\Actions\Auth\EmailVerification::class)->send($user->fresh());

            return redirect()->route('verification.notice')->with('success', __('giya.verify.sent'));
        }

        return redirect()->route('profile')->with('success', 'Profile updated successfully.');
    }

    public function removeAvatar(): RedirectResponse
    {
        /** @var \App\Models\User $user */
        $user = Auth::user();

        $this->deleteAvatarFile($user->avatar_url);

        User::where('id', $user->id)->update(['avatar_url' => null, 'updated_at' => now()]);

        return redirect()->route('profile')->with('success', 'Photo removed.');
    }

    /**
     * Delete my account (Data Privacy Act, RA 10173: the right to erasure).
     * Asks for the password again. Everything linked to the account goes
     * with it (itineraries, visits, reviews, chats, notifications,
     * preferences, payments): the database deletes those rows in cascade.
     * An admin cannot delete their own account here, so GIYA is never left
     * without one; another admin removes it from User Management.
     */
    public function destroy(Request $request): RedirectResponse
    {
        /** @var \App\Models\User $user */
        $user = Auth::user();

        if ($user->isAdmin()) {
            return redirect()->route('profile', ['tab' => 'preferences'])
                ->with('error', __('giya.profile.delete_admin'));
        }

        $request->validateWithBag('deleteAccount', [
            'password' => ['required', 'string'],
        ]);

        if (! Hash::check($request->input('password'), $user->password_hash)) {
            return redirect()->route('profile', ['tab' => 'preferences'])
                ->withErrors(['password' => __('giya.profile.delete_wrong_pw')], 'deleteAccount');
        }

        // The free itineraries are per person, not per account: remember how
        // many were used (by a hash of the email) before everything is erased.
        \App\Models\DeletedAccountUsage::remember(
            $user->email,
            \App\Models\Itinerary::countingAgainstFreeLimit($user->id)
        );

        $this->deleteAvatarFile($user->avatar_url);

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        User::whereKey($user->id)->delete();

        return redirect()->route('root')->with('success', __('giya.profile.deleted'));
    }

    /** Remove an avatar this app stored, locally or in Supabase. */
    private function deleteAvatarFile(?string $url): void
    {
        if (Uploads::owns($url)) {
            Uploads::delete($url);
        } elseif ($url && ! str_starts_with($url, 'http')) {
            Storage::disk('public')->delete(str_replace('storage/', '', $url));
        }
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        /** @var \App\Models\User $user */
        $user = Auth::user();

        $request->validate([
            'current_password' => ['required', 'string'],
            'password'         => ['required', 'confirmed', Password::defaults()],
        ], [
            'password.confirmed' => 'Passwords do not match.',
        ]);

        if (! Hash::check($request->current_password, $user->password_hash)) {
            return back()->withErrors(['current_password' => 'Your current password is incorrect.']);
        }

        User::where('id', $user->id)->update([
            'password_hash' => Hash::make($request->password),
            'updated_at'    => now(),
        ]);

        // Anyone else signed in with the old password is signed out; this
        // browser stays signed in.
        $user->endOtherSessions($request->session()->getId());

        return redirect()->route('profile')->with('success', 'Password changed successfully.');
    }
    /**
     * Save a single preference as soon as it changes.
     *
     * The full-form action stays for a browser without JavaScript; this is what
     * the auto-saving controls call. One field at a time, so a half-filled form
     * is never a problem.
     */
    public function updatePreference(Request $request): \Illuminate\Http\JsonResponse
    {
        $allowed = [
            'font_size'                => ['required', 'in:Small,Medium,Large'],
            'theme_style'              => ['required', 'in:Light,Dark'],
            'language'                 => ['required', 'in:English,Cebuano,Filipino'],
            'notify_mass_schedule'     => ['required', 'boolean'],
            'notify_itinerary'         => ['required', 'boolean'],
            'notify_feast_day'         => ['required', 'boolean'],
            'notify_saved_destination' => ['required', 'boolean'],
        ];

        $field = $request->input('field');

        if (! array_key_exists($field, $allowed)) {
            return response()->json(['ok' => false, 'reason' => 'unknown_field'], 422);
        }

        $data = $request->validate(['value' => $allowed[$field]], [], ['value' => $field]);

        $value = in_array($field, ['font_size', 'theme_style', 'language'], true)
            ? $data['value']
            : $request->boolean('value');

        /** @var \App\Models\User $user */
        $user = Auth::user();
        $user->preferencesOrDefault()->update([
            $field       => $value,
            'updated_at' => now(),
        ]);

        return response()->json(['ok' => true, 'field' => $field, 'value' => $value]);
    }

    public function updatePreferences(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'font_size'   => ['required', 'in:Small,Medium,Large'],
            'theme_style' => ['required', 'in:Light,Dark'],
            'language'    => ['required', 'in:English,Cebuano,Filipino'],
        ]);

        /** @var \App\Models\User $user */
        $user = Auth::user();
        $user->preferencesOrDefault()->update($data + [
            'notify_mass_schedule'     => $request->boolean('notify_mass_schedule'),
            'notify_itinerary'         => $request->boolean('notify_itinerary'),
            'notify_feast_day'         => $request->boolean('notify_feast_day'),
            'notify_saved_destination' => $request->boolean('notify_saved_destination'),
            'updated_at'               => now(),
        ]);

        return redirect()->route('profile', ['tab' => 'preferences'])->with('success', 'Preferences saved.');
    }

    public function toggleFavorite(Request $request): JsonResponse
    {
        $data = $request->validate([
            'church_id' => ['required', 'integer', 'exists:churches,id'],
        ]);

        $saved = Favorite::toggle(Auth::id(), $data['church_id']);

        return response()->json(['ok' => true, 'saved' => $saved]);
    }
    public function storeReview(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'visit_id' => ['required', 'integer', 'exists:visit_history,id'],
            'comment'  => ['required', 'string', 'max:2000'],
            'photo'    => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:12288'],
            'remove_photo' => ['nullable', 'boolean'],
        ], [
            'comment.required' => __('giya.profile.comment_needed'),
        ]);

        $visit = VisitHistory::where('id', $data['visit_id'])
            ->where('user_id', Auth::id())
            ->firstOrFail();

        $existing = Feedback::where('user_id', Auth::id())->where('visit_history_id', $visit->id)->first();
        $photo = $existing?->photo_url;
        if ($request->boolean('remove_photo')) {
            $photo = null;
        }

        // A photo from the visit, shrunk and stored like visit quest photos.
        if ($request->hasFile('photo')) {
            try {
                \App\Support\Uploads::ensureStorable();
                $file = \App\Support\PhotoShrink::forUpload($request->file('photo'));
                $name = \App\Support\Uploads::freshName('comment-'.Auth::id(), $file);
                if (\App\Support\Uploads::cloud()) {
                    $photo = \App\Support\Uploads::put($file, 'visits/'.$name);
                } else {
                    $dir = public_path('images/visits');
                    if (! is_dir($dir)) {
                        mkdir($dir, 0755, true);
                    }
                    $file->move($dir, $name);
                    $photo = '/images/visits/'.$name;
                }
            } catch (\RuntimeException $e) {
                report($e);

                return back()->withInput()->withErrors(['photo' => __('giya.quest.photo_failed')]);
            }
        }

        Feedback::updateOrCreate(
            ['user_id' => Auth::id(), 'visit_history_id' => $visit->id],
            [
                'church_id'  => $visit->church_id,
                'comment'    => trim($data['comment']),
                'photo_url'  => $photo,
                // Shown at once, as on the church page; an admin can hide it after.
                'status'     => 'Approved',
                'created_at' => now(),
            ]
        );

        return redirect()->back()->with('success', __('giya.profile.comment_thanks'));
    }
}
