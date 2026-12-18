<?php

namespace App\Http\Controllers\Cart;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\CartService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

class QuickOrderController extends Controller
{
    public function store(Request $request, CartService $carts): JsonResponse
    {
        $request->validate([
            'lines' => ['nullable', 'string', 'max:20000'],
            'file' => ['nullable', 'file', 'mimes:csv,txt', 'max:1024'],
        ]);

        $text = (string) $request->input('lines', '');
        $file = $request->file('file');
        if ($file instanceof UploadedFile) {
            $text = $this->csvToLines((string) file_get_contents($file->getRealPath()));
        }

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
