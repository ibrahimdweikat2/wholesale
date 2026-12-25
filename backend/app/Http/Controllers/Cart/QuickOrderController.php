<?php

namespace App\Http\Controllers\Cart;

use App\Domain\Pricing\OfferResolver;
use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\CartService;
use App\Support\Words;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

class QuickOrderController extends Controller
{
    /** What the lines are, with today's prices, before anything goes into the cart. */
    public function check(Request $request, CartService $carts, OfferResolver $offers): JsonResponse
    {
        $rows = $carts->readQuickOrder($this->text($request));

        return $this->page(['items' => array_map(function (array $row) use ($offers) {
            $product = $row['product'];
            $unit = $row['unit'];
            $out = [
                'line' => $row['line'],
                'ok' => $row['ok'],
                'message' => $row['ok'] ? null : $row['message'],
                'similar' => array_map(fn (Product $p) => ['itemNumber' => $p->item_number, 'name' => $p->name], $row['similar']),
                'product' => null,
            ];
            if (! $product || ! $unit) {
                return $out;
            }

            $price = $offers->price($product, $unit, $row['quantity']);
            $lot = $unit->lot();

            return [...$out,
                'product' => ['name' => $product->name, 'slug' => $product->slug, 'image' => $product->coverUrl(), 'itemNumber' => $product->item_number],
                // Counted the way it is ordered: 48 packs of beads are 4 dozen.
                'quantity' => intdiv($row['quantity'], $lot),
                'word' => $unit->soldBy($product),
                'words' => Words::plural($unit->soldBy($product)),
                'min' => max(1, (int) ceil(max($unit->min_qty, $unit->order_step) / $lot)),
                'totalCents' => $price->totalCents,
                'regularCents' => $price->regularCents,
                'free' => intdiv($price->freeUnits, $lot),
                'colors' => $product->hasColors()
                    ? array_values($product->activeVariants()->filter(fn (ProductVariant $v) => isset($row['items'][$v->id]))
                        ->map(fn (ProductVariant $v) => $v->name.' '.intdiv($row['items'][$v->id], $lot))->all())
                    : [],
            ];
        }, $rows)]);
    }

    private function text(Request $request): string
    {
        $request->validate([
            'lines' => ['nullable', 'string', 'max:20000'],
            'file' => ['nullable', 'file', 'mimes:csv,txt', 'max:1024'],
        ], ['file.mimes' => 'Upload a CSV file. In Excel: File, Save as, CSV.']);

        $file = $request->file('file');

        return $file instanceof UploadedFile
            ? $this->csvToLines((string) file_get_contents($file->getRealPath()))
            : (string) $request->input('lines', '');
    }

    public function store(Request $request, CartService $carts): JsonResponse
    {
        $text = $this->text($request);

        if (trim($text) === '') {
            $this->toast('Paste item numbers and quantities, or upload a CSV.', 'error');

            return $this->cartDone();
        }

        /** @var User $user */
        $user = $request->user();
        $results = $carts->quickOrder($user, $text);
        $ok = count(array_filter($results, fn ($r) => $r['ok']));

        $this->toast($ok.' of '.count($results).' lines added to your order.', $ok === count($results) ? 'success' : 'warning');

        return $this->cartDone(['quickOrder' => $results]);
    }

    /** CSV columns sku,quantity,unit → "sku, quantity unit" lines. */
    private function csvToLines(string $csv): string
    {
        $out = [];
        // Excel starts the file with a byte order mark.
        foreach (preg_split('/\r\n|\r|\n/', trim(preg_replace('/^\xEF\xBB\xBF/', '', $csv) ?? '')) ?: [] as $row) {
            $cols = array_map(fn (?string $c) => trim((string) $c), str_getcsv($row, escape: ''));
            if (implode('', $cols) === '' || strtolower($cols[0]) === 'sku') {
                continue;
            }
            // A row without a quantity goes along too, so the buyer sees which one was not added.
            $out[] = $cols[0].', '.($cols[1] ?? '').' '.($cols[2] ?? '');
        }

        return implode("\n", $out);
    }
}
