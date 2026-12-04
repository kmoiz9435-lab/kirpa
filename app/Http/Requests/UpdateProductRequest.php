<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProductRequest extends FormRequest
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
            'sku' => strtoupper(trim((string) $this->input('sku', ''))),
            'barcode' => $this->filled('barcode')
                ? strtoupper(trim((string) $this->input('barcode')))
                : null,
        ]);
    }

    public function rules(): array
    {
        $product = $this->route('product');
        $productId = $product?->id;

        return [
            'product_name' => ['required', 'string', 'max:150'],
            'sku' => [
                'required',
                'string',
                'max:64',
                'regex:/^[A-Za-z0-9][A-Za-z0-9._-]*$/',
                Rule::unique('products', 'sku')->ignore($productId),
            ],
            'barcode' => [
                'nullable',
                'string',
                'max:64',
                Rule::unique('products', 'barcode')->ignore($productId),
            ],
            // Keep the currently assigned lookup value valid on edit even when
            // it has since been deactivated; new assignments must be active.
            'category_id' => [
                'required',
                'integer',
                Rule::exists('categories', 'id')->where(function ($query) use ($product) {
                    $query->where('status', 'active');
                    if ($product) {
                        $query->orWhere('id', $product->category_id);
                    }
                }),
            ],
            'unit_id' => [
                'required',
                'integer',
                Rule::exists('units', 'id')->where(function ($query) use ($product) {
                    $query->where('status', 'active');
                    if ($product) {
                        $query->orWhere('id', $product->unit_id);
                    }
                }),
            ],
            'purchase_price' => ['required', 'numeric', 'min:0', 'max:9999999999.99'],
            'sale_price' => ['required', 'numeric', 'min:0', 'max:9999999999.99'],
            // Opening stock is locked after creation so stock history is never
            // overwritten by an ordinary product information edit.
            'minimum_stock' => ['nullable', 'numeric', 'min:0', 'max:99999999999.999'],
            'description' => ['nullable', 'string', 'max:1000'],
            'product_image' => [
                'nullable',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:'.config('products.image_max_kb', 2048),
            ],
            'remove_image' => ['nullable', 'boolean'],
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
