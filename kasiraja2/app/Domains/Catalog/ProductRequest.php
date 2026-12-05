<?php

namespace App\Domains\Catalog;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        // CatalogAccess verifies the active store AND products.create/products.update
        // through ActionPermissions. Products::save and lockTenant repeat this check.
        app(CatalogAccess::class)->tenant($this, (int) $this->route('merchant'));

        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('sku'))) {
            $this->merge(['sku' => Str::upper($this->input('sku'))]);
        }
    }

    public function rules(): array
    {
        $rules = [
            'configuration' => ['sometimes', 'array:packaging,variants,group_ids,recipe_cost_minor'],
            ...ProductConfiguration::packagingRules('configuration.packaging'),
            'configuration.recipe_cost_minor' => ['exclude'],
            'configuration.variants' => ['sometimes', 'array', 'list', 'max:100'],
            'configuration.variants.*' => ['array:id,name,sku,barcode,selling_price,cost_price,is_active,packaging,custom_configuration,opening_stock,minimum_stock,photo_url'],
            'configuration.variants.*.photo_url' => ['exclude'],
            'configuration.variants.*.id' => ['nullable', 'integer', 'min:1', 'distinct'],
            'configuration.group_ids' => ['sometimes', 'array', 'list', 'max:50'],
            'configuration.group_ids.*' => ['integer', 'min:1', 'distinct'],
            ...ProductConfiguration::packagingRules('configuration.variants.*.packaging'),
        ];
        foreach ((new ProductVariantRequest)->rules() as $key => $rule) {
            $rules['configuration.variants.*.'.$key] = $rule;
        }

        return [...$rules,
            'name' => ['required', 'string', 'max:150'],
            'sku' => ['required', 'string', 'max:64', 'regex:/^[A-Z0-9._-]+$/D'],
            'barcode' => ['nullable', 'string', 'max:64'],
            'description' => ['nullable', 'string', 'max:5000'],
            'category_id' => ['required', 'integer', 'min:1'],
            'subcategory_id' => ['nullable', 'integer', 'min:1'],
            ...self::priceRules(),
            'type' => ['required', Rule::in(['retail', 'recipe', 'service', 'bundle'])],
            'has_variants' => ['sometimes', 'boolean'],
            'opening_stock' => ['sometimes', 'integer', 'between:0,9999999999'],
            'minimum_stock' => ['sometimes', 'integer', 'between:0,9999999999'],
            'is_active' => ['required', 'boolean'], 'is_featured' => ['sometimes', 'boolean'], 'is_specialty' => ['sometimes', 'boolean'], 'is_top_selling' => ['prohibited'], 'custom_tags' => ['sometimes', 'array', 'max:12'], 'custom_tags.*' => ['required', 'string', 'max:40'],
        ];
    }

    public static function priceRules(): array
    {
        return [
            'selling_price' => ['required', 'decimal:0,2', 'min:0', 'max:9999999999.99'],
            'cost_price' => ['nullable', 'decimal:0,2', 'min:0', 'max:9999999999.99'],
        ];
    }
}
