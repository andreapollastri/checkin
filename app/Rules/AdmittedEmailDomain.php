<?php

namespace App\Rules;

use App\Access\EmailDomains;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * An address that may have an account here: in one of the e-mail domains the administrators
 * admit, when they admit only some (Administration → Branding).
 */
class AdmittedEmailDomain implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && $value !== '' && ! EmailDomains::admits($value)) {
            $fail(__('Addresses at :domain cannot have an account here.', ['domain' => EmailDomains::of($value) ?: $value]));
        }
    }
}
