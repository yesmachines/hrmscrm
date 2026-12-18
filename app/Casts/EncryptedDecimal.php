<?php

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

/**
 * Encrypts decimal amounts at rest while exposing `'decimal:2'` formatted strings.
 *
 * @implements CastsAttributes<string|null, int|float|string|null>
 */
class EncryptedDecimal implements CastsAttributes
{
    /**
     * Cast the given value.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        if (is_int($value) || is_float($value) || is_numeric($value)) {
            return $this->formatAmount($value);
        }

        return $this->formatAmount(Crypt::decryptString((string) $value));
    }

    /**
     * Prepare the given value for storage.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        return Crypt::encryptString($this->formatAmount($value));
    }

    private function formatAmount(int|float|string $value): string
    {
        return number_format(round((float) $value, 2), 2, '.', '');
    }
}
