<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreSaleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'party_id' => [
                'required', 'integer',
                Rule::exists('parties', 'id')->where(function ($query) {
                    $query->whereIn('party_type', ['customer', 'both'])
                        ->where('status', 'active');
                }),
            ],
            'warehouse_id' => ['nullable', 'integer', 'exists:warehouses,id'],
            'sale_order_id' => ['nullable', 'integer', 'exists:sale_orders,id'],
            'broker_id' => [
                'nullable', 'integer',
                Rule::exists('brokers', 'id')->where(function ($query) {
                    $query->whereIn('applicable_on', ['sales', 'both'])
                        ->where('status', 'active');
                }),
            ],
            'broker_commission_type' => ['nullable', Rule::in(['percent', 'fixed', 'per_unit'])],
            'broker_commission_rate' => ['nullable', 'numeric', 'min:0', 'max:99999999.9999'],
            'sale_date' => ['required', 'date', 'date_format:Y-m-d'],
            'truck_no' => ['nullable', 'string', 'max:60'],
            'gari_name' => ['nullable', 'string', 'max:120'],
            'is_pending_soda' => ['nullable', 'boolean'],
            'credit_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'due_date' => ['nullable', 'date', 'date_format:Y-m-d'],
            'discount_type' => ['required', Rule::in(['fixed', 'percent'])],
            'discount_value' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
            'freight_charges' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
            'other_charges' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
            'packing_amount' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
            'paid_amount' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.product_id' => [
                'required', 'integer',
                Rule::exists('products', 'id')->where('status', 'active'),
            ],
            'items.*.lot_id' => ['nullable', 'integer', Rule::exists('product_lots', 'id')],
            'items.*.quantity' => ['required', 'numeric', 'min:0.001', 'max:999999'],
            'items.*.gross_weight' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'items.*.tare_weight' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'items.*.claim_weight' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'items.*.net_weight' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'items.*.rate_type' => ['nullable', 'in:kg,40kg'],
            'items.*.claim_rate' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'items.*.sale_price' => ['required', 'numeric', 'min:0', 'max:99999999.99'],
            'items.*.discount' => ['nullable', 'numeric', 'min:0', 'max:99999999.99'],
            // Mixed Unit Sales: chosen sale unit per row. Conversion factor resolved server-side (product_units), never trusted.
            'items.*.unit_id' => ['nullable', 'integer', Rule::exists('units', 'id')],
            'items.*.unit_name' => ['nullable', 'string', 'max:60'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            $ids = collect($this->input('items', []))->pluck('product_id')->filter();

            if ($ids->count() !== $ids->unique()->count()) {
                $validator->errors()->add('items', 'The same product cannot be added twice to one sale.');
            }
        }];
    }

    public function messages(): array
    {
        return [
            'party_id.exists' => 'Select an active customer or a both-type party.',
            'items.min' => 'Add at least one product to the sale.',
            'items.*.quantity.min' => 'Quantity must be greater than zero.',
            'items.*.sale_price.min' => 'Sale price cannot be negative.',
        ];
    }
}
