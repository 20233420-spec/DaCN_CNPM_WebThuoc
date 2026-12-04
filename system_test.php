<?php
/**
 * system_test.php - Bảng thực hiện kiểm thử hệ thống VIET DUC PHARMACY
 * Đặt tại thư mục gốc BANTHUOC_chot.
 *
 * Đây là bảng điều khiển ghi nhận kết quả kiểm thử đầu-cuối.
 * Người kiểm thử phải thực hiện thao tác thật trên website rồi mới chọn PASS/FAIL.
 * Không tự tạo đơn hàng, tài khoản hoặc thay đổi dữ liệu nghiệp vụ.
 */
session_start();

$cases = [
 ['ST01','Truy cập trang chủ','Mở trang chủ website bằng trình duyệt.','Trang chủ tải thành công, các thành phần chính và danh sách sản phẩm hiển thị.','index.php'],
 ['ST02','Đăng ký tài khoản hợp lệ','Mở register.php, nhập họ tên, email mới và mật khẩu hợp lệ; gửi biểu mẫu.','Hệ thống tạo tài khoản và thông báo/điều hướng theo thiết kế.','register.php'],
 ['ST03','Đăng ký email đã tồn tại','Mở register.php, nhập email đã có trong hệ thống và gửi biểu mẫu.','Hệ thống từ chối đăng ký và thông báo email đã được sử dụng.','register.php'],
 ['ST04','Đăng nhập hợp lệ','Mở login.php, nhập tài khoản và mật khẩu hợp lệ.','Đăng nhập thành công và chuyển đến trang tương ứng với quyền tài khoản.','login.php'],
 ['ST05','Đăng nhập sai mật khẩu','Mở login.php, nhập tài khoản hợp lệ nhưng mật khẩu không đúng.','Hệ thống không cho đăng nhập và hiển thị thông báo phù hợp.','login.php'],
 ['ST06','Tìm kiếm sản phẩm','Tại trang có chức năng tìm kiếm, nhập tên hoặc từ khóa sản phẩm.','Danh sách kết quả phù hợp với từ khóa tìm kiếm.','index.php / trang tìm kiếm'],
 ['ST07','Xem chi tiết sản phẩm','Chọn một sản phẩm từ danh sách sản phẩm.','Trang chi tiết hiển thị thông tin sản phẩm, giá và hình ảnh.','product.php'],
 ['ST08','Thêm sản phẩm vào giỏ hàng','Chọn sản phẩm, số lượng hợp lệ và nhấn thêm vào giỏ.','Sản phẩm được thêm vào giỏ hàng và số lượng được cập nhật.','cart.php'],
 ['ST09','Cập nhật hoặc xóa sản phẩm trong giỏ','Thay đổi số lượng hoặc xóa một sản phẩm trong giỏ hàng.','Giỏ hàng và tổng tiền được cập nhật chính xác.','cart.php'],
 ['ST10','Đặt hàng COD','Có sản phẩm trong giỏ; nhập thông tin nhận hàng, chọn COD và xác nhận đặt hàng.','Đơn hàng được tạo, hệ thống hiển thị thông báo và lưu thông tin đơn hàng.','Luồng thanh toán/đặt hàng trên website'],
 ['ST11','Tra cứu đơn hàng','Mở trang tra cứu, nhập thông tin định danh theo yêu cầu của website.','Hệ thống hiển thị đúng đơn hàng và trạng thái tương ứng.','track-order.php'],
 ['ST12','Quản trị viên thêm sản phẩm','Đăng nhập tài khoản quản trị, mở quản lý sản phẩm và thêm sản phẩm thử nghiệm.','Sản phẩm được lưu và xuất hiện trong danh sách quản trị/website theo trạng thái.','Trang quản trị sản phẩm'],
 ['ST13','Quản trị viên sửa sản phẩm','Chọn một sản phẩm thử nghiệm và cập nhật thông tin.','Thông tin mới được lưu và hiển thị chính xác.','Trang quản trị sản phẩm'],
 ['ST14','Cập nhật trạng thái đơn hàng','Đăng nhập quản trị, mở đơn hàng thử nghiệm và thay đổi trạng thái.','Trạng thái đơn hàng được cập nhật và hiển thị đúng.','Trang quản trị đơn hàng'],
 ['ST15','Xem thống kê quản trị','Đăng nhập quản trị và mở trang tổng quan/thống kê.','Các chỉ số và dữ liệu thống kê được hiển thị, không phát sinh lỗi.','Trang dashboard quản trị'],
];

if (!isset($_SESSION['system_test_results'])) $_SESSION['system_test_results'] = [];
$results = &$_SESSION['system_test_results'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'reset') {
        $results = [];
    } elseif ($action === 'save') {
        foreach ($cases as $case) {
            $id = $case[0];
            $value = $_POST['status'][$id] ?? '';
            if (in_array($value, ['PASS','FAIL','BLOCKED'], true)) {
                $results[$id] = $value;
            } else {
                unset($results[$id]);
            }
        }
    }
    header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?'));
    exit;
}

$total = count($cases);
$pass = count(array_filter($results, fn($v) => $v === 'PASS'));
$fail = count(array_filter($results, fn($v) => $v === 'FAIL'));
$blocked = count(array_filter($results, fn($v) => $v === 'BLOCKED'));
$done = $pass + $fail + $blocked;
$rate = $done ? round($pass / $done * 100, 2) : 0;
?>
<!doctype html>
<html lang="vi">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>System Testing - VIET DUC PHARMACY</title>
<style>
*{box-sizing:border-box}body{margin:0;padding:26px;background:#f3f5f9;color:#263445;font-family:Arial,sans-serif}
.wrap{max-width:1200px;margin:auto;background:#fff;border-radius:12px;padding:25px;box-shadow:0 4px 20px #0001}
h1{font-size:24px;margin:0 0 8px}.intro{color:#667085;line-height:1.6;margin-bottom:20px}
.cards{display:grid;grid-template-columns:repeat(5,1fr);gap:10px;margin:18px 0}
.card{background:#f1f4f8;padding:14px;border-radius:8px;text-align:center}.num{font-size:24px;font-weight:bold;margin-bottom:5px}
.green{color:#13833b}.red{color:#c62828}.amber{color:#a56800}
table{width:100%;border-collapse:collapse;font-size:13px}th,td{border:1px solid #d9dee7;padding:10px;vertical-align:top;text-align:left}
th{background:#edf2f7}select{padding:8px;border:1px solid #cbd2dc;border-radius:6px;min-width:110px;background:#fff}
button{border:0;border-radius:7px;padding:11px 17px;cursor:pointer;font-weight:bold}
.save{background:#1769aa;color:#fff}.reset{background:#eef1f5;color:#344054;margin-left:8px}
.actions{margin-top:18px}.hint{background:#fff8e7;border-left:4px solid #e0a12b;padding:13px;margin-top:18px;line-height:1.6;font-size:13px}
.status-PASS{color:#13833b;font-weight:bold}.status-FAIL{color:#c62828;font-weight:bold}.status-BLOCKED{color:#a56800;font-weight:bold}
@media(max-width:800px){body{padding:8px}.wrap{padding:12px}.cards{grid-template-columns:repeat(2,1fr)}table{font-size:12px}th,td{padding:7px}}
</style>
</head>
<body>
<div class="wrap">
<h1>KIỂM THỬ HỆ THỐNG (SYSTEM TESTING)</h1>
<div class="intro">VIET DUC PHARMACY – Thực hiện kiểm thử theo luồng sử dụng thực tế của khách hàng và quản trị viên.</div>
<div class="cards">
 <div class="card"><div class="num"><?= $total ?></div>Tổng Test Case</div>
 <div class="card"><div class="num green"><?= $pass ?></div>PASS</div>
 <div class="card"><div class="num red"><?= $fail ?></div>FAIL</div>
 <div class="card"><div class="num amber"><?= $blocked ?></div>Chưa thực hiện được</div>
 <div class="card"><div class="num"><?= $rate ?>%</div>Tỷ lệ PASS trên số đã ghi nhận</div>
</div>
<form method="post">
<input type="hidden" name="action" value="save">
<table>
<thead><tr><th style="width:55px">Mã TC</th><th style="width:150px">Chức năng</th><th>Các bước thực hiện</th><th>Kết quả mong đợi</th><th style="width:145px">Kết quả thực tế</th><th style="width:125px">Trạng thái</th></tr></thead>
<tbody>
<?php foreach($cases as $c): $v=$results[$c[0]] ?? ''; ?>
<tr>
<td><b><?= htmlspecialchars($c[0]) ?></b></td>
<td><?= htmlspecialchars($c[1]) ?><br><small style="color:#667085">Trang: <?= htmlspecialchars($c[4]) ?></small></td>
<td><?= htmlspecialchars($c[2]) ?></td>
<td><?= htmlspecialchars($c[3]) ?></td>
<td><?= $v ? '<span class="status-'.htmlspecialchars($v).'">'.htmlspecialchars($v).'</span>' : 'Chưa ghi nhận' ?></td>
<td><select name="status[<?= htmlspecialchars($c[0]) ?>]">
<option value="" <?= $v===''?'selected':'' ?>>Chưa kiểm thử</option>
<option value="PASS" <?= $v==='PASS'?'selected':'' ?>>PASS</option>
<option value="FAIL" <?= $v==='FAIL'?'selected':'' ?>>FAIL</option>
<option value="BLOCKED" <?= $v==='BLOCKED'?'selected':'' ?>>Chưa thực hiện được</option>
</select></td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
<div class="actions">
<button class="save" type="submit">Lưu kết quả kiểm thử</button>
</form>
<form method="post" style="display:inline" onsubmit="return confirm('Bạn có chắc muốn xóa toàn bộ kết quả đã ghi nhận?')">
<input type="hidden" name="action" value="reset">
<button class="reset" type="submit">Đặt lại</button>
</form>
</div>

</body>
</html>
