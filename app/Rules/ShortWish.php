<?php

namespace App\Rules;

use App\Models\Child;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** Few enough words to read at a glance on a tag. */
class ShortWish implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (count(preg_split('/\s+/u', trim($value))) > Child::WORDS_PER_WISH) {
            $fail('Use '.Child::WORDS_PER_WISH.' words or fewer.');
        }
    }
}
