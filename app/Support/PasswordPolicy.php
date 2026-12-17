<?php

namespace App\Support;

use Illuminate\Validation\Rules\Password;

class PasswordPolicy
{
    public static function rule(int $minimum): Password
    {
        $rule = Password::min($minimum);

        if (app()->isProduction()) {
            $rule->mixedCase()->letters()->numbers()->symbols()->uncompromised();
        }

        return $rule;
    }
}
