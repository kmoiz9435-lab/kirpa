<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreUnitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'unit_name' => trim((string) $this->input('unit_name', '')),
            'short_name' => strtoupper(trim((string) $this->input('short_name', ''))),
        ]);
    }

    public function rules(): array
    {
        return [
            'unit_name' => ['required', 'string', 'max:100', 'unique:units,unit_name'],
            'short_name' => [
                'required',
                'string',
                'max:20',
                'regex:/^[A-Za-z0-9][A-Za-z0-9._-]*$/',
                'unique:units,short_name',
            ],
            'description' => ['nullable', 'string', 'max:255'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ];
    }

    public function messages(): array
    {
        return [
            'unit_name.unique' => 'A unit with this name already exists.',
            'short_name.unique' => 'This short name is already in use.',
            'short_name.regex' => 'The short name may only contain letters, numbers, dots, dashes and underscores.',
            'status.in' => 'Please choose a valid status.',
        ];
    }
}
