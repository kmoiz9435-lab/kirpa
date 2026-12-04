<?php

namespace App\Services;

use App\Models\Product;
use Illuminate\Support\Facades\DB;

/**
 * Weighted average costing (never uses sale price):
 *
 *   opening value  = opening_stock × product.purchase_price
 *   purchase value = Σ (active purchase item quantity × its purchase price)
 *   average cost   = (opening value + purchase value) / (opening qty + purchased qty)
 *   stock value    = current on-hand quantity × average cost
 *
 * "Active" means the parent purchase is confirmed. Cancelled purchases are
 * excluded, and edited purchases keep only their current lines, so no line is
 * counted twice. When there is no costable quantity, the product's purchase
 * price is used as the average (the resulting value is zero when stock is 0).
 * The product's purchase_price is the best available proxy for opening cost
 * because Step 3 did not store a separate opening cost column.
 */
class StockValuationService
{
    public function averageCost(Product $product): float
    {
        $openingQuantity = (float) $product->opening_stock;
        $openingValue = $openingQuantity * (float) $product->purchase_price;

        $totals = DB::table('purchase_items')
            ->join('purchases', 'purchases.id', '=', 'purchase_items.purchase_id')
            ->where('purchase_items.product_id', $product->id)
            ->where('purchases.status', 'confirmed')
            ->selectRaw('COALESCE(SUM(purchase_items.quantity), 0) AS quantity,
                         COALESCE(SUM(purchase_items.quantity * purchase_items.purchase_price), 0) AS value')
            ->first();

        $purchaseQuantity = (float) ($totals->quantity ?? 0);
        $purchaseValue = (float) ($totals->value ?? 0);

        // Goods sent back to a supplier are no longer part of the cost base.
        // Only approved returns are excluded; cancelling a return restores them.
        $returned = DB::table('purchase_return_items')
            ->join('purchase_returns', 'purchase_returns.id', '=', 'purchase_return_items.purchase_return_id')
            ->where('purchase_return_items.product_id', $product->id)
            ->where('purchase_returns.status', 'approved')
            ->selectRaw('COALESCE(SUM(purchase_return_items.quantity), 0) AS quantity,
                         COALESCE(SUM(purchase_return_items.quantity * purchase_return_items.unit_price), 0) AS value')
            ->first();

        $purchaseQuantity = round($purchaseQuantity - (float) ($returned->quantity ?? 0), 3);
        $purchaseValue = round($purchaseValue - (float) ($returned->value ?? 0), 2);

        $totalQuantity = $openingQuantity + $purchaseQuantity;

        if ($totalQuantity <= 0) {
            return round((float) $product->purchase_price, 4);
        }

        return round(($openingValue + $purchaseValue) / $totalQuantity, 4);
    }

    public function stockValue(Product $product, ?float $quantity = null): float
    {
        $onHand = $quantity ?? (float) ($product->stock?->quantity ?? 0);

        return round($onHand * $this->averageCost($product), 2);
    }

    public function totalValue(): float
    {
        return round(Product::query()->with('stock')->get()->sum(function (Product $product) {
            return $this->stockValue($product);
        }), 2);
    }
}
