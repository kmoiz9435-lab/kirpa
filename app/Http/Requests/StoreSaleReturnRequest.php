<?php

namespace App\Http\Requests;

use App\Models\SaleReturn;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSaleReturnRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Approval authority is checked by the controller policy.
    }

    public function rules(): array
    {
        return [
            'sale_id' => ['required', 'integer', 'exists:sales,id'],
            'warehouse_id' => ['nullable', 'integer', 'exists:warehouses,id'],
            'return_date' => ['required', 'date'],
            'reason' => ['required', 'string', 'max:120'],
            'settlement' => ['required', Rule::in([
                SaleReturn::SETTLEMENT_INVOICE,
                SaleReturn::SETTLEMENT_CREDIT,
                SaleReturn::SETTLEMENT_CASH,
                SaleReturn::SETTLEMENT_BANK,
            ])],
            'account_id' => [
                'nullable',
                'required_if:settlement,'.SaleReturn::SETTLEMENT_CASH.','.SaleReturn::SETTLEMENT_BANK,
                'exists:cash_accounts,id',
            ],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.sale_item_id' => ['required', 'integer', 'exists:sale_items,id'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.001'],
            'items.*.condition' => ['required', Rule::in([SaleReturn::CONDITION_GOOD, SaleReturn::CONDITION_DAMAGED])],
            'items.*.note' => ['nullable', 'string', 'max:200'],
        ];
    }

    /** Duplicate-line detection reports under `items` key (consistent with service-level validation). */
    public function after(): array
    {
        return [function (\Illuminate\Validation\Validator $validator) {
            $ids = collect($this->input('items', []))->pluck('sale_item_id')->filter();
            if ($ids->count() !== $ids->unique()->count()) {
                $validator->errors()->add('items', 'Add each product only once.');
            }
        }];
    }

    public function messages(): array
    {
        return [
            'account_id.required_if' => 'Select a cash or bank account for this refund.',
            'items.*.sale_item_id.distinct' => 'Add each product only once.',
        ];
    }
}
