<?php
$p = \App\Models\Purchase::first();
echo 'purchase grand='.$p->grand_total.' paid='.$p->paid_amount.' due='.$p->due_amount.' status='.$p->return_status."\n";
foreach (\App\Models\PurchaseReturn::all() as $r) {
    echo $r->return_number.'|'.$r->settlement.'|amount='.$r->return_amount.'|adj='.$r->adjustment_amount.'|'.$r->status."\n";
}
foreach (\App\Models\PurchasePayment::all() as $pay) {
    echo 'payment '.$pay->transaction_number.'|'.$pay->method.'|'.$pay->amount."\n";
}
echo 'stock='.\App\Models\ProductStock::where('product_id', 1)->value('quantity')."\n";
