
<?php
/**
 * VIET DUC PHARMACY
 * Chức năng: Quên mật khẩu - Khôi phục mật khẩu qua Gmail
 */

require_once __DIR__ . '/config/session.php';
vd_session_start('customer');

require_once __DIR__ . '/config/db.php';

$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $email = trim($_POST['email'] ?? '');

    // 1. Kiểm tra email
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

        $error = 'Vui lòng nhập địa chỉ email hợp lệ.';

    } else {

        // 2. Kiểm tra file cấu hình SMTP và PHPMailer
        $configFile = __DIR__ . '/config/chat_config.php';
        $autoload = __DIR__ . '/vendor/autoload.php';

        if (!file_exists($configFile)) {

            $error = 'Không tìm thấy file config/chat_config.php.';

        } elseif (!file_exists($autoload)) {

            $error = 'Không tìm thấy thư viện PHPMailer.';

        } else {

            $cfg = require $configFile;
            require_once $autoload;

            if (
                empty($cfg['mail_enabled']) ||
                empty($cfg['smtp_username']) ||
                empty($cfg['smtp_password'])
            ) {

                $error = 'Cấu hình SMTP chưa đầy đủ.';

            } elseif (
                !class_exists(
                    \PHPMailer\PHPMailer\PHPMailer::class
                )
            ) {

                $error = 'PHPMailer chưa được cài đặt đúng.';

            } else {

                // 3. Tìm tài khoản theo email
                $stmt = $conn->prepare(
                    "SELECT id, fullname, email
                     FROM users
                     WHERE email = ?
                     LIMIT 1"
                );

                if (!$stmt) {

                    error_log('SQL ERROR: ' . $conn->error);
                    $error = 'Không thể truy vấn dữ liệu người dùng.';

                } else {

                    $stmt->bind_param('s', $email);
                    $stmt->execute();

                    $user = $stmt->get_result()->fetch_assoc();

                    $stmt->close();

                    if (!$user) {

                        $error = 'Email chưa được đăng ký trong hệ thống.';

                    } else {

                        $userId = (int)$user['id'];

                        // 4. Kiểm tra giới hạn gửi email trong 60 giây
                        $check = $conn->prepare(
                            "SELECT id
                             FROM password_resets
                             WHERE user_id = ?
                             AND created_at > DATE_SUB(NOW(), INTERVAL 60 SECOND)
                             LIMIT 1"
                        );

                        if (!$check) {

                            error_log('SQL ERROR: ' . $conn->error);
                            $error = 'Không thể kiểm tra yêu cầu khôi phục mật khẩu.';

                        } else {

                            $check->bind_param('i', $userId);
                            $check->execute();

                            $recent = $check->get_result()->fetch_assoc();

                            $check->close();

                            if ($recent) {

                                $error = 'Bạn vừa yêu cầu khôi phục mật khẩu. Vui lòng thử lại sau 60 giây.';

                            } else {

                                try {

                                    // 5. Xóa token cũ của tài khoản
                                    $delete = $conn->prepare(
                                        "DELETE FROM password_resets
                                         WHERE user_id = ?"
                                    );

                                    if (!$delete) {
                                        throw new Exception(
                                            'Không thể xóa token cũ.'
                                        );
                                    }

                                    $delete->bind_param('i', $userId);
                                    $delete->execute();
                                    $delete->close();

                                    // 6. Tạo token bảo mật
                                    $token = bin2hex(random_bytes(32));

                                    // Chỉ lưu mã băm vào database
                                    $tokenHash = hash('sha256', $token);

                                    // 7. Lưu token vào database
                                    $insert = $conn->prepare(
                                        "INSERT INTO password_resets
                                        (
                                            user_id,
                                            token_hash,
                                            expires_at,
                                            created_at
                                        )
                                        VALUES
                                        (
                                            ?,
                                            ?,
                                            DATE_ADD(NOW(), INTERVAL 30 MINUTE),
                                            NOW()
                                        )"
                                    );

                                    if (!$insert) {
                                        throw new Exception(
                                            'Không thể tạo yêu cầu khôi phục.'
                                        );
                                    }

                                    $insert->bind_param(
                                        'is',
                                        $userId,
                                        $tokenHash
                                    );

                                    if (!$insert->execute()) {
                                        throw new Exception(
                                            'Không thể lưu token khôi phục.'
                                        );
                                    }

                                    $insert->close();

                                    // 8. Tạo đường dẫn khôi phục
                                    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';

                                    $scriptDir = rtrim(
                                        dirname($_SERVER['SCRIPT_NAME']),
                                        '/\\'
                                    );

                                    $resetUrl =
                                        'http://' . $host .
                                        $scriptDir .
                                        '/reset_password.php?token=' .
                                        urlencode($token);

                                    // 9. Khởi tạo PHPMailer
                                    $mail = new \PHPMailer\PHPMailer\PHPMailer(true);

                                    $mail->CharSet = 'UTF-8';

                                    // Sử dụng SMTP Gmail
                                    $mail->isSMTP();

                                    $mail->Host = $cfg['smtp_host']
                                        ?? 'smtp.gmail.com';

                                    $mail->SMTPAuth = true;

                                    $mail->Username = $cfg['smtp_username'];

                                    // Bỏ dấu cách trong mật khẩu ứng dụng Gmail
                                    $mail->Password = preg_replace(
                                        '/\s+/',
                                        '',
                                        $cfg['smtp_password']
                                    );

                                    $mail->SMTPSecure =
                                        \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;

                                    $mail->Port = (int)(
                                        $cfg['smtp_port'] ?? 587
                                    );

                                    // Thông tin người gửi
                                    $mail->setFrom(
                                        $mail->Username,
                                        $cfg['mail_from_name']
                                            ?? 'VIET DUC PHARMACY'
                                    );

                                    // Người nhận
                                    $mail->addAddress(
                                        $user['email'],
                                        $user['fullname'] ?? ''
                                    );

                                    $mail->isHTML(true);

                                    $mail->Subject =
                                        'Khoi phuc mat khau - VIET DUC PHARMACY';

                                    // Nội dung email
                                    $safeName = htmlspecialchars(
                                        $user['fullname'] ?? 'Khách hàng',
                                        ENT_QUOTES,
                                        'UTF-8'
                                    );

                                    $safeUrl = htmlspecialchars(
                                        $resetUrl,
                                        ENT_QUOTES,
                                        'UTF-8'
                                    );

                                    $mail->Body = '
                                    <!DOCTYPE html>
                                    <html lang="vi">
                                    <head>
                                        <meta charset="UTF-8">
                                    </head>

                                    <body style="
                                        font-family: Arial, sans-serif;
                                        line-height: 1.6;
                                        color: #333;
                                    ">

                                        <div style="
                                            max-width: 600px;
                                            margin: 20px auto;
                                            padding: 25px;
                                            border: 1px solid #ddd;
                                            border-radius: 10px;
                                        ">

                                            <h2 style="color:#0d6efd;">
                                                VIET DUC PHARMACY
                                            </h2>

                                            <h3>Khôi phục mật khẩu</h3>

                                            <p>
                                                Xin chào <strong>' .
                                                $safeName .
                                                '</strong>,
                                            </p>

                                            <p>
                                                Hệ thống nhận được yêu cầu
                                                đặt lại mật khẩu cho tài khoản
                                                của bạn.
                                            </p>

                                            <p>
                                                Vui lòng nhấn nút bên dưới
                                                để tạo mật khẩu mới:
                                            </p>

                                            <p style="margin:25px 0;">

                                                <a href="' . $safeUrl . '"
                                                   style="
                                                    display:inline-block;
                                                    padding:12px 25px;
                                                    background:#0d6efd;
                                                    color:#ffffff;
                                                    text-decoration:none;
                                                    border-radius:6px;
                                                    font-weight:bold;
                                                   ">
                                                    ĐẶT LẠI MẬT KHẨU
                                                </a>

                                            </p>

                                            <p>
                                                Liên kết chỉ có hiệu lực
                                                trong <strong>30 phút</strong>.
                                            </p>

                                            <p>
                                                Nếu bạn không thực hiện
                                                yêu cầu này, hãy bỏ qua email.
                                            </p>

                                            <hr>

                                            <p style="
                                                font-size:12px;
                                                color:#888;
                                            ">
                                                Email tự động từ hệ thống
                                                VIET DUC PHARMACY.
                                                Vui lòng không trả lời email này.
                                            </p>

                                        </div>

                                    </body>
                                    </html>';

                                    $mail->AltBody =
                                        "Xin chào " .
                                        ($user['fullname'] ?? '') .
                                        "\n\n" .
                                        "Truy cập liên kết sau để đặt lại mật khẩu:\n" .
                                        $resetUrl .
                                        "\n\nLiên kết hết hạn sau 30 phút.";

                                    // 10. Gửi email
                                    $mail->send();

                                    // Chỉ thành công khi PHPMailer gửi không báo lỗi
                                    $message =
                                        'Đã gửi liên kết khôi phục mật khẩu. Vui lòng kiểm tra hộp thư Gmail và mục Spam.';

                                } catch (\Throwable $e) {

                                    // Ghi lỗi để kiểm tra trong PHP error log
                                    error_log(
                                        'FORGOT PASSWORD ERROR: ' .
                                        $e->getMessage()
                                    );

                                    // Nếu gửi email lỗi, xóa token vừa tạo
                                    $delete = $conn->prepare(
                                        "DELETE FROM password_resets
                                         WHERE user_id = ?"
                                    );

                                    if ($delete) {
                                        $delete->bind_param(
                                            'i',
                                            $userId
                                        );

                                        $delete->execute();
                                        $delete->close();
                                    }

                                    $error =
                                        'Không gửi được email khôi phục. Vui lòng kiểm tra cấu hình SMTP hoặc thử lại sau.';
                                }
                            }
                        }
                    }
                }
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="vi">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1">

    <title>Quên mật khẩu - Viet Duc Pharmacy</title>

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >

    <link rel="stylesheet" href="css/login.css">

</head>

<body>

<div class="login-box">

    <div class="logo">
        Viet Duc Pharmacy
    </div>

    <h5 class="text-center mb-3">
        Khôi phục mật khẩu
    </h5>

    <!-- Hiển thị lỗi -->
    <?php if (!empty($error)): ?>

        <div class="alert alert-danger">
            <?= htmlspecialchars(
                $error,
                ENT_QUOTES,
                'UTF-8'
            ) ?>
        </div>

    <?php endif; ?>

    <!-- Hiển thị thông báo thành công -->
    <?php if (!empty($message)): ?>

        <div class="alert alert-success">
            <?= htmlspecialchars(
                $message,
                ENT_QUOTES,
                'UTF-8'
            ) ?>
        </div>

    <?php endif; ?>

    <!-- Form khôi phục mật khẩu -->
    <form method="POST" autocomplete="on">

        <div class="mb-3">

            <label class="form-label fw-bold">
                Email đã đăng ký
            </label>

            <input
                type="email"
                name="email"
                class="form-control"
                placeholder="example@email.com"
                required
                autocomplete="email"
            >

        </div>

        <button
            type="submit"
            class="btn btn-primary w-100"
        >
            GỬI LIÊN KẾT KHÔI PHỤC
        </button>

        <div class="text-center mt-3">

            <a href="login.php">
                Quay lại đăng nhập
            </a>

        </div>

    </form>

</div>

</body>
</html>
