<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreReceiptRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'party_id' => [
                'required', 'integer',
                Rule::exists('parties', 'id')->where(function ($query) {
                    $query->whereIn('party_type', ['customer', 'both'])->where('status', 'active');
                }),
            ],
            'payment_date' => ['required', 'date', 'date_format:Y-m-d'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:9999999999.99'],
            'method' => ['required', Rule::in(['cash', 'bank_transfer', 'cheque', 'online'])],
            'account_id' => [
                'required', 'integer',
                Rule::exists('cash_accounts', 'id')->where('status', 'active'),
            ],
            'reference' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'is_advance' => ['nullable', 'boolean'],
            'allocations' => [Rule::requiredIf(fn () => ! $this->boolean('is_advance')), 'nullable', 'array'],
            'allocations.*' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($this->boolean('is_advance')) {
                return;
            }

            $total = collect($this->input('allocations', []))->sum(fn ($value) => (float) $value);

            if ($total <= 0) {
                $validator->errors()->add('allocations', 'Select at least one outstanding invoice or check Advance Receipt.');
                return;
            }

            if (abs($total - (float) $this->input('amount', 0)) > 0.01) {
                $validator->errors()->add('allocations', 'Allocated amounts must equal the amount received.');
            }
        }];
    }

    public function messages(): array
    {
        return [
            'party_id.exists' => 'Select an active customer or a both-type party.',
            'account_id.exists' => 'Select an active cash or bank account.',
        ];
    }
}
