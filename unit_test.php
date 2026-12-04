<?php
declare(strict_types=1);

/**
 * UNIT TEST - VIET DUC PHARMACY
 * Kiểm thử các hàm xử lý độc lập đang được sử dụng trong source code:
 * - config/chat_helpers.php
 * - config/coupon_helpers.php
 *
 * Không kết nối CSDL, không tạo/sửa/xóa dữ liệu.
 */

require_once __DIR__ . '/config/chat_helpers.php';
require_once __DIR__ . '/config/coupon_helpers.php';

$title = 'KIỂM THỬ ĐƠN VỊ (UNIT TESTING) - VIET DUC PHARMACY';
$tests = [];

function runUnitTest(string $code, string $name, callable $callback): array {
    try {
        $actual = $callback();
        $passed = ($actual === true);
        return [
            'code' => $code,
            'name' => $name,
            'status' => $passed ? 'PASS' : 'FAIL',
            'detail' => $passed ? 'Đúng kết quả mong đợi' : 'Kết quả không đúng mong đợi'
        ];
    } catch (Throwable $e) {
        return [
            'code' => $code,
            'name' => $name,
            'status' => 'ERROR',
            'detail' => $e->getMessage()
        ];
    }
}

function addTest(array &$tests, string $code, string $name, callable $callback): void {
    $tests[] = runUnitTest($code, $name, $callback);
}

/* Nhóm 1: Các hàm xử lý nội dung chat thực tế trong config/chat_helpers.php */
addTest($tests, 'UT01', 'Đếm độ dài chuỗi chat ASCII', function () {
    return chat_text_length('Hello') === 5;
});

addTest($tests, 'UT02', 'Đếm độ dài chuỗi chat tiếng Việt', function () {
    $expected = function_exists('mb_strlen')
        ? mb_strlen('Xin chào', 'UTF-8')
        : strlen('Xin chào');
    return chat_text_length('Xin chào') === $expected;
});

addTest($tests, 'UT03', 'Đếm độ dài chuỗi chat rỗng', function () {
    return chat_text_length('') === 0;
});

addTest($tests, 'UT04', 'Cắt chuỗi chat ASCII', function () {
    return chat_text_substr('VIET DUC PHARMACY', 0, 4) === 'VIET';
});

addTest($tests, 'UT05', 'Cắt chuỗi chat tiếng Việt', function () {
    $expected = function_exists('mb_substr')
        ? mb_substr('Xin chào bạn', 4, 4, 'UTF-8')
        : substr('Xin chào bạn', 4, 4);
    return chat_text_substr('Xin chào bạn', 4, 4) === $expected;
});

addTest($tests, 'UT06', 'Cắt chuỗi chat với độ dài bằng 0', function () {
    return chat_text_substr('Xin chào', 0, 0) === '';
});

/* Nhóm 2: Hàm hiển thị nhãn voucher thực tế trong config/coupon_helpers.php */
addTest($tests, 'UT07', 'Hiển thị voucher giảm số tiền cố định', function () {
    return couponLabel(['discount_type' => 'fixed', 'discount_value' => 50000]) === number_format(50000) . 'đ';
});

addTest($tests, 'UT08', 'Hiển thị voucher giảm theo phần trăm', function () {
    return couponLabel(['discount_type' => 'percent', 'discount_value' => 10]) === '10%';
});

addTest($tests, 'UT09', 'Hiển thị voucher phần trăm dạng thập phân', function () {
    return couponLabel(['discount_type' => 'percent', 'discount_value' => 12.5]) === '12.5%';
});

addTest($tests, 'UT10', 'Hiển thị voucher có giá trị giảm bằng 0', function () {
    return couponLabel(['discount_type' => 'fixed', 'discount_value' => 0]) === '0đ';
});

/* Nhóm 3: Hàm mô tả điều kiện áp dụng voucher thực tế */
addTest($tests, 'UT11', 'Mô tả voucher áp dụng cho tất cả khách hàng', function () {
    return couponConditionLabel([
        'target_type' => 'all', 'min_order_count' => 0, 'min_order_amount' => 0,
        'max_discount_amount' => 0
    ]) === 'Toàn bộ khách hàng';
});

addTest($tests, 'UT12', 'Mô tả voucher ưu đãi riêng tài khoản', function () {
    return couponConditionLabel([
        'target_type' => 'user', 'min_order_count' => 0, 'min_order_amount' => 0,
        'max_discount_amount' => 0, 'eligible_user_id' => 25
    ]) === 'Ưu đãi riêng của tài khoản · Tài khoản được cấp riêng';
});

addTest($tests, 'UT13', 'Mô tả voucher áp dụng cho sản phẩm', function () {
    return couponConditionLabel([
        'target_type' => 'product', 'min_order_count' => 0, 'min_order_amount' => 0,
        'max_discount_amount' => 0, 'eligible_product_id' => 12
    ]) === 'Áp dụng cho sản phẩm được chọn · Chỉ sản phẩm #12';
});

addTest($tests, 'UT14', 'Mô tả voucher theo số đơn hàng hoàn thành', function () {
    $label = couponConditionLabel([
        'target_type' => 'order_count', 'min_order_count' => 3,
        'min_order_amount' => 0, 'max_discount_amount' => 0
    ]);
    return str_contains($label, 'Khách hàng thân thiết')
        && str_contains($label, 'Từ 3 đơn hoàn thành');
});

addTest($tests, 'UT15', 'Mô tả voucher với nhiều điều kiện áp dụng', function () {
    $label = couponConditionLabel([
        'target_type' => 'amount',
        'min_order_count' => 2,
        'min_order_amount' => 200000,
        'max_discount_amount' => 50000,
        'eligible_user_id' => 7,
        'eligible_product_id' => 18,
        'min_unit_price' => 30000,
        'min_product_qty' => 2,
        'min_product_amount' => 100000
    ]);
    $expectedParts = [
        'Theo giá trị giỏ hàng',
        'Từ 2 đơn hoàn thành',
        'Đơn từ ' . number_format(200000) . 'đ',
        'Giảm tối đa ' . number_format(50000) . 'đ',
        'Tài khoản được cấp riêng',
        'Chỉ sản phẩm #18',
        'Đơn giá từ ' . number_format(30000) . 'đ',
        'Từ 2 sản phẩm phù hợp',
        'Tiền hàng phù hợp từ ' . number_format(100000) . 'đ'
    ];
    foreach ($expectedParts as $part) {
        if (!str_contains($label, $part)) return false;
    }
    return true;
});

$total = count($tests);
$pass = count(array_filter($tests, fn($t) => $t['status'] === 'PASS'));
$fail = count(array_filter($tests, fn($t) => $t['status'] === 'FAIL'));
$error = count(array_filter($tests, fn($t) => $t['status'] === 'ERROR'));
$rate = $total > 0 ? round(($pass / $total) * 100, 2) : 0;
?>
<!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?></title>
<style>
*{box-sizing:border-box}
body{font-family:Arial,sans-serif;background:#f3f5f9;padding:30px;color:#263238}
.container{max-width:1050px;margin:0 auto;background:#fff;padding:25px 30px;border-radius:10px}
h2{text-align:center;font-size:20px;margin:8px 0 18px}
.summary{display:flex;gap:12px;margin:22px 0}
.box{flex:1;padding:16px 10px;background:#f0f4f8;text-align:center;border-radius:7px}
.box strong{display:block;font-size:24px;margin-bottom:5px}
table{width:100%;border-collapse:collapse;font-size:14px}
th,td{padding:11px 12px;border:1px solid #ddd;text-align:left}
th{background:#eaf0f6}
.PASS{color:#07852b;font-weight:bold}
.FAIL,.ERROR{color:#d00;font-weight:bold}
.note{margin-top:18px;padding:12px;background:#fff8e6;border-left:4px solid #e6a700;font-size:13px;line-height:1.5}
@media(max-width:700px){body{padding:10px}.container{padding:18px 12px}.summary{flex-wrap:wrap}.box{min-width:40%}table{font-size:12px}th,td{padding:8px 6px}}
</style>
</head>
<body>
<div class="container">
<h2>KIỂM THỬ ĐƠN VỊ (UNIT TESTING)</h2>
<p>Hệ thống: VIET DUC PHARMACY</p>
<div class="summary">
<div class="box"><strong><?= $total ?></strong>Tổng Test Case</div>
<div class="box"><strong style="color:green"><?= $pass ?></strong>PASS</div>
<div class="box"><strong style="color:red"><?= $fail + $error ?></strong>FAIL / ERROR</div>
<div class="box"><strong><?= $rate ?>%</strong>Tỷ lệ PASS</div>
</div>
<table>
<thead><tr><th>STT</th><th>Mã TC</th><th>Nội dung kiểm thử</th><th>Trạng thái</th><th>Ghi chú</th></tr></thead>
<tbody>
<?php foreach ($tests as $i => $test): ?>
<tr>
<td><?= $i + 1 ?></td>
<td><?= htmlspecialchars($test['code'], ENT_QUOTES, 'UTF-8') ?></td>
<td><?= htmlspecialchars($test['name'], ENT_QUOTES, 'UTF-8') ?></td>
<td class="<?= htmlspecialchars($test['status'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($test['status'], ENT_QUOTES, 'UTF-8') ?></td>
<td><?= htmlspecialchars($test['detail'], ENT_QUOTES, 'UTF-8') ?></td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
<p><b>Tổng kết:</b> <?= $pass ?>/<?= $total ?> trường hợp PASS. Tỷ lệ PASS: <?= $rate ?>%.</p>

</body>
</html>
