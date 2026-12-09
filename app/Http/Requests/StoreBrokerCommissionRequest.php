<?php

namespace App\Http\Requests;

use App\Models\Broker;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreBrokerCommissionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'broker_id' => ['required', 'integer', Rule::exists('brokers', 'id')->where('status', Broker::STATUS_ACTIVE)],
            'party_id' => ['nullable', 'integer', Rule::exists('parties', 'id')],
            'commission_date' => ['required', 'date', 'date_format:Y-m-d'],
            'deal_amount' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'deal_quantity' => ['nullable', 'numeric', 'min:0', 'max:999999999.999'],
            'commission_type' => ['required', Rule::in([Broker::COMMISSION_PERCENT, Broker::COMMISSION_FIXED, Broker::COMMISSION_PER_UNIT])],
            'commission_rate' => ['required', 'numeric', 'min:0.01', 'max:99999999.9999'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
