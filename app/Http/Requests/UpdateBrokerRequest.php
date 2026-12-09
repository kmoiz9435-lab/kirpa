<?php

namespace App\Http\Requests;

use App\Models\Broker;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateBrokerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $broker = $this->route('broker');

        $this->merge([
            'broker_name' => trim((string) $this->input('broker_name', '')),
            'mobile' => trim((string) $this->input('mobile', '')),
            'applicable_on' => $this->filled('applicable_on') ? $this->input('applicable_on') : ($broker?->applicable_on ?? Broker::APPLICABLE_BOTH),
            'commission_type' => $this->filled('commission_type') ? $this->input('commission_type') : ($broker?->commission_type ?? Broker::COMMISSION_PERCENT),
            'default_commission_rate' => $this->filled('default_commission_rate') ? $this->input('default_commission_rate') : ($broker?->default_commission_rate ?? 0),
            'status' => $this->filled('status') ? $this->input('status') : ($broker?->status ?? Broker::STATUS_ACTIVE),
        ]);
    }

    public function rules(): array
    {
        return [
            'broker_name' => ['required', 'string', 'max:150'],
            'mobile' => ['required', 'string', 'max:20', 'regex:/^[0-9+\-\s()]{7,20}$/'],
            'whatsapp' => ['nullable', 'string', 'max:20', 'regex:/^[0-9+\-\s()]{7,20}$/'],
            'email' => ['nullable', 'email:rfc', 'max:150'],
            'city' => ['nullable', 'string', 'max:100'],
            'address' => ['nullable', 'string', 'max:500'],
            'tax_id' => ['nullable', 'string', 'max:60'],
            'applicable_on' => ['required', Rule::in([Broker::APPLICABLE_SALES, Broker::APPLICABLE_PURCHASES, Broker::APPLICABLE_BOTH])],
            'commission_type' => ['required', Rule::in([Broker::COMMISSION_PERCENT, Broker::COMMISSION_FIXED, Broker::COMMISSION_PER_UNIT])],
            'default_commission_rate' => ['required', 'numeric', 'min:0', 'max:99999999.9999'],
            'opening_payable' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'status' => ['required', Rule::in([Broker::STATUS_ACTIVE, Broker::STATUS_INACTIVE])],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($this->input('commission_type') === Broker::COMMISSION_PERCENT && (float) $this->input('default_commission_rate', 0) > 100) {
                $validator->errors()->add('default_commission_rate', 'Percentage commission rate cannot exceed 100%.');
            }
        }];
    }
}
