<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProductRequest extends FormRequest
{
    /**
     * Authorization is enforced by ProductPolicy through
     * Controller::authorizeResource().
     */
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'product_name' => trim((string) $this->input('product_name', '')),
            'purchase_price' => $this->filled('purchase_price') ? $this->input('purchase_price') : 0,
            'sale_price' => $this->filled('sale_price') ? $this->input('sale_price') : 0,
        ]);
    }

    public function rules(): array
    {
        return [
            'product_name' => ['required', 'string', 'max:150'],
            'category_id' => ['required', 'integer', Rule::exists('categories', 'id')->where('status', 'active')],
            'unit_id' => ['required', 'integer', Rule::exists('units', 'id')->where('status', 'active')],
            'purchase_price' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
            'sale_price' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
            'opening_stock' => ['nullable', 'numeric', 'min:0', 'max:99999999999.999'],
            'minimum_stock' => ['nullable', 'numeric', 'min:0', 'max:99999999999.999'],
            'description' => ['nullable', 'string', 'max:1000'],
            'product_image' => [
                'nullable',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:'.config('products.image_max_kb', 2048),
            ],
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ];
    }

    public function messages(): array
    {
        return [
            'sku.unique' => 'This SKU is already used by another product.',
            'sku.regex' => 'The SKU may only contain letters, numbers, dots, dashes and underscores.',
            'barcode.unique' => 'This barcode is already used by another product.',
            'category_id.exists' => 'Please choose an active category.',
            'unit_id.exists' => 'Please choose an active unit.',
            'product_image.image' => 'The product image must be a valid image file.',
            'product_image.mimes' => 'The product image must be a JPG, PNG or WEBP file.',
            'product_image.max' => 'The product image may not be larger than 2 MB.',
        ];
    }
}
