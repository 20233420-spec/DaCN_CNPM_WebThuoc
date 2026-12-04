<?php
/**
 * Helper dùng chung cho các file kiểm thử chức năng VIET DUC PHARMACY.
 * Đặt file này cùng thư mục với test_register.php, test_login.php, ...
 */

define('VDP_TEST_ROOT', __DIR__);

/** Thực hiện một test và trả về thông tin kết quả. */
function vdp_test(string $name, callable $callback, string $passDetail = 'Điều kiện kiểm tra được đáp ứng.', string $failDetail = 'Không tìm thấy điều kiện mong đợi trong mã nguồn hoặc cơ sở dữ liệu.'): array
{
    try {
        $result = $callback();
        if (is_array($result)) {
            $passed = (bool)($result['passed'] ?? false);
            $detail = (string)($result['detail'] ?? '');
        } else {
            $passed = (bool)$result;
            $detail = '';
        }

        return [
            'name' => $name,
            'status' => $passed ? 'PASS' : 'FAIL',
            'detail' => $detail !== '' ? $detail : ($passed ? $passDetail : $failDetail),
        ];
    } catch (Throwable $e) {
        return [
            'name' => $name,
            'status' => 'FAIL',
            'detail' => $e->getMessage(),
        ];
    }
}

/** Kiểm tra nội dung một file PHP bằng biểu thức chính quy. */
function vdp_has(string $relativeFile, string $pattern): bool
{
    $path = VDP_TEST_ROOT . DIRECTORY_SEPARATOR . ltrim($relativeFile, '/\\');
    if (!is_file($path) || !is_readable($path)) {
        return false;
    }

    $source = file_get_contents($path);
    if ($source === false) {
        return false;
    }

    // Mặc định dùng regex không phân biệt hoa thường và cho phép nhiều dòng.
    $delimiter = '~';
    $escapedPattern = str_replace($delimiter, '\\' . $delimiter, $pattern);
    return @preg_match($delimiter . $escapedPattern . $delimiter . 'is', $source) === 1;
}

/** Nạp kết nối MySQL theo cấu hình hiện có của project. */
function vdp_db(): ?mysqli
{
    static $db = null;
    static $attempted = false;

    if ($attempted) {
        return $db;
    }
    $attempted = true;

    $config = VDP_TEST_ROOT . '/config/db.php';
    if (!is_file($config)) {
        return null;
    }

    // config/db.php của project tạo biến $conn kiểu mysqli.
    try {
        require $config;
        if (isset($conn) && $conn instanceof mysqli && !$conn->connect_error) {
            $db = $conn;
        }
    } catch (Throwable $e) {
        error_log('VDP test DB: ' . $e->getMessage());
    }

    return $db;
}

/** Kiểm tra một bảng có tồn tại trong cơ sở dữ liệu đang cấu hình hay không. */
function vdp_table(string $table): bool
{
    // Chỉ chấp nhận tên bảng dạng identifier để tránh chèn SQL.
    if (!preg_match('/^[A-Za-z0-9_]+$/', $table)) {
        return false;
    }

    $db = vdp_db();
    if (!$db) {
        return false;
    }

    $stmt = $db->prepare('SHOW TABLES LIKE ?');
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param('s', $table);
    if (!$stmt->execute()) {
        $stmt->close();
        return false;
    }
    $result = $stmt->get_result();
    $exists = $result && $result->num_rows > 0;
    $stmt->close();
    return $exists;
}

/** Hiển thị bảng kết quả kiểm thử. */
function vdp_render(string $title, array $tests): void
{
    $total = count($tests);
    $passed = count(array_filter($tests, fn($t) => ($t['status'] ?? '') === 'PASS'));
    $failed = count(array_filter($tests, fn($t) => ($t['status'] ?? '') === 'FAIL'));
    

    header('Content-Type: text/html; charset=utf-8');
    ?>
    <!doctype html>
    <html lang="vi">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?></title>
        <style>
            body{font-family:Arial,sans-serif;background:#f4f6f9;color:#202938;margin:0;padding:28px}
            .wrap{max-width:1050px;margin:auto;background:#fff;padding:24px;border-radius:12px;box-shadow:0 3px 18px #00000012}
            h1{font-size:23px;margin:0 0 18px}.summary{display:flex;gap:12px;flex-wrap:wrap;margin-bottom:20px}
            .card{padding:12px 18px;border-radius:8px;background:#f1f5f9;min-width:100px}.card b{display:block;font-size:24px;margin-bottom:4px}
            table{width:100%;border-collapse:collapse}th,td{border:1px solid #d9dee7;padding:11px;text-align:left;vertical-align:top}
            th{background:#eef2f7}.PASS{color:#087443;font-weight:bold}.FAIL{color:#b42318;font-weight:bold}
            .note{margin-top:18px;color:#596579;font-size:13px;line-height:1.6}
        </style>
    </head>
    <body><main class="wrap">
        <h1><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?></h1>
        <section class="summary">
            <div class="card"><b><?= $total ?></b>Tổng test</div>
            <div class="card"><b style="color:#087443"><?= $passed ?></b>PASS</div>
            <div class="card"><b style="color:#b42318"><?= $failed ?></b>FAIL</div>
            
        </section>
        <table>
            <thead><tr><th style="width:55px">STT</th><th>Test case</th><th style="width:110px">Trạng thái</th><th>Chi tiết</th></tr></thead>
            <tbody>
            <?php foreach ($tests as $i => $test): ?>
                <tr>
                    <td><?= $i + 1 ?></td>
                    <td><?= htmlspecialchars((string)($test['name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                    <td class="<?= htmlspecialchars((string)($test['status'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars((string)($test['status'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= htmlspecialchars((string)($test['detail'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <p class="note">Lưu ý: PASS chỉ xác nhận điều kiện mà test case này kiểm tra. Các bài kiểm tra mã nguồn/cấu trúc không thay thế cho kiểm thử thao tác thực tế trên giao diện.</p>
    </main></body></html>
    <?php
}
