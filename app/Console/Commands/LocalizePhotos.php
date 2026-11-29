<?php

namespace App\Console\Commands;

use App\Models\ChurchImage;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;

/**
 * Brings the photos that live in Supabase Storage onto this computer, so GIYA
 * can run with no internet (the defense laptop, a school with poor signal).
 *
 * Run it once, with internet, after the Neon data has been copied into the
 * local database:
 *
 *   php artisan giya:localize-photos --dry-run     see what would be downloaded
 *   php artisan giya:localize-photos               download and point the rows at the local files
 *
 * Church photos go to public/images/churches and profile photos to
 * public/images/avatars; each database row is changed to that local path only
 * after its file has been saved, so a failed download leaves the row as it was.
 * Wikimedia Commons photos and anything else that is not a Supabase upload are
 * left alone. Safe to run again: rows that are already local are skipped.
 */
class LocalizePhotos extends Command
{
    protected $signature = 'giya:localize-photos
        {--dry-run : Only list what would be downloaded}';

    protected $description = 'Download Supabase photos into public/images and point the database at the local files';

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');

        $done = $failed = 0;

        // [model, column, folder] - church photos and profile photos.
        foreach ([
            [ChurchImage::class, 'image_url', 'churches'],
            [User::class, 'avatar_url', 'avatars'],
        ] as [$model, $column, $folder]) {
            $table = (new $model)->getTable();

            $rows = DB::table($table)
                ->where($column, 'like', 'http%/storage/v1/object/public/%')
                ->get(['id', $column]);

            $this->line("{$table}: {$rows->count()} Supabase photo(s)");

            foreach ($rows as $row) {
                $url = $row->{$column};
                $name = $this->fileName($url);

                if ($dry) {
                    $this->line("  would save {$url} as images/{$folder}/{$name}");

                    continue;
                }

                $response = null;
                try {
                    $response = Http::timeout(30)->get($url);
                } catch (\Throwable $e) {
                    // handled below
                }

                if (! $response || $response->failed() || $response->body() === '') {
                    $failed++;
                    $this->warn("  could not download {$url}");

                    continue;
                }

                $dir = public_path("images/{$folder}");
                File::ensureDirectoryExists($dir);
                File::put("{$dir}/{$name}", $response->body());

                DB::table($table)->where('id', $row->id)->update([$column => "images/{$folder}/{$name}"]);
                $done++;
            }
        }

        if (! $dry) {
            $this->info("Done: {$done} photo(s) saved locally, {$failed} failed.");
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    /** The file's own name from a Supabase URL, without any query string. */
    private function fileName(string $url): string
    {
        $path = parse_url($url, PHP_URL_PATH) ?: $url;

        return preg_replace('/[^A-Za-z0-9._-]/', '-', basename($path));
    }
}
