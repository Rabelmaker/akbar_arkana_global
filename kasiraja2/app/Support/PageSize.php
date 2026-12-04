<?php

namespace App\Support;

use Illuminate\Validation\Rule;

class PageSize
{
    public static function get(string $key = 'per_page', array $choices = [10, 25, 50, 100], int $default = 10): int
    {
        $data = request()->validate([$key => ['sometimes', 'integer', Rule::in($choices)]]);

        return (int) ($data[$key] ?? $default);
    }
}
