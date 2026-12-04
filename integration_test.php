<?php
/**
 * integration_test.php
 * Bộ kiểm tra tích hợp cho VIET DUC PHARMACY.
 *
 * Đặt file này tại thư mục gốc BANTHUOC_chot, cùng cấp với config/.
 * File chỉ kiểm tra kết nối, cấu hình, cấu trúc và sự hiện diện module.
 * Không tạo/sửa/xóa dữ liệu và không thực hiện giao dịch VNPay thật.
 */

date_default_timezone_set('Asia/Ho_Chi_Minh');

$tests = [];

function integrationTest(string $name, callable $callback): void
{
    global $tests;
    try {
        $result = $callback();
        if (is_array($result)) {
            $passed = (bool)($result['passed'] ?? false);
            $detail = (string)($result['detail'] ?? '');
        } else {
            $passed = (bool)$result;
            $detail = '';
        }
        $tests[] = [
            'name' => $name,
            'status' => $passed ? 'PASS' : 'FAIL',
            'detail' => $detail
        ];
    } catch (Throwable $e) {
        $tests[] = [
            'name' => $name,
            'status' => 'ERROR',
            'detail' => $e->getMessage()
        ];
    }
}

function projectFile(string $relativePath): string
{
    return __DIR__ . DIRECTORY_SEPARATOR . str_replace(
        ['/', '\\'],
        DIRECTORY_SEPARATOR,
        $relativePath
    );
}

function tableExists(mysqli $db, string $table): bool
{
    $sql = "SELECT COUNT(*) AS total
            FROM INFORMATION_SCHEMA.TABLES
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?";
    $stmt = $db->prepare($sql);
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param('s', $table);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return (int)($row['total'] ?? 0) > 0;
}

function columnExists(mysqli $db, string $table, string $column): bool
{
    $sql = "SELECT COUNT(*) AS total
            FROM INFORMATION_SCHEMA.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = ? AND COLUMN_NAME = ?";
    $stmt = $db->prepare($sql);
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param('ss', $table, $column);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return (int)($row['total'] ?? 0) > 0;
}

/* 1. Kiểm tra các tệp cấu hình và module có trong source code. */
integrationTest('Tệp cấu hình kết nối cơ sở dữ liệu tồn tại', function () {
    return is_file(projectFile('config/db.php'));
});

integrationTest('Tệp cấu hình VNPay Sandbox tồn tại', function () {
    return is_file(projectFile('config/vnpay_config.php'));
});

integrationTest('Các tệp xử lý chat trực tiếp tồn tại', function () {
    return is_file(projectFile('chat_live_api.php'))
        && is_file(projectFile('admin_chat_api.php'))
        && is_file(projectFile('config/chat_helpers.php'));
});

integrationTest('Tệp kiểm tra Gemini API và cấu hình AI tồn tại', function () {
    return is_file(projectFile('test_gemini_api.php'))
        && is_file(projectFile('config/ai.php'));
});

integrationTest('Các tệp xuất Excel và PDF tồn tại', function () {
    return is_file(projectFile('export_excel.php'))
        && is_file(projectFile('export_pdf.php'));
});

/* 2. Kết nối MySQL bằng đúng thông tin trong config/db.php của dự án. */
$db = null;
$dbError = '';

try {
    $host = '127.0.0.1';
    $user = 'root';
    $pass = '';
    $database = getenv('SHOP_DB_NAME') ?: 'shop_db';

    mysqli_report(MYSQLI_REPORT_OFF);
    $db = @new mysqli($host, $user, $pass, $database);

    if ($db->connect_error) {
        $dbError = $db->connect_error;
        $db = null;
    } else {
        $db->set_charset('utf8mb4');
    }
} catch (Throwable $e) {
    $dbError = $e->getMessage();
    $db = null;
}

integrationTest('PHP kết nối được MySQL và cơ sở dữ liệu shop_db', function () use (&$db, &$dbError) {
    return [
        'passed' => $db instanceof mysqli && !$db->connect_error,
        'detail' => $db ? 'Đã kết nối MySQL.' : ('Không kết nối được: ' . $dbError)
    ];
});

integrationTest('PHP truy vấn được cơ sở dữ liệu đang sử dụng', function () use (&$db) {
    if (!$db) {
        return ['passed' => false, 'detail' => 'Không thể kiểm tra vì chưa có kết nối MySQL.'];
    }
    $result = $db->query('SELECT DATABASE() AS db_name');
    $row = $result ? $result->fetch_assoc() : null;
    $name = (string)($row['db_name'] ?? '');
    return [
        'passed' => $name !== '',
        'detail' => $name !== '' ? 'Cơ sở dữ liệu: ' . $name : 'Không xác định được cơ sở dữ liệu.'
    ];
});

/* 3. Kiểm tra các bảng chat theo file chat_upgrade.sql trong dự án. */
integrationTest('Cơ sở dữ liệu có bảng chat_conversations', function () use (&$db) {
    return [
        'passed' => $db && tableExists($db, 'chat_conversations'),
        'detail' => 'Bảng được tạo bởi chat_upgrade.sql.'
    ];
});

integrationTest('Cơ sở dữ liệu có bảng chat_messages và khóa liên kết', function () use (&$db) {
    if (!$db) {
        return ['passed' => false, 'detail' => 'Không có kết nối MySQL.'];
    }

    $hasTable = tableExists($db, 'chat_messages');
    $hasConversationId = $hasTable && columnExists($db, 'chat_messages', 'conversation_id');
    $hasMessage = $hasTable && columnExists($db, 'chat_messages', 'message');

    return [
        'passed' => $hasTable && $hasConversationId && $hasMessage,
        'detail' => 'Kiểm tra bảng chat_messages và các cột conversation_id, message.'
    ];
});

/* 4. Kiểm tra cấu hình dịch vụ ngoài mà không để lộ khóa bí mật. */
integrationTest('Cấu hình VNPay có URL Sandbox và thông tin định danh', function () {
    $file = projectFile('config/vnpay_config.php');
    if (!is_file($file)) {
        return false;
    }
    $source = file_get_contents($file);
    return strpos($source, 'sandbox.vnpayment.vn') !== false
        && strpos($source, '$vnp_TmnCode') !== false
        && strpos($source, '$vnp_HashSecret') !== false;
});

integrationTest('PHP có cURL để gọi dịch vụ Gemini API', function () {
    return extension_loaded('curl');
});

integrationTest('Thư viện Dompdf phục vụ xuất PDF đã được cài đặt', function () {
    $autoload = projectFile('vendor/autoload.php');
    if (!is_file($autoload)) {
        return false;
    }
    require_once $autoload;
    return class_exists('Dompdf\\Dompdf');
});

/* 5. Kiểm tra mối liên kết giữa các module bằng nội dung tích hợp trong source. */
integrationTest('API chat khách hàng sử dụng chung kết nối DB và chat helper', function () {
    $file = projectFile('chat_live_api.php');
    if (!is_file($file)) return false;
    $source = file_get_contents($file);
    return strpos($source, "config/db.php") !== false
        && strpos($source, "config/chat_helpers.php") !== false
        && strpos($source, 'chat_get_conversation') !== false
        && strpos($source, 'chat_json') !== false;
});

integrationTest('API chat quản trị kiểm tra quyền nhân viên và xử lý hội thoại', function () {
    $file = projectFile('admin_chat_api.php');
    if (!is_file($file)) {
        return ['passed' => false, 'detail' => 'Không tìm thấy admin_chat_api.php.'];
    }

    $source = file_get_contents($file);
    $checks = [
        strpos($source, 'chat_require_staff()') !== false,
        strpos($source, '$_GET[\'action\']') !== false || strpos($source, '$_POST[\'action\']') !== false,
        strpos($source, "'messages'") !== false,
        strpos($source, "'reply'") !== false,
        strpos($source, 'chat_insert_message(') !== false,
        strpos($source, 'chat_json(') !== false
    ];

    return [
        'passed' => !in_array(false, $checks, true),
        'detail' => 'Đối chiếu quyền nhân viên, action messages/reply, lưu tin nhắn và phản hồi JSON.'
    ];
});

integrationTest('Cấu trúc SQL chat có khóa ngoại liên kết tin nhắn với hội thoại', function () {
    $file = projectFile('chat_upgrade.sql');
    if (!is_file($file)) return false;
    $source = file_get_contents($file);
    return strpos($source, 'FOREIGN KEY (`conversation_id`)') !== false
        && strpos($source, 'REFERENCES `chat_conversations` (`id`)') !== false;
});

$total = count($tests);
$passed = count(array_filter($tests, fn($t) => $t['status'] === 'PASS'));
$failed = count(array_filter($tests, fn($t) => $t['status'] === 'FAIL'));
$errors = count(array_filter($tests, fn($t) => $t['status'] === 'ERROR'));
$rate = $total > 0 ? round($passed / $total * 100, 2) : 0;
?>
<!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Kiểm thử tích hợp - VIET DUC PHARMACY</title>
<style>
*{box-sizing:border-box}
body{font-family:Arial,sans-serif;background:#f3f5f9;color:#263238;margin:0;padding:28px}
.wrap{max-width:1100px;margin:0 auto;background:#fff;padding:26px;border-radius:12px;box-shadow:0 4px 20px #0000000d}
h1{text-align:center;font-size:23px;margin:4px 0 18px}
.sub{margin-bottom:20px;color:#526071}
.summary{display:grid;grid-template-columns:repeat(4,1fr);gap:12px;margin-bottom:20px}
.card{background:#f0f4f8;border-radius:8px;padding:15px;text-align:center}
.number{font-size:25px;font-weight:bold;margin-bottom:5px}
.green{color:#07852b}.red{color:#d71920}.orange{color:#b36b00}
table{width:100%;border-collapse:collapse;font-size:14px}
th,td{border:1px solid #d7dce2;padding:10px;text-align:left;vertical-align:top}
th{background:#eaf0f6}
.status{font-weight:bold;color:#07852b}
.status.FAIL,.status.ERROR{color:#d71920}
.note{margin-top:18px;padding:13px 15px;background:#fff7e6;border-left:4px solid #e0a126;font-size:13px;line-height:1.6}
.total{margin-top:16px;font-weight:bold}
@media(max-width:700px){body{padding:10px}.wrap{padding:14px}.summary{grid-template-columns:repeat(2,1fr)}table{font-size:12px}th,td{padding:7px}}
</style>
</head>
<body>
<div class="wrap">
    <h1>KIỂM THỬ TÍCH HỢP (INTEGRATION TESTING)</h1>
    <div class="sub">Hệ thống: VIET DUC PHARMACY</div>

    <div class="summary">
        <div class="card"><div class="number"><?= $total ?></div>Tổng Test Case</div>
        <div class="card"><div class="number green"><?= $passed ?></div>PASS</div>
        <div class="card"><div class="number red"><?= $failed + $errors ?></div>FAIL / ERROR</div>
        <div class="card"><div class="number"><?= $rate ?>%</div>Tỷ lệ PASS</div>
    </div>

    <table>
        <thead>
        <tr>
            <th style="width:55px">STT</th>
            <th style="width:85px">Mã TC</th>
            <th>Nội dung kiểm thử</th>
            <th style="width:110px">Trạng thái</th>
            <th>Ghi chú</th>
        </tr>
        </thead>
        <tbody>
        <?php foreach ($tests as $index => $test): ?>
        <tr>
            <td><?= $index + 1 ?></td>
            <td>IT<?= str_pad((string)($index + 1), 2, '0', STR_PAD_LEFT) ?></td>
            <td><?= htmlspecialchars($test['name'], ENT_QUOTES, 'UTF-8') ?></td>
            <td class="status <?= htmlspecialchars($test['status'], ENT_QUOTES, 'UTF-8') ?>">
                <?= htmlspecialchars($test['status'], ENT_QUOTES, 'UTF-8') ?>
            </td>
            <td><?= htmlspecialchars($test['detail'], ENT_QUOTES, 'UTF-8') ?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>

    <div class="total">
        Tổng kết: <?= $passed ?>/<?= $total ?> trường hợp PASS.
        Tỷ lệ PASS: <?= $rate ?>%.
    </div>


</div>
</body>
</html>
<?php
if ($db instanceof mysqli) {
    $db->close();
}
?>
