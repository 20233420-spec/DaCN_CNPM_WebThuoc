<?php
require_once __DIR__ . '/config/session.php';
vd_session_start('customer');
require_once __DIR__ . '/config/db.php';

$token = trim($_GET['token'] ?? $_POST['token'] ?? '');
$valid = false;
$error = '';
$success = '';

if ($token !== '' && preg_match('/^[a-f0-9]{64}$/', $token)) {
    $tokenHash = hash('sha256', $token);
    $stmt = $conn->prepare(
        'SELECT id, user_id FROM password_resets
         WHERE token_hash = ? AND expires_at > NOW() LIMIT 1'
    );
    if ($stmt) {
        $stmt->bind_param('s', $tokenHash);
        $stmt->execute();
        $reset = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        $valid = (bool)$reset;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$valid) {
        $error = 'Liên kết không hợp lệ hoặc đã hết hạn. Vui lòng yêu cầu liên kết mới.';
    } else {
        $password = $_POST['password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';

        if (strlen($password) < 8) {
            $error = 'Mật khẩu mới phải có ít nhất 8 ký tự.';
        } elseif ($password !== $confirm) {
            $error = 'Mật khẩu xác nhận không khớp.';
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $conn->begin_transaction();
            try {
                $update = $conn->prepare('UPDATE users SET password = ? WHERE id = ?');
                $uid = (int)$reset['user_id'];
                $update->bind_param('si', $hash, $uid);
                $update->execute();
                $update->close();

                // Xóa toàn bộ token của tài khoản sau khi đổi mật khẩu thành công.
                $delete = $conn->prepare('DELETE FROM password_resets WHERE user_id = ?');
                $delete->bind_param('i', $uid);
                $delete->execute();
                $delete->close();

                $conn->commit();
                $valid = false;
                $success = 'Đổi mật khẩu thành công. Bạn có thể đăng nhập bằng mật khẩu mới.';
            } catch (Throwable $e) {
                $conn->rollback();
                error_log('Password reset update error: ' . $e->getMessage());
                $error = 'Không thể cập nhật mật khẩu lúc này. Vui lòng thử lại.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Đặt lại mật khẩu - Viet Duc Pharmacy</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="css/login.css">
</head>
<body>
<div class="login-box">
    <div class="logo">Viet Duc Pharmacy</div>
    <h5 class="text-center mb-3">Đặt mật khẩu mới</h5>
    <?php if ($error): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>
    <?php if ($success): ?>
        <div class="alert alert-success">
            <?= htmlspecialchars($success, ENT_QUOTES, 'UTF-8') ?>
            <div class="mt-2"><a href="login.php">Đăng nhập ngay</a></div>
        </div>
    <?php elseif ($valid): ?>
        <form method="POST">
            <input type="hidden" name="token" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
            <div class="mb-3">
                <label class="form-label fw-bold">Mật khẩu mới</label>
                <input type="password" name="password" class="form-control" minlength="8" required autocomplete="new-password">
            </div>
            <div class="mb-3">
                <label class="form-label fw-bold">Xác nhận mật khẩu</label>
                <input type="password" name="confirm_password" class="form-control" minlength="8" required autocomplete="new-password">
            </div>
            <button type="submit" class="btn btn-primary w-100">CẬP NHẬT MẬT KHẨU</button>
        </form>
    <?php elseif (!$error): ?>
        <div class="alert alert-warning">Liên kết không hợp lệ hoặc đã hết hạn.</div>
        <a href="forgot_password.php">Yêu cầu liên kết mới</a>
    <?php endif; ?>
</div>
</body>
</html>
