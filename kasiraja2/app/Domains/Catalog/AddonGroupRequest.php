<?php

namespace App\Domains\Catalog;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AddonGroupRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'min_selections' => ['required', 'integer', 'between:0,50', 'lte:max_selections'],
            'max_selections' => ['required', 'integer', 'between:0,50'],
            'is_active' => ['required', 'boolean'],
            'options' => ['present', 'array', 'list', 'max:50'],
            'options.*' => ['required', 'array:id,name,price_delta,is_active,unit,components'],
            'options.*.id' => ['nullable', 'integer', 'min:1', 'distinct'],
            'options.*.name' => ['required', 'string', 'max:120'],
            'options.*.price_delta' => ['required', 'decimal:0,2', 'between:0,9999999999.99'],
            'options.*.unit' => ['sometimes', 'required', Rule::in(DB::table('inventory_units')->pluck('code')->all())],
            'options.*.components' => ['sometimes', 'array', 'list', 'max:100'],
            'options.*.components.*' => ['array:inventory_item_id,quantity,input_unit'],
            'options.*.components.*.inventory_item_id' => ['required', 'integer', 'min:1'],
            'options.*.components.*.input_unit' => ['sometimes', 'string', 'max:40'],
            'options.*.components.*.quantity' => ['required', 'numeric', 'decimal:0,4', 'between:0.0001,9999999999.9999'],
            'options.*.is_active' => ['required', 'boolean'],
        ];
    }
}
