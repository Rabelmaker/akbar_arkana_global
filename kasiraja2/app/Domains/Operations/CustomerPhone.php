<?php

namespace App\Domains\Operations;

use Illuminate\Validation\ValidationException;

class CustomerPhone
{
    public static function normalize(?string $value, bool $required = true): ?string
    {
        $phone = preg_replace('/[\s().-]+/', '', $value ?? '');
        if (str_starts_with($phone, '0')) {
            $phone = '+62'.substr($phone, 1);
        } elseif (str_starts_with($phone, '62')) {
            $phone = '+'.$phone;
        } elseif (str_starts_with($phone, '8')) {
            $phone = '+62'.$phone;
        }
        if (preg_match('/^\+[1-9][0-9]{7,14}$/D', $phone)) {
            return $phone;
        }
        if ($required) {
            throw ValidationException::withMessages(['phone' => 'Masukkan nomor HP yang valid, misalnya 081234567890.']);
        }

        return null;
    }
}
