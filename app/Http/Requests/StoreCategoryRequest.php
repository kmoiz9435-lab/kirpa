<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'category_name' => trim((string) $this->input('category_name', '')),
            'category_code' => strtoupper(trim((string) $this->input('category_code', ''))),
        ]);
    }

    public function rules(): array
    {
        return [
            'category_name' => ['required', 'string', 'max:100', 'unique:categories,category_name'],
            'category_code' => [
                'required',
                'string',
                'max:50',
                'regex:/^[A-Za-z0-9][A-Za-z0-9._-]*$/',
                'unique:categories,category_code',
            ],
            'description' => ['nullable', 'string', 'max:255'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ];
    }

    public function messages(): array
    {
        return [
            'category_name.unique' => 'A category with this name already exists.',
            'category_code.unique' => 'This category code is already in use.',
            'category_code.regex' => 'The code may only contain letters, numbers, dots, dashes and underscores.',
            'status.in' => 'Please choose a valid status.',
        ];
    }
}
