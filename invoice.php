<?php
require_once __DIR__ . '/config/session.php';
vd_session_start('customer');
require_once 'config/db.php';

$order_id = $_GET['id'] ?? 0;

$stmt = $conn->prepare("SELECT * FROM orders WHERE id=?");
$stmt->bind_param("i",$order_id);
$stmt->execute();

$order = $stmt->get_result()->fetch_assoc();

if(!$order){
    die("Không tìm thấy đơn hàng");
}
$uid=(int)($_SESSION['user_id'] ?? 0);
if (!in_array($_SESSION['role'] ?? '', ['admin','staff'], true) && empty($_SESSION['invoice_access'][(int)$order_id]) && !($uid>0 && $uid===(int)($order['user_id'] ?? 0))) { http_response_code(403); exit('Không có quyền xem hóa đơn.'); }
$voucher=null;
try { $q=$conn->prepare('SELECT code,discount_amount FROM coupon_usage WHERE order_id=?'); $q->bind_param('i',$order_id); $q->execute(); $voucher=$q->get_result()->fetch_assoc(); $q->close(); } catch(Throwable $e) { error_log($e->getMessage()); }
?>

<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<title>Hóa đơn</title>

<style>

body{
font-family:Arial;
padding:40px;
}

h1{
text-align:center;
}

table{
width:100%;
border-collapse:collapse;
margin-top:20px;
}

table,th,td{
border:1px solid #ccc;
padding:10px;
}

.total{
font-size:20px;
font-weight:bold;
color:red;
}

</style>

</head>

<body>

<h1>VIET DUC PHARMACY</h1>
<h2 style="text-align:center">HÓA ĐƠN BÁN HÀNG</h2>

<p>Mã đơn: <b>#<?= $order['id'] ?></b></p>
<p>Khách hàng: <?= htmlspecialchars($order['fullname'], ENT_QUOTES, 'UTF-8') ?></p>
<p>SĐT: <?= htmlspecialchars($order['phone'], ENT_QUOTES, 'UTF-8') ?></p>
<p>Địa chỉ: <?= htmlspecialchars($order['address'], ENT_QUOTES, 'UTF-8') ?></p>
<p>Phương thức thanh toán: <?= htmlspecialchars($order['payment_method'], ENT_QUOTES, 'UTF-8') ?></p>

<?php if ($voucher): ?><p>Mã khuyến mãi: <?= htmlspecialchars($voucher['code'], ENT_QUOTES, 'UTF-8') ?> · Giảm <?= number_format($voucher['discount_amount']) ?> đ</p><?php endif; ?>
<hr>

<p class="total">
Tổng tiền: <?= number_format($order['total_amount']) ?> đ
</p>

<br>

<button onclick="window.print()">🖨 In hóa đơn</button>

</body>
</html>