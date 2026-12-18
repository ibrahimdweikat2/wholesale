<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\SessionPayload;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The data every screen of the React app shares (see SessionPayload). */
class SessionController extends Controller
{
    public function show(Request $request, SessionPayload $session): JsonResponse
    {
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
