<?php
function vdp_purchase_update(array &$cart, int $id, $action): void {
    if (isset($cart[$id])) {
        if ($action === 'plus') $cart[$id]++;
        elseif ($action === 'minus') {
            $cart[$id]--;
            if ($cart[$id] <= 0) unset($cart[$id]);
        }
    }
}
function vdp_purchase_add(array &$cart, int $id) {
    $cart[$id] = isset($cart[$id]) ? $cart[$id] + 1 : 1;
    return array_sum($cart);
}
function vdp_purchase_subtotal($price, $qty) { return $price * $qty; }
function vdp_purchase_total(array $items) {
    $total = 0;
    foreach ($items as $item) $total += $item['subtotal'];
    return $total;
}
function vdp_purchase_coupon_code($code): string { return strtoupper(trim($code)); }
function vdp_purchase_amounts($total, $discount): array {
    $after = $total - $discount;
    $vat = $after * 0.10;
    return ['after_discount'=>$after, 'vat'=>$vat, 'final_total'=>round($after + $vat, 0)];
}
function vdp_purchase_checkout_data(array $post): array {
    return ['fullname'=>trim($post['fullname'] ?? ''), 'phone'=>trim($post['phone'] ?? ''), 'address'=>trim($post['address'] ?? ''), 'method'=>$post['payment_method'] ?? 'COD'];
}
function vdp_purchase_checkout_error(array $data, $coupon_error, $coupon_code) {
    if (!in_array($data['method'], ['COD','BANK','MOMO','VNPAY'], true)) return 'Phương thức thanh toán không hợp lệ.';
    if ($coupon_error !== '' && $coupon_code !== '') return $coupon_error;
    if ($data['fullname'] === '' || $data['phone'] === '' || $data['address'] === '') return 'Vui lòng nhập đầy đủ họ tên, số điện thoại và địa chỉ nhận hàng.';
    return '';
}
