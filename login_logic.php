<?php
function vdp_login_validate($email, $password): array {
    $email = trim($email ?? '');
    $password = (string)($password ?? '');
    $error = null;
    if ($email === '' || $password === '') {
        $error = 'Vui lòng nhập đầy đủ thông tin!';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Địa chỉ email không hợp lệ!';
    }
    return ['email' => $email, 'password' => $password, 'error' => $error];
}
function vdp_login_verify(string $password, string $storedPassword): bool {
    return password_verify($password, $storedPassword);
}
function vdp_login_role(string $role): ?array {
    if (!in_array($role, ['customer', 'admin', 'staff'], true)) return null;
    $scope = $role === 'customer' ? 'customer' : 'office';
    $redirect = ['customer' => 'index.php', 'admin' => 'admin_users.php', 'staff' => 'staff_dashboard.php'];
    return ['scope' => $scope, 'otherScope' => $scope === 'customer' ? 'office' : 'customer', 'redirect' => $redirect[$role]];
}
