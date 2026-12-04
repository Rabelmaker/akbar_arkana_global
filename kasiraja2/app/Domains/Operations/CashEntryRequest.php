<?php

namespace App\Domains\Operations;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CashEntryRequest extends FormRequest
{
    public function authorize(): bool
    {
        app(CashAccess::class)->merchant($this, (int) $this->route('merchant'), 'merchant.settings.manage');

        return true;
    }

    public function rules(): array
    {
        return [
            'request_id' => ['required', CashAmounts::REQUEST_KEY],
            'title' => ['required', 'string', 'max:150'],
            'direction' => ['required', Rule::in(['in', 'out'])],
            'method' => ['required', Rule::in(CashLedger::METHODS)],
            'category' => ['required', Rule::in(CashEntries::CATEGORIES)],
            'amount' => ['required', CashAmounts::RULE],
            'occurred_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'shift_id' => ['nullable', 'integer', Rule::exists('cashier_shifts', 'id')->where('merchant_id', (int) $this->route('merchant'))],
            'notes' => ['nullable', 'string', 'max:2000'],
            'reason' => [$this->isMethod('PUT') ? 'required' : 'nullable', 'string', 'max:255'],
        ];
    }
}
