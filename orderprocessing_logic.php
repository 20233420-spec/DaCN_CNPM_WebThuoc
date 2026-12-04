<?php
function vdp_order_normalize($status) {
    if ($status === 'Đã duyệt') return 'processing';
    if ($status === 'Chờ xử lý') return 'pending';
    return $status;
}
function vdp_order_new_status($status) {
    return trim($status);
}
function vdp_order_can_transition($currentStatus, $newStatus): bool {
    $allowedTransitions = [
        'pending' => ['processing', 'cancelled'],
        'processing' => ['shipping', 'cancelled'],
        'shipping' => ['completed'],
    ];
    $currentStatus = vdp_order_normalize($currentStatus);
    return isset($allowedTransitions[$currentStatus]) && in_array($newStatus, $allowedTransitions[$currentStatus], true);
}
