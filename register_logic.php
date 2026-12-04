<?php
// Logic đăng ký độc lập với HTTP, session và MySQL.
function vdp_register_validate(string $fullname, string $email, string $password): array {
    $fullname = trim($fullname);
    $email = trim($email);
    $password = trim($password);
    $error = null;
    if ($fullname === '' || $email === '' || $password === '') {
        $error = 'Vui lòng nhập đầy đủ thông tin!';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Địa chỉ email không hợp lệ!';
    }
    return compact('fullname', 'email', 'password', 'error');
}
function vdp_register_account(array $data): array {
    if ($data['error'] !== null) throw new InvalidArgumentException($data['error']);
    return ['fullname' => $data['fullname'], 'email' => $data['email'],
        'password' => password_hash($data['password'], PASSWORD_BCRYPT), 'role' => 'customer'];
}
