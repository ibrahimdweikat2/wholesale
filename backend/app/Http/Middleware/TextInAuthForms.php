<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/** Fortify changes the email address before it checks the form, so a list instead of a text ended in an error 500. */
class TextInAuthForms
{
    public function handle(Request $request, Closure $next): Response
    {
        foreach (['email', 'password', 'password_confirmation', 'token'] as $field) {
            if (is_array($request->input($field))) {
                throw ValidationException::withMessages([$field => __('validation.string', ['attribute' => str_replace('_', ' ', $field)])]);
            }
        }

        return $next($request);
    }
}
