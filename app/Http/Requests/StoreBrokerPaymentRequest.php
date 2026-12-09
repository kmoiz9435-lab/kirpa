<?php

namespace App\Http\Requests;

use App\Models\Broker;
use App\Models\CashAccount;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreBrokerPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'broker_id' => ['required', 'integer', Rule::exists('brokers', 'id')->where('status', Broker::STATUS_ACTIVE)],
            'payment_date' => ['required', 'date', 'date_format:Y-m-d'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:999999999999.99'],
            'method' => ['required', Rule::in(['cash', 'bank_transfer', 'cheque', 'online'])],
            'account_id' => ['required', 'integer', Rule::exists('cash_accounts', 'id')->where('status', CashAccount::STATUS_ACTIVE)],
            'reference' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'opening_amount' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'allocations' => ['nullable', 'array'],
            'allocations.*' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
        ];
    }
}
