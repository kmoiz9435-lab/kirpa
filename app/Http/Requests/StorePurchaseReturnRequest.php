<?php

namespace App\Http\Requests;

use App\Models\PurchaseReturn;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePurchaseReturnRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'purchase_id' => ['required', 'integer', 'exists:purchases,id'],
            'return_date' => ['required', 'date'],
            'reason' => ['required', 'string', 'max:120'],
            'settlement' => ['required', Rule::in([
                PurchaseReturn::SETTLEMENT_INVOICE,
                PurchaseReturn::SETTLEMENT_CREDIT,
                PurchaseReturn::SETTLEMENT_CASH,
                PurchaseReturn::SETTLEMENT_BANK,
            ])],
            'account_id' => [
                'nullable',
                'required_if:settlement,'.PurchaseReturn::SETTLEMENT_CASH.','.PurchaseReturn::SETTLEMENT_BANK,
                'exists:cash_accounts,id',
            ],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.purchase_item_id' => ['required', 'integer', 'distinct', 'exists:purchase_items,id'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.001'],
            'items.*.condition' => ['required', Rule::in([PurchaseReturn::CONDITION_GOOD, PurchaseReturn::CONDITION_DAMAGED])],
            'items.*.note' => ['nullable', 'string', 'max:200'],
        ];
    }

    public function messages(): array
    {
        return [
            'account_id.required_if' => 'Select a cash or bank account for this supplier refund.',
            'items.*.purchase_item_id.distinct' => 'Add each product only once.',
        ];
    }
}
