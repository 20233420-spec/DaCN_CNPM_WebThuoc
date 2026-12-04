<?php
error_reporting(E_ALL);
ini_set('display_errors', '1');

require_once __DIR__ . '/config/session.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/login_logic.php';

$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login'])) {
    $input = vdp_login_validate($_POST['email'] ?? '', $_POST['password'] ?? '');
    $email = $input['email'];
    $password = $input['password'];
    if ($input['error'] !== null) {
        $err = $input['error'];
    } else {
        $stmt = $conn->prepare(
            'SELECT id, fullname, password, role FROM users WHERE email = ? LIMIT 1'
        );

        if (!$stmt) {
            $err = 'Lỗi hệ thống khi chuẩn bị truy vấn đăng nhập!';
        } else {
            $stmt->bind_param('s', $email);

            if (!$stmt->execute()) {
                $err = 'Không thể thực hiện đăng nhập. Vui lòng thử lại!';
            } else {
                $result = $stmt->get_result();

                if ($result && $result->num_rows === 1) {
                    $user = $result->fetch_assoc();
                    $storedPassword = (string)($user['password'] ?? '');

                    if (vdp_login_verify($password, $storedPassword)) {
                        $role = (string)($user['role'] ?? '');

                        $roleInfo = vdp_login_role($role);
                        if ($roleInfo === null) {
                            $err = 'Tài khoản chưa được phân quyền hợp lệ. Vui lòng liên hệ quản trị viên.';
                        } else {
                            $scope = $roleInfo['scope'];
                            $otherScope = $roleInfo['otherScope'];

                            // Không cho phép phiên customer và office cũ cùng tồn tại trên trình duyệt.
                            // Hủy phiên đối diện trước khi tạo phiên mới.
                            vd_session_destroy_scope($otherScope);
                            vd_session_start($scope);

                            $previousId = (int)($_SESSION['user_id'] ?? 0);
                            if ($previousId !== (int)$user['id']) {
                                // Chỉ giữ giỏ hàng guest khi chuyển guest -> customer.
                                $guestCart = ($scope === 'customer' && $previousId === 0)
                                    ? ($_SESSION['cart'] ?? [])
                                    : [];

                                $_SESSION = [];
                                if (!empty($guestCart)) {
                                    $_SESSION['cart'] = $guestCart;
                                }
                            }

                            session_regenerate_id(true);

                            $_SESSION['user_id'] = (int)$user['id'];
                            $_SESSION['fullname'] = (string)$user['fullname'];
                            $_SESSION['customer_name'] = (string)$user['fullname'];
                            $_SESSION['email'] = $email;
                            $_SESSION['role'] = $role;

                            // Không sử dụng thông tin liên hệ guest cũ cho tài khoản vừa đăng nhập.
                            unset($_SESSION['customer_phone'], $_SESSION['customer_fullname']);

                            header('Location: ' . $roleInfo['redirect']);
                            exit;
                        }
                    } else {
                        $err = 'Sai mật khẩu!';
                    }
                } else {
                    $err = 'Email không tồn tại!';
                }
            }

            $stmt->close();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Đăng nhập hệ thống</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="css/login.css">
</head>
<body>
    <div class="login-box">
        <div class="logo">Viet Duc Pharmacy</div>

        <?php if ($err !== ''): ?>
            <div class="alert alert-danger text-center p-2">
                <?= htmlspecialchars($err, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="">
            <div class="mb-3">
                <label for="email" class="form-label fw-bold">Email</label>
                <input
                    type="email"
                    id="email"
                    name="email"
                    class="form-control"
                    placeholder="example@email.com"
                    value="<?= htmlspecialchars($_POST['email'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                    autocomplete="username"
                    required
                >
            </div>

            <div class="mb-3">
                <label for="password" class="form-label fw-bold">Mật khẩu</label>
                <input
                    type="password"
                    id="password"
                    name="password"
                    class="form-control"
                    placeholder="••••••••"
                    autocomplete="current-password"
                    required
                >
            </div>

            <button type="submit" name="login" value="1" class="btn btn-primary w-100">
                ĐĂNG NHẬP
            </button>

            <div class="text-end mt-2">
                <a href="forgot_password.php" class="text-decoration-none">Quên mật khẩu?</a>
            </div>

            <div class="text-center mt-3">
                Chưa có tài khoản?
                <a href="register.php" class="fw-bold text-decoration-none">Đăng ký ngay</a>
            </div>
        </form>
    </div>
</body>
</html>
