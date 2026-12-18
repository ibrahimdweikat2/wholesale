<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** Names of people are printed in emails to others, so a name may not carry a link or markup. */
class PersonName implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && preg_match('~[<>\[\]/\\\\]|www\.~i', $value)) {
            $fail('Write the name without links or symbols such as / and <.');
        }
    }
}
