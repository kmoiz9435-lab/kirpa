<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreBrokerAdjustmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'direction' => ['required', Rule::in(['increase', 'decrease'])],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:999999999999.99'],
            'adjustment_date' => ['required', 'date', 'date_format:Y-m-d'],
            'reason' => ['required', 'string', 'max:120'],
            'reference' => ['nullable', 'string', 'max:80'],
        ];
    }
}
