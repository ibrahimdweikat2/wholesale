<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\HomePicture;
use App\Models\HomePoster;
use App\Models\Offer;
use App\Models\Product;
use App\Services\CatalogPhotos;
use App\Services\HomeContent;
use App\Support\Audit;
use App\Support\BusinessCalendar;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** What people see first: the pictures of the home page (App\Services\HomeContent). */
class HomePageController extends Controller
{
    /** A picture that was uploaded but not saved with the page yet has a name in this folder. */
    private const FOLDER = 'home';

    private const MAX_PICTURES = 12;

    /** The longest side in pixels: a category for computers (2576 × 880) and phones (1080 × 1350), all products (1500 × 720). */
    private const SIDES = ['computer' => 2576, 'phone' => 1350, 'look' => 1500];

    public function index(HomeContent $home): JsonResponse
    {
        $home->start();

        $pictures = HomePicture::with('category')->orderBy('sort')->orderBy('id')->get();
        $posters = HomePoster::with('offer.targets')->orderBy('sort')->orderBy('id')->get();
        $products = $home->productsOf($posters->map(fn (HomePoster $p) => $p->offer));

        return $this->page([
            'posters' => $posters->map(fn (HomePoster $p) => $this->posterRow($p, $home, $products)),
            'pictures' => $pictures->map(fn (HomePicture $p) => [
                'key' => 'picture-'.$p->id,
                'category_id' => $p->category_id,
                'path' => $p->image_path,
                'path_phone' => $p->image_phone_path,
                'image' => $p->imageUrl(),
                'image_phone' => $p->phoneImageUrl(),
                'alt' => $p->alt,
                'on' => $p->is_on,
            ]),
            'maxPictures' => self::MAX_PICTURES,
            'postersAuto' => (bool) Settings::get('home.posters_auto'),
            'picturesAuto' => (bool) Settings::get('home.pictures_auto'),
            'look' => ['path' => Settings::get('home.look_picture'), 'image' => $home->lookPicture()],
            // A category that is hidden now stays in the list when it has a picture.
            'categories' => Category::where('is_active', true)->orWhereIn('id', $pictures->pluck('category_id'))->orderBy('sort')->get()
                ->map(fn (Category $c) => ['id' => $c->id, 'name' => $c->name, 'inStore' => $c->is_active]),
        ]);
    }

    /** "Save and show in the store": order, on and off, pictures and movement together. */
    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'posters' => ['present', 'array'],
            'posters.*.id' => ['required', 'integer', 'distinct', Rule::exists('home_posters', 'id')],
            'posters.*.on' => ['required', 'boolean'],
            'pictures' => ['present', 'array', 'max:'.self::MAX_PICTURES],
            'pictures.*.category_id' => ['required', 'integer', Rule::exists('categories', 'id')],
            'pictures.*.path' => ['required', 'string', 'max:255'],
            'pictures.*.path_phone' => ['required', 'string', 'max:255'],
            'pictures.*.alt' => ['required', 'string', 'max:200'],
            'pictures.*.on' => ['required', 'boolean'],
            'postersAuto' => ['boolean'],
            'picturesAuto' => ['boolean'],
            // Null: the picture that comes with the platform. Left out: the picture stays as it is.
            'look' => ['sometimes', 'nullable', 'string', 'max:255'],
        ], [
            'pictures.max' => 'You can have up to '.self::MAX_PICTURES.' pictures. Take one off first.',
            'pictures.*.category_id.*' => 'Choose the category of this picture.',
            'pictures.*.path.required' => 'Add the picture for computers.',
            'pictures.*.path_phone.required' => 'Add the picture for phones.',
            'pictures.*.alt.required' => 'Write what the picture says. We read it aloud to people who cannot see it.',
        ]);

        foreach ($data['pictures'] as $i => $picture) {
            $this->checkFile($picture['path'], 'pictures.'.$i.'.path');
            $this->checkFile($picture['path_phone'], 'pictures.'.$i.'.path_phone');
        }

        $look = Settings::get('home.look_picture');
        $newLook = array_key_exists('look', $data) ? $data['look'] : $look;
        if ($newLook && $newLook !== $look) {
            $this->checkFile($newLook, 'look');
        }

        $kept = [...array_column($data['pictures'], 'path'), ...array_column($data['pictures'], 'path_phone'), $newLook];
        $gone = HomePicture::get(['image_path', 'image_phone_path'])
            ->flatMap(fn (HomePicture $p) => [$p->image_path, $p->image_phone_path])->push($look)->filter()->diff($kept)->values()->all();

        DB::transaction(function () use ($data) {
            foreach ($data['posters'] as $i => $poster) {
                HomePoster::whereKey($poster['id'])->update(['is_on' => $poster['on'], 'sort' => $i]);
            }
            HomePicture::query()->delete();
            foreach ($data['pictures'] as $i => $picture) {
                HomePicture::create([
                    'category_id' => $picture['category_id'],
                    'image_path' => $picture['path'],
                    'image_phone_path' => $picture['path_phone'],
                    'alt' => $picture['alt'],
                    'is_on' => $picture['on'],
                    'sort' => $i,
                ]);
            }
        });
        Settings::set('home', [
            'started' => true,
            'posters_auto' => (bool) ($data['postersAuto'] ?? true),
            'pictures_auto' => (bool) ($data['picturesAuto'] ?? true),
            'look_picture' => $newLook,
        ], $request->user());
        Storage::disk('public')->delete($gone);
        Audit::log('content.home_page_saved', null, ['posters' => count($data['posters']), 'pictures' => count($data['pictures'])]);
        $this->toast('Saved. The home page shows it now.');

        return $this->done();
    }

    /** The picture waits in the list of the screen; it shows in the store after "Save". */
    public function uploadPicture(Request $request, CatalogPhotos $photos): JsonResponse
    {
        $data = $request->validate([
            'picture' => ['required', 'image', 'max:12288'],
            'size' => ['required', Rule::in(array_keys(self::SIDES))],
        ], [
            'picture.image' => 'This file is not a picture. Choose a JPG, PNG or WebP file.',
            'picture.max' => 'The picture is too big. The limit is 12 MB.',
        ]);
        $path = $photos->save($photos->convert($request->file('picture'), 'picture', self::SIDES[$data['size']]), self::FOLDER);

        return $this->done(['path' => $path, 'url' => Storage::disk('public')->url($path)]);
    }

    public function poster(HomeContent $home, ?HomePoster $poster = null): JsonResponse
    {
        $home->start();
        $offers = Offer::with('targets')->latest('id')->get()
            ->filter(fn (Offer $o) => $o->status() !== 'Ended' || $o->id === $poster?->offer_id)->values();
        $products = $home->productsOf($offers);

        return $this->page([
            'offers' => $offers->map(fn (Offer $o) => [
                'id' => $o->id,
                'name' => $o->name,
                'dates' => $this->dates($o),
                'status' => $o->status(),
                'draft' => $home->draft($o, $o->among($products)),
                'buy' => $o->type->value === 'buy_x_get_one' ? $o->value : null,
            ]),
            'poster' => $poster ? [
                'id' => $poster->id,
                'offer_id' => $poster->offer_id,
                'kind' => $poster->kind,
                'look' => $poster->look,
                'big' => $poster->big,
                'name' => $poster->name,
                'line' => $poster->line,
                'button' => $poster->button,
                'alt' => $poster->alt,
                'image' => $poster->imageUrl(),
                'imagePhone' => $poster->phoneImageUrl(),
            ] : null,
        ]);
    }

    public function storePoster(Request $request, HomeContent $home, CatalogPhotos $photos): JsonResponse
    {
        $home->start();
        $poster = new HomePoster(['is_on' => true, 'sort' => (int) HomePoster::max('sort') + 1]);
        $this->savePoster($request, $poster, $home, $photos);
        Audit::log('content.poster_created', $poster);
        $this->toast($poster->offer->isLive()
            ? 'The poster is in the store now. Choose its place in the list.'
            : 'Poster saved. It shows on the days of its offer.');

        return $this->goTo('/admin/home-page');
    }

    public function updatePoster(Request $request, HomePoster $poster, HomeContent $home, CatalogPhotos $photos): JsonResponse
    {
        $this->savePoster($request, $poster, $home, $photos);
        Audit::log('content.poster_updated', $poster);
        $this->toast('Poster saved.');

        return $this->goTo('/admin/home-page');
    }

    public function destroyPoster(HomePoster $poster): JsonResponse
    {
        $poster->delete();
        Storage::disk('public')->delete(array_filter([$poster->image_path, $poster->image_phone_path]));
        Audit::log('content.poster_deleted', $poster);
        $this->toast('Poster deleted. The offer itself did not change.');

        return $this->goTo('/admin/home-page');
    }

    // ---------------------------------------------------------------------

    private function savePoster(Request $request, HomePoster $poster, HomeContent $home, CatalogPhotos $photos): void
    {
        $own = $request->input('kind') === 'own';
        $data = $request->validate([
            'offer_id' => ['required', 'integer', Rule::exists('offers', 'id')],
            'kind' => ['required', Rule::in(['ready', 'own'])],
            'look' => ['required', Rule::in(HomePoster::LOOKS)],
            'big' => ['nullable', 'string', 'max:40'],
            'name' => ['nullable', 'string', 'max:80'],
            'line' => ['nullable', 'string', 'max:140'],
            'button' => ['nullable', 'string', 'max:40'],
            'alt' => [$own ? 'required' : 'nullable', 'string', 'max:200'],
            'image' => [$own && ! $poster->image_path ? 'required' : 'nullable', 'image', 'max:12288'],
            'image_phone' => [$own && ! $poster->image_phone_path ? 'required' : 'nullable', 'image', 'max:12288'],
        ], [
            'offer_id.required' => 'Choose the offer.',
            'alt.required' => 'Write what the picture says. We read it aloud to people who cannot see it.',
            'image.required' => 'Add the picture for computers.',
            'image_phone.required' => 'Add the picture for phones.',
        ]);

        // Words that are the same as ours stay empty, so they follow the offer when it changes.
        $offer = Offer::with('targets')->whereKey($data['offer_id'])->firstOrFail();
        $draft = $home->draft($offer, $home->productsOf(collect([$offer])));
        $words = [];
        foreach (['big', 'name', 'line', 'button'] as $field) {
            $text = trim((string) ($data[$field] ?? ''));
            $words[$field] = $text === '' || $text === $draft[$field] ? null : $text;
        }

        $poster->fill(['offer_id' => $data['offer_id'], 'kind' => $data['kind'], 'look' => $data['look'], 'alt' => $data['alt'] ?? null] + $words);

        $old = [];
        foreach (['image' => ['image_path', 2200], 'image_phone' => ['image_phone_path', 1080]] as $input => [$column, $side]) {
            if ($request->hasFile($input)) {
                $old[] = $poster->{$column};
                $poster->{$column} = $photos->save($photos->convert($request->file($input), $input, $side), self::FOLDER);
            }
        }
        $poster->save();
        $poster->unsetRelation('offer');
        Storage::disk('public')->delete(array_filter($old));
    }

    /** Only a picture that came in through uploadPicture(), never another file of the store. */
    private function checkFile(string $path, string $field): void
    {
        if (! preg_match('#^'.self::FOLDER.'/[A-Za-z0-9]{40}\.webp$#', $path) || ! Storage::disk('public')->exists($path)) {
            throw ValidationException::withMessages([$field => 'This picture is gone. Add it again.']);
        }
    }

    /**
     * @param  Collection<int, Product>  $products  of the offers of all posters
     * @return array<string, mixed>
     */
    private function posterRow(HomePoster $poster, HomeContent $home, Collection $products): array
    {
        $offer = $poster->offer;
        $shown = $home->present($poster, false, $products);
        $draft = $shown ?? ['big' => $poster->big ?: $offer->autoBadge(), 'name' => $poster->name ?: $offer->name, 'images' => []];

        return [
            'id' => $poster->id,
            'title' => Str::ucfirst($poster->kind === 'own' ? $offer->name : $draft['big'].': '.$draft['name']),
            'big' => $draft['big'],
            'name' => $draft['name'],
            'look' => $poster->look,
            'kind' => $poster->kind,
            'image' => $poster->kind === 'own' ? $poster->phoneImageUrl() : ($draft['images'][0] ?? null),
            'dates' => 'Offer runs '.$this->dates($offer),
            'on' => $poster->is_on,
            'live' => $offer->isLive() && $shown !== null,
            'state' => match (true) {
                $offer->status() === 'Ended' => 'The offer has ended',
                $offer->status() === 'Paused' => 'The offer is paused',
                $offer->status() === 'Scheduled' => 'Starts '.$offer->startsOn(),
                $shown === null => 'No product to show',
                default => 'Shows now',
            },
        ];
    }

    private function dates(Offer $offer): string
    {
        $day = fn ($d) => BusinessCalendar::local($d)->format('M j');

        return match (true) {
            $offer->starts_at !== null && $offer->ends_at !== null => $day($offer->starts_at).' to '.$day($offer->ends_at),
            $offer->ends_at !== null => 'until '.$day($offer->ends_at),
            $offer->starts_at !== null => 'from '.$day($offer->starts_at).', with no end date',
            default => 'with no end date',
        };
    }
}
