<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Color;
use App\Support\Audit;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** The list of colors in the product form. Changing it never changes a product. */
class ColorController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $request->merge(['code' => is_string($request->input('code')) ? Str::upper(trim($request->input('code'))) : null]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60', function (string $attribute, mixed $value, Closure $fail) {
                if (is_string($value) && Color::named($value)->exists()) {
                    $fail($value.' is already in your list.');
                }
            }],
            'hex' => ['required', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'code' => ['nullable', 'string', 'regex:/^[A-Z0-9]{2,6}$/', 'unique:colors,code'],
        ], [
            'code.regex' => 'Use 2 to 6 English letters or numbers, like PNK.',
            'code.unique' => 'Another color has this code.',
        ]);

        $color = Color::create([
            'name' => trim($data['name']),
            'hex' => Str::upper($data['hex']),
            'code' => ($data['code'] ?? null) ?: Color::newCode($data['name']),
        ]);
        Audit::log('color.created', $color);

        return $this->done(['color' => $color->only(['id', 'name', 'hex', 'code'])]);
    }

    public function destroy(Color $color): JsonResponse
    {
        $color->delete();
        Audit::log('color.deleted', $color);
        $this->toast($color->name.' is off your list. Products that have it keep it.');

        return $this->done();
    }
}
