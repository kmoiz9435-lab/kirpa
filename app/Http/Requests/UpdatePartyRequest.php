<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePartyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'party_name' => trim((string) $this->input('party_name', '')),
            'mobile' => trim((string) $this->input('mobile', '')),
            'whatsapp' => $this->filled('whatsapp') ? trim((string) $this->input('whatsapp')) : null,
            'email' => $this->filled('email') ? trim((string) $this->input('email')) : null,
            'city' => $this->filled('city') ? trim((string) $this->input('city')) : null,
            'status' => $this->filled('status') ? $this->input('status') : ($this->route('party')?->status ?? 'active'),
        ]);
    }

    public function rules(): array
    {
        $id = $this->route('party')?->id;

        return [
            'party_name' => ['required', 'string', 'max:150', Rule::unique('parties', 'party_name')->ignore($id)],
            'party_type' => ['required', Rule::in(['customer', 'supplier', 'both'])],
            'mobile' => [
                'required', 'string', 'max:20', 'regex:/^[0-9+()\s.-]{7,20}$/',
                Rule::unique('parties', 'mobile')->ignore($id),
            ],
            'whatsapp' => ['nullable', 'string', 'max:20', 'regex:/^[0-9+()\s.-]{7,20}$/'],
            'email' => ['nullable', 'email:rfc', 'max:150'],
            'address' => ['nullable', 'string', 'max:500'],
            'city' => ['nullable', 'string', 'max:100'],
            'opening_receivable' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
            'opening_payable' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ];
    }

    public function messages(): array
    {
        return [
            'party_name.unique' => 'A party with this name already exists.',
            'mobile.unique' => 'This mobile number is already registered to another party.',
            'mobile.regex' => 'Enter a valid mobile number (7–20 digits, spaces or + allowed).',
            'whatsapp.regex' => 'Enter a valid WhatsApp number.',
            'email.email' => 'Enter a valid email address.',
            'opening_receivable.min' => 'Opening receivable cannot be negative.',
            'opening_payable.min' => 'Opening payable cannot be negative.',
            'status.in' => 'Please choose a valid status.',
        ];
    }
}
