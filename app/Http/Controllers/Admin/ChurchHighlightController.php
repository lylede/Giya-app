<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Church;
use App\Models\ChurchHighlight;
use App\Support\Uploads;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * What to see at a church (Admin > Destinations > Highlights tab).
 *
 * Each highlight is shown on the church page under "What to see", and the
 * first one is the "Find the highlight" visit quest on a pilgrimage.
 * After saving, the church's panel reopens on the same tab.
 */
class ChurchHighlightController extends Controller
{
    private function rules(): array
    {
        return [
            'title'         => ['required', 'string', 'max:120'],
            'description'   => ['nullable', 'string', 'max:1500'],
            'where_to_look' => ['nullable', 'string', 'max:255'],
            'sort_order'    => ['nullable', 'integer', 'min:0', 'max:999'],
            'photo'         => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:12288'],
            'remove_photo'  => ['nullable', 'boolean'],
        ];
    }

    public function store(Request $request, Church $church): RedirectResponse
    {
        $data = $request->validate($this->rules());

        $highlight = new ChurchHighlight(['church_id' => $church->id]);
        try {
            $this->fill($highlight, $data, $request);
        } catch (\RuntimeException $e) {
            report($e);

            return back()->withInput()->with('error', 'The photo could not be uploaded. Try a smaller one, or save without a photo.');
        }
        $highlight->save();

        return $this->back($church, 'Added "'.$highlight->title.'" to '.$church->name.'.');
    }

    public function update(Request $request, ChurchHighlight $highlight): RedirectResponse
    {
        $data = $request->validate($this->rules());

        try {
            $this->fill($highlight, $data, $request);
        } catch (\RuntimeException $e) {
            report($e);

            return back()->with('error', 'The photo could not be uploaded. Try a smaller one, or save without a photo.');
        }
        $highlight->save();

        return $this->back($highlight->church, 'Saved "'.$highlight->title.'".');
    }

    public function destroy(ChurchHighlight $highlight): RedirectResponse
    {
        $church = $highlight->church;
        $this->forgetPhoto($highlight->image_url);
        $highlight->delete();

        return $this->back($church, 'Removed "'.$highlight->title.'".');
    }

    private function fill(ChurchHighlight $highlight, array $data, Request $request): void
    {
        $highlight->title = $data['title'];
        $highlight->description = $data['description'] ?? null;
        $highlight->where_to_look = $data['where_to_look'] ?? null;
        $highlight->sort_order = (int) ($data['sort_order'] ?? $highlight->sort_order ?? 0);

        if ($request->hasFile('photo')) {
            $this->forgetPhoto($highlight->image_url);
            $highlight->image_url = $this->savePhoto(\App\Support\PhotoShrink::forUpload($request->file('photo')), $highlight);
        } elseif ($request->boolean('remove_photo')) {
            $this->forgetPhoto($highlight->image_url);
            $highlight->image_url = null;
        }
    }

    /** Supabase online, public/images/highlights on a laptop (as church photos). */
    private function savePhoto($file, ChurchHighlight $highlight): string
    {
        Uploads::ensureStorable();
        $base = Str::slug(($highlight->church?->name ?? 'church').'-'.$highlight->title) ?: 'highlight';

        if (Uploads::cloud()) {
            return Uploads::put($file, 'highlights/'.Uploads::freshName($base, $file));
        }

        $dir = public_path('images/highlights');
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $name = Uploads::freshName($base, $file);
        $file->move($dir, $name);

        return '/images/highlights/'.$name;
    }

    private function forgetPhoto(?string $url): void
    {
        if (! $url) {
            return;
        }

        if (Uploads::owns($url)) {
            Uploads::delete($url);

            return;
        }

        if (str_starts_with($url, '/images/highlights/')) {
            @unlink(public_path(ltrim($url, '/')));
        }
    }

    private function back(?Church $church, string $message): RedirectResponse
    {
        // Back to the same list page (search, filters, page number kept), with
        // the church's panel open on Highlights.
        $previous = url()->previous();
        $base = str_starts_with($previous, route('admin.destinations')) ? $previous : route('admin.destinations');
        parse_str((string) parse_url($base, PHP_URL_QUERY), $query);
        $query = array_merge($query, ['focus' => $church?->id, 'panel' => 'highlights']);

        return redirect(strtok($base, '?').'?'.http_build_query(array_filter($query, fn ($v) => $v !== null && $v !== '')))
            ->with('success', $message);
    }
}
