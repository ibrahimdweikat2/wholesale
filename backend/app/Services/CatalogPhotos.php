<?php

namespace App\Services;

use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Product photos, category covers and brand logos: made smaller and saved as WebP when they are uploaded (docs/03 §7).
 * Check photos and certificates are documents, so they are kept exactly as they were sent.
 */
class CatalogPhotos
{
    /** The longest side in pixels. A smaller photo is never made bigger. */
    public const PHOTO = 1600;

    public const LOGO = 800;

    /** Every column that names a picture of the public disk. */
    private const SHOWN_IN = [
        ['product_media', 'path'], ['order_lines', 'image_path'], ['categories', 'cover_path'], ['brands', 'logo_path'],
        ['home_pictures', 'image_path'], ['home_pictures', 'image_phone_path'],
        ['home_posters', 'image_path'], ['home_posters', 'image_phone_path'],
    ];

    private const QUALITY = 80;

    /** GD needs about 4 bytes of memory per pixel. */
    private const MAX_PIXELS = 40_000_000;

    private const MEMORY = '256M';

    /**
     * The WebP file for an upload. Call it before a database transaction: a big photo takes about a second.
     *
     * @throws ValidationException for the field, when the photo is too big or cannot be read
     */
    public function convert(UploadedFile $file, string $field, int $side = self::PHOTO): string
    {
        $path = (string) $file->getRealPath();
        $size = @getimagesize($path);
        if (! $size || $size[0] < 1 || $size[1] < 1) {
            $this->refuse($field, 'This photo cannot be read. Save it as JPG, PNG or WebP and try again.');
        }
        if ($size[0] * $size[1] > self::MAX_PIXELS) {
            $this->refuse($field, 'This photo is too big ('.$size[0].' × '.$size[1].' pixels). The limit is 40 megapixels.');
        }

        if (ini_parse_quantity((string) ini_get('memory_limit')) > 0 && ini_parse_quantity((string) ini_get('memory_limit')) < ini_parse_quantity(self::MEMORY)) {
            ini_set('memory_limit', self::MEMORY);
        }

        $image = @imagecreatefromstring((string) file_get_contents($path));
        if (! $image) {
            $this->refuse($field, 'This photo cannot be read. Save it as JPG, PNG or WebP and try again.');
        }

        return $this->webp($this->upright($this->fit($image, $side), $path, $size[2]));
    }

    /** Saves a converted photo on the public disk and returns its path. */
    public function save(string $webp, string $folder): string
    {
        $path = $folder.'/'.Str::random(40).'.webp';
        if (! Storage::disk('public')->put($path, $webp)) {
            throw new RuntimeException('The photo could not be saved in '.$folder.'.');
        }

        return $path;
    }

    /**
     * Deletes pictures once the change is saved, but none that something still shows: an old order keeps the photo of
     * what was bought, and a category may have the photo of one of its products.
     *
     * @param  list<string|null>  $paths
     */
    public function forget(array $paths): void
    {
        DB::afterCommit(function () use ($paths) {
            foreach (array_unique(array_filter($paths)) as $path) {
                if (! $this->isShown($path)) {
                    Storage::disk('public')->delete($path);
                }
            }
        });
    }

    private function isShown(string $path): bool
    {
        foreach (self::SHOWN_IN as [$table, $column]) {
            if (DB::table($table)->where($column, $path)->exists()) {
                return true;
            }
        }

        return false;
    }

    private function fit(GdImage $image, int $side): GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $scale = min(1, $side / max($width, $height));
        $w = max(1, (int) round($width * $scale));
        $h = max(1, (int) round($height * $scale));

        // Also without a change in size: WebP needs true color, and a PNG or GIF may have a palette.
        $canvas = imagecreatetruecolor($w, $h);
        if (! $canvas) {
            throw new RuntimeException('There is no memory for a photo of '.$w.' × '.$h.' pixels.');
        }
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        imagecopyresampled($canvas, $image, 0, 0, 0, 0, $w, $h, $width, $height);

        return $canvas;
    }

    /** A phone saves the photo as the sensor sees it and writes the rotation next to it. WebP would lose that note. */
    private function upright(GdImage $image, string $path, int $type): GdImage
    {
        if ($type !== IMAGETYPE_JPEG || ! function_exists('exif_read_data')) {
            return $image;
        }
        $exif = @exif_read_data($path);
        $orientation = (int) (is_array($exif) ? ($exif['Orientation'] ?? 1) : 1);

        $angle = match ($orientation) {
            3, 4 => 180,
            5, 6 => 270,
            7, 8 => 90,
            default => 0,
        };
        if ($angle !== 0) {
            $image = imagerotate($image, $angle, 0) ?: $image;
        }
        if (in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        }

        return $image;
    }

    private function webp(GdImage $image): string
    {
        ob_start();
        try {
            $ok = imagewebp($image, null, self::QUALITY);
        } finally {
            $bytes = (string) ob_get_clean();
        }
        if (! $ok || $bytes === '') {
            throw new RuntimeException('PHP could not write a WebP photo.');
        }

        return $bytes;
    }

    private function refuse(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
