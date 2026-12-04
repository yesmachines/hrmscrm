<?php

namespace App\Support;

class UaeMobileNumber
{
    /**
     * Digit prefixes that may appear before the 9-digit UAE mobile subscriber number.
     *
     * @var list<string>
     */
    private const ALLOWED_PREFIXES = ['', '0', '971', '9710', '00971', '009710'];

    /**
     * Normalise a UAE mobile number to E.164 format (+9715XXXXXXXX).
     *
     * Returns null when the value is not a recognisable UAE mobile number.
     */
    public static function normalize(?string $phone): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $phone) ?? '';

        if (strlen($digits) < 9) {
            return null;
        }

        $subscriber = substr($digits, -9);
        $prefix = substr($digits, 0, -9);

        if (! in_array($prefix, self::ALLOWED_PREFIXES, true)) {
            return null;
        }

        if (preg_match('/^5[024568]\d{7}$/', $subscriber) !== 1) {
            return null;
        }

        return '+971'.$subscriber;
    }
}
