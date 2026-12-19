<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Visits;
use App\Support\SessionPayload;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The data every screen of the React app shares (see SessionPayload). */
class SessionController extends Controller
{
    public function show(Request $request, SessionPayload $session, Visits $visits): JsonResponse
    {
        // Counting must never keep somebody from opening the site.
        rescue(fn () => $visits->record($request));

        /** @var User|null $user */
        $user = $request->user();

        return response()->json($session->for($user));
    }

    /** Sidebar badges of the back office. */
    public function adminCounts(SessionPayload $session): JsonResponse
    {
        return response()->json($session->adminCounts());
    }
}
