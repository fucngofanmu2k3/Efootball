<?php
function orderPaymentView(array $order): array {
    $total = max(0, (int)$order['total_amount']);
    $cod = $order['payment_method'] === 'COD';
    $amount = $cod ? min(100000, $total) : $total;
    $state = ['needsPayment'=>false,'amount'=>$amount,'title'=>'Payment details','message'=>'Please track your order for updates.'];
    if ($order['status'] === 'cancelled') {
        return array_merge($state,['title'=>'Order cancelled','message'=>'This order has been cancelled. No bank transfer is required.']);
    }
    if ($order['payment_status'] === 'paid' || $total === 0) {
        return array_merge($state,['amount'=>$total,'title'=>'Paid','message'=>'The store has confirmed your payment. No further bank transfer is required.']);
    }
    if ($cod && $order['payment_status'] === 'deposit_paid') {
        $remaining = number_format(max(0,$total-$amount),0,'.',',');
        return array_merge($state,['title'=>'COD deposit received','message'=>"The store has confirmed your deposit. Remaining balance due on delivery: $remaining ₫."]);
    }
    if ($order['status'] === 'pending' && ((!$cod && $order['payment_status'] === 'unpaid') || ($cod && in_array($order['payment_status'],['unpaid','deposit_unpaid'],true)))) {
        return array_merge($state,['needsPayment'=>true,'title'=>$cod?'Scan to pay the COD deposit':'Scan to pay','message'=>$cod?'Your order is awaiting a deposit.':'Your order is awaiting payment.']);
    }
    return array_merge($state,['title'=>'Your order is being processed','message'=>'Track your order or contact the store to check your payment.']);
}
