<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;

abstract class Controller
{
    /** Flash a toast for the next Inertia page (shown by the Toaster component). */
    protected function toast(string $message, string $type = 'success'): void
    {
        Inertia::flash('toast', ['type' => $type, 'message' => $message]);
    }

    protected function priced(Request $request): bool
    {
        /** @var User|null $user */
        $user = $request->user();

        return (bool) $user?->canSeePrices();
    }
}
