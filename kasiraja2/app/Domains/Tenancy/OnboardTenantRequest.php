<?php

namespace App\Domains\Tenancy;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class OnboardTenantRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'tenant_name' => ['required', 'string', 'max:120'],
            'merchant_name' => ['required', 'string', 'max:120'],
            'timezone' => ['required', 'timezone:all'],
            'locale' => ['required', Rule::in(['id', 'en'])],
            'referral_code' => ['nullable', 'string', 'regex:/^[A-Za-z0-9][A-Za-z0-9-]{2,31}$/D'],
        ];
    }
}
