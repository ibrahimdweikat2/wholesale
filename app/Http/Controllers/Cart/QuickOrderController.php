<?php

namespace App\Http\Controllers\Cart;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\CartService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Inertia\Inertia;

class QuickOrderController extends Controller
{
    public function store(Request $request, CartService $carts): RedirectResponse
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

            return back();
        }

        /** @var User $user */
        $user = $request->user();
        $results = $carts->quickOrder($user, $text);
        $ok = count(array_filter($results, fn ($r) => $r['ok']));

        Inertia::flash('quickOrder', $results);
        $this->toast($ok.' of '.count($results).' lines added to your order.', $ok === count($results) ? 'success' : 'warning');

        return back();
    }

    /** CSV columns sku,quantity,unit → "sku, quantity unit" lines. */
    private function csvToLines(string $csv): string
    {
        $out = [];
        foreach (preg_split('/\r\n|\r|\n/', trim($csv)) ?: [] as $row) {
            $cols = array_map('trim', str_getcsv($row));
            if (count($cols) < 2 || strtolower($cols[0]) === 'sku') {
                continue;
            }
            $out[] = $cols[0].', '.$cols[1].' '.($cols[2] ?? '');
        }

        return implode("\n", $out);
    }
}
