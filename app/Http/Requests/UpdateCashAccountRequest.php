<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCashAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $id = $this->route('account')?->id;

        return [
            'account_name' => ['required', 'string', 'max:100', Rule::unique('cash_accounts', 'account_name')->ignore($id)],
            'account_type' => ['required', Rule::in(['cash', 'bank'])],
            'opening_balance' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
            'account_number' => ['nullable', 'string', 'max:50'],
            'bank_name' => ['nullable', 'string', 'max:100'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ];
    }
}

