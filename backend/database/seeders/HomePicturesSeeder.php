<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * The category pictures that come with the platform (database/seeders/images/home). They are only a start: it does
 * nothing when the home page has a picture already, and the admin can change or remove them (docs/05 §11).
 */
class HomePicturesSeeder extends Seeder
{
    /** Slug of the category, and what its picture says. */
    private const PICTURES = [
        'perfume' => 'Perfume. Arabian scents your customers ask for by name. Shop perfume.',
        'lip-gloss' => 'Lip gloss. Cute keychain glosses that sell at the register. Shop lip gloss.',
        'hair-beads' => 'Hair beads. Every color for braids and kids’ styles. Shop hair beads.',
    ];

    public function run(): void
    {
        if (DB::table('home_pictures')->exists()) {
            return;
        }

        $categories = DB::table('categories')->whereIn('slug', array_keys(self::PICTURES))->pluck('id', 'slug');
        foreach (array_keys(self::PICTURES) as $sort => $slug) {
            if (! isset($categories[$slug])) {
                continue;
            }
            $image = $this->copy($slug.'-computer.webp');
            $phone = $this->copy($slug.'-phone.webp');
            if (! $image || ! $phone) {
                // The page works without it, and the admin can add a picture any time.
                Log::warning('The picture of '.$slug.' for the home page could not be saved.');

                continue;
            }

            DB::table('home_pictures')->insert([
                'category_id' => $categories[$slug],
                'image_path' => $image,
                'image_phone_path' => $phone,
                'alt' => self::PICTURES[$slug],
                'is_on' => true,
                'sort' => $sort,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    private function copy(string $file): ?string
    {
        $path = 'home/'.Str::random(40).'.webp';

        return Storage::disk('public')->put($path, File::get(database_path('seeders/images/home/'.$file))) ? $path : null;
    }
}
