<?php
function vdp_support_role($userId, $role): bool {
    return !empty($userId) && in_array($role, ['admin','staff'], true);
}
function vdp_support_csrf(string $session, string $sent): bool {
    return $session !== '' && hash_equals($session, $sent);
}
function vdp_support_id($value): int {
    return max(0, (int)$value);
}
function vdp_support_message($value, callable $length): array {
    $message = trim((string)$value);
    $error = ($message === '' || $length($message) > 3000)
        ? 'Tin nhắn phải có từ 1 đến 3.000 ký tự.' : null;
    return ['message'=>$message, 'error'=>$error];
}
function vdp_support_mode(string $mode, int $staffId): array {
    if (!in_array($mode, ['bot','human','closed'], true)) {
        return ['error'=>'Trạng thái không hợp lệ.', 'assigned_to'=>null];
    }
    return ['error'=>null, 'assigned_to'=>$mode === 'human' ? $staffId : null];
}
