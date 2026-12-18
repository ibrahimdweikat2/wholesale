<?php

namespace App\Http\Controllers;

use App\Models\BusinessDocument;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Streams a private business document behind a signed, five-minute URL and a policy check. */
class DocumentFileController extends Controller
{
    public function __invoke(Request $request, BusinessDocument $document): StreamedResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->isFullAdmin() || ($user->isBuyer() && $user->company_id === $document->company_id), 403);
        abort_unless(Storage::disk($document->disk)->exists($document->path), 404);

        return Storage::disk($document->disk)->response($document->path, $document->original_name, [
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
