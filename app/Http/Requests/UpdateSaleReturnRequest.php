<?php

namespace App\Http\Requests;

use App\Models\SaleReturn;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSaleReturnRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'return_date' => ['required', 'date'],
            'warehouse_id' => ['nullable', 'integer', 'exists:warehouses,id'],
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
            'items.*.sale_item_id' => ['required', 'integer', 'distinct', 'exists:sale_items,id'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.001'],
            'items.*.condition' => ['required', Rule::in([SaleReturn::CONDITION_GOOD, SaleReturn::CONDITION_DAMAGED])],
            'items.*.note' => ['nullable', 'string', 'max:200'],
        ];
    }

    public function messages(): array
    {
        return [
            'account_id.required_if' => 'Select a cash or bank account for this refund.',
            'items.*.sale_item_id.distinct' => 'Add each product only once.',
        ];
    }
}
