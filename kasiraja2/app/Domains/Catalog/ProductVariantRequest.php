<?php

namespace App\Domains\Catalog;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

class ProductVariantRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('sku'))) {
            $this->merge(['sku' => Str::upper($this->input('sku'))]);
        }
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'sku' => ['required', 'string', 'max:64', 'regex:/^[A-Z0-9._-]+$/D'],
            'barcode' => ['nullable', 'string', 'max:64'],
            'selling_price' => ['nullable', 'decimal:0,2', 'min:0', 'max:9999999999.99'],
            'cost_price' => ['nullable', 'decimal:0,2', 'min:0', 'max:9999999999.99'],
            'custom_configuration' => ['sometimes', 'boolean'],
            'opening_stock' => ['sometimes', 'integer', 'between:0,9999999999'],
            'minimum_stock' => ['sometimes', 'integer', 'between:0,9999999999'],
            'is_active' => ['required', 'boolean'],
        ];
    }
}
