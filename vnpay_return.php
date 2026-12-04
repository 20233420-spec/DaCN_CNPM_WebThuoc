<?php
require_once __DIR__ . '/config/session.php';
vd_session_start('customer');
require_once __DIR__."/config/db.php";
require_once __DIR__."/config/coupon_helpers.php";
date_default_timezone_set('Asia/Ho_Chi_Minh');


function shopColumnExists(mysqli $conn, string $table, string $column): bool {
    $sql = "SELECT COUNT(*) AS n FROM INFORMATION_SCHEMA.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?";
    $st = $conn->prepare($sql);
    if (!$st) return false;
    $st->bind_param("ss", $table, $column);
    $st->execute();
    $row = $st->get_result()->fetch_assoc();
    $st->close();
    return (int)($row['n'] ?? 0) > 0;
}

function shopCurrentUserId(): ?int {
    foreach (['user_id', 'id_user', 'id'] as $key) {
        if (isset($_SESSION[$key]) && is_numeric($_SESSION[$key]) && (int)$_SESSION[$key] > 0) {
            return (int)$_SESSION[$key];
        }
    }
    if (isset($_SESSION['user']) && is_array($_SESSION['user'])) {
        foreach (['id', 'user_id'] as $key) {
            if (!empty($_SESSION['user'][$key]) && is_numeric($_SESSION['user'][$key])) {
                return (int)$_SESSION['user'][$key];
            }
        }
    }
    return null;
}

function shopSaveOrder(mysqli $conn, array $info): int {
    $hasUserId = shopColumnExists($conn, 'orders', 'user_id');
    $userId = array_key_exists('user_id', $info)
        ? (($info['user_id'] === null || $info['user_id'] === '') ? null : (int)$info['user_id'])
        : shopCurrentUserId();
    if ($hasUserId) {
        $stmt = $conn->prepare("INSERT INTO orders
            (user_id, fullname, phone, address, products, total_amount, payment_method, status, created_at, approved_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?)");
        if (!$stmt) throw new Exception($conn->error);
        $status = $info['status'] ?? 'pending';
        $approvedAt = $status === 'Đã duyệt' ? date('Y-m-d H:i:s') : null;
        $stmt->bind_param("issssdsss", $userId, $info['fullname'], $info['phone'], $info['address'],
            $info['products'], $info['total'], $info['method'], $status, $approvedAt);
    } else {
        $stmt = $conn->prepare("INSERT INTO orders
            (fullname, phone, address, products, total_amount, payment_method, status, created_at, approved_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), ?)");
        if (!$stmt) throw new Exception($conn->error);
        $status = $info['status'] ?? 'pending';
        $approvedAt = $status === 'Đã duyệt' ? date('Y-m-d H:i:s') : null;
        $stmt->bind_param("ssssdsss", $info['fullname'], $info['phone'], $info['address'],
            $info['products'], $info['total'], $info['method'], $status, $approvedAt);
    }
    if (!$stmt->execute()) {
        $error = $stmt->error;
        $stmt->close();
        throw new Exception($error);
    }
    $orderId = (int)$conn->insert_id;
    $stmt->close();

    if (!empty($info['items'])) {
        $detail = $conn->prepare("INSERT INTO order_details (order_id, product_id, quantity, price) VALUES (?, ?, ?, ?)");
        if (!$detail) throw new Exception($conn->error);
        foreach ($info['items'] as $item) {
            $pid = (int)$item['id'];
            $qty = (int)$item['qty'];
            $price = (float)$item['price_new'];
            $detail->bind_param("iiid", $orderId, $pid, $qty, $price);
            if (!$detail->execute()) {
                $error = $detail->error;
                $detail->close();
                throw new Exception($error);
            }
        }
        $detail->close();
    }
    return $orderId;
}

require_once 'config/vnpay_config.php';
$order_status = false;
$error_message = '';
$inserted_id = null;
$canView = false;
$inputData = [];
foreach ($_GET as $key => $value) {
    if (strpos($key, 'vnp_') === 0 && !in_array($key, ['vnp_SecureHash','vnp_SecureHashType'], true) && is_string($value)) $inputData[$key] = $value;
}
ksort($inputData);
$hashParts = [];
foreach ($inputData as $key => $value) $hashParts[] = urlencode($key).'='.urlencode($value);
$secureHash = hash_hmac('sha512', implode('&', $hashParts), $vnp_HashSecret);
$ref = $inputData['vnp_TxnRef'] ?? '';
$hash = $_GET['vnp_SecureHash'] ?? '';
if (!is_string($hash) || !hash_equals($secureHash, $hash) || ($inputData['vnp_TmnCode'] ?? '') !== $vnp_TmnCode || !preg_match('/^[a-f0-9]{24}$/D', $ref)) {
    $error_message = 'Chữ ký hoặc mã giao dịch VNPay không hợp lệ.';
} elseif (($inputData['vnp_ResponseCode'] ?? '') !== '00' || ($inputData['vnp_TransactionStatus'] ?? '') !== '00') {
    $error_message = 'VNPay chưa xác nhận giao dịch thành công.';
} else {
    try {
        $conn->begin_transaction();
        $st = $conn->prepare('SELECT amount_minor, payload, order_id, coupon_id, user_id, released_at FROM vnpay_pending WHERE txn_ref=? FOR UPDATE');
        $st->bind_param('s', $ref);
        $st->execute();
        $row = $st->get_result()->fetch_assoc();
        $st->close();
        if (!$row) throw new RuntimeException('Unknown payment reference');
        if (!ctype_digit($inputData['vnp_Amount'] ?? '') || (string)$row['amount_minor'] !== $inputData['vnp_Amount']) throw new RuntimeException('Amount mismatch');
        $order_info = json_decode($row['payload'], true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($order_info) || empty($order_info['items']) || (int)round($order_info['final_total']*100) !== (int)$row['amount_minor']) throw new RuntimeException('Invalid saved payload');
        if ($row['released_at'] !== null && empty($row['order_id'])) throw new RuntimeException('Reservation released: reconcile payment');
        $couponId = (int)($order_info['coupon_id'] ?? 0);
        if ($couponId !== (int)($row['coupon_id'] ?? 0)) throw new RuntimeException('Coupon reservation mismatch');
        if ($couponId && ((int)$row['user_id'] !== (int)$order_info['user_id'] || (float)$order_info['discount'] <= 0)) throw new RuntimeException('Invalid coupon reservation');
        $inserted_id = (int)($row['order_id'] ?? 0);
        if (!$inserted_id) {
            $inserted_id = shopSaveOrder($conn, [
                'fullname'=>$order_info['fullname'], 'phone'=>$order_info['phone'],
                'address'=>$order_info['address'], 'products'=>$order_info['products'],
                'total'=>(float)$order_info['final_total'], 'method'=>'VNPAY',
                'status'=>'Đã duyệt', 'items'=>$order_info['items'], 'user_id'=>$order_info['user_id'] ?? null
            ]);
            if ($couponId) couponRecord($conn, ['id'=>$couponId,'code'=>$order_info['coupon_code']], (int)$order_info['user_id'], $inserted_id, (float)$order_info['discount']);
            $st = $conn->prepare('UPDATE vnpay_pending SET order_id=?, paid_at=NOW() WHERE txn_ref=?');
            $st->bind_param('is', $inserted_id, $ref);
            if (!$st->execute()) throw new RuntimeException('Cannot update payment');
            $st->close();
        }
        $conn->commit();
        $order_status = true;
        $owner = (int)($order_info['user_id'] ?? 0);
        $sameSession = ($_SESSION['vnpay_order']['txn_ref'] ?? '') === $ref;
        $savedToken = $order_info['session_token'] ?? '';
        $browserToken = $_SESSION['vnpay_browser_token'] ?? '';
        $sameBrowser = is_string($savedToken) && is_string($browserToken) && $savedToken !== '' && hash_equals($savedToken, $browserToken);
        $canView = $owner > 0 ? shopCurrentUserId() === $owner : ($sameSession || $sameBrowser);
        if ($canView) $_SESSION['invoice_access'][$inserted_id] = true;
        if ($canView && $sameSession) {
            $_SESSION['customer_phone'] = $order_info['phone'];
            $_SESSION['customer_fullname'] = $order_info['fullname'];
            if (!isset($order_info['cart_snapshot']) || ($_SESSION['cart'] ?? []) === $order_info['cart_snapshot']) {
                unset($_SESSION['cart'], $_SESSION['discount_percent'], $_SESSION['applied_coupon'], $_SESSION['coupon_owner'], $_SESSION['temp_user']);
            }
            unset($_SESSION['vnpay_order']);
        }
    } catch (Throwable $e) {
        $conn->rollback();
        error_log('VNPay return '.$ref.': '.$e->getMessage());
        $error_message = 'VNPay đã báo thành công nhưng hệ thống chưa xác nhận được đơn hàng. Vui lòng liên hệ quản trị viên để đối soát; không thanh toán lại.';
    }
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Kết quả thanh toán | Viet Duc Pharmacy</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#f1f5f9;color:#172c43;font:16px/1.55 system-ui,-apple-system,"Segoe UI",sans-serif;min-height:100vh} .top{background:#fff;border-bottom:1px solid #e2e8f0;padding:18px 24px}.top-inner{max-width:1050px;margin:auto;display:flex;align-items:center;justify-content:space-between;gap:16px}.brand{display:flex;align-items:center;gap:10px;color:#075eac;text-decoration:none;font-weight:800;letter-spacing:.4px}.brand-icon{background:#0877dd;color:white;border-radius:9px;width:34px;height:34px;display:grid;place-items:center;font-size:26px}.secure{font-size:13px;color:#64748b}.wrap{max-width:620px;margin:48px auto 24px;padding:0 18px}.receipt{background:#fff;border:1px solid #e2e8f0;border-radius:22px;overflow:hidden;box-shadow:0 16px 48px #173b6410}.hero{text-align:center;padding:34px 28px 25px;background:linear-gradient(180deg,#eaf9f2,#fff)}.hero.fail{background:linear-gradient(180deg,#fff0f0,#fff)}.mark{width:76px;height:76px;border-radius:50%;display:grid;place-items:center;margin:0 auto 18px;color:#fff;background:#12835e;box-shadow:0 0 0 9px #d9f4e6}.fail .mark{background:#c83d45;box-shadow:0 0 0 9px #fce1e2}.eyebrow{font-size:12px;font-weight:750;letter-spacing:1.6px;color:#16815e;margin:0 0 7px}.fail .eyebrow{color:#b3323b}h1{font-size:29px;line-height:1.2;margin:0 0 12px;letter-spacing:-.6px}p{margin:0;color:#64748b}.content{padding:0 32px 32px}.amount{text-align:center;background:#f0faf6;border:1px solid #d5eee1;border-radius:14px;padding:19px 12px;margin-bottom:22px}.amount span{color:#507363;font-size:14px}.amount strong{display:block;font-size:36px;line-height:1.35;color:#08734f;letter-spacing:-1px;font-variant-numeric:tabular-nums}.details{border:1px solid #e2e8f0;border-radius:14px;padding:5px 18px;margin-bottom:24px}.detail{display:flex;justify-content:space-between;gap:16px;padding:13px 0;border-bottom:1px solid #e9eef4;font-size:14px}.detail:last-child{border:0}.detail span{color:#64748b}.detail strong{text-align:right;overflow-wrap:anywhere;min-width:0}.actions{display:grid;grid-template-columns:1fr 1fr;gap:12px}.btn{display:flex;align-items:center;justify-content:center;gap:8px;min-height:48px;padding:12px 16px;border:1px solid #cbd5e1;border-radius:11px;text-decoration:none;color:#24415e;font-size:14px;font-weight:650;text-align:center;transition:background .15s}.btn:hover{background:#f1f5f9}.primary{background:#086cd6;color:#fff;border-color:#086cd6;grid-column:1/-1}.primary:hover{background:#0759b0}.invoice{color:#08734f;border-color:#a7d8c4}.note{font-size:13px;text-align:center;color:#64748b;margin-top:20px}.warning{padding:18px;background:#fff7ed;border:1px solid #fed7aa;border-radius:12px;margin:0 0 22px;color:#92400e;overflow-wrap:anywhere}.footer{text-align:center;color:#64748b;font-size:12px;margin:20px 0 32px}.btn:focus-visible,.brand:focus-visible{outline:3px solid #86baff;outline-offset:3px}@media(max-width:480px){.wrap{margin-top:22px}.content{padding:0 18px 24px}.hero{padding:30px 18px 24px}.secure{display:none}.actions{grid-template-columns:1fr}.detail{gap:8px}.amount strong{font-size:30px}h1{font-size:25px}}
</style>
</head>
<body>
<header class="top"><div class="top-inner"><a class="brand" href="index.php"><span class="brand-icon" aria-hidden="true">+</span> VIET DUC PHARMACY</a><span class="secure">Kết quả giao dịch · VNPay</span></div></header>
<main class="wrap">
<article class="receipt">
<?php if ($order_status): ?>
<div class="hero"><div class="mark" aria-hidden="true"><svg width="40" height="40" viewBox="0 0 40 40" fill="none"><path d="M9 20l7 7 15-15" stroke="white" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"/></svg></div><div class="eyebrow">GIAO DỊCH THÀNH CÔNG</div><h1>Thanh toán thành công!</h1><p>Cảm ơn bạn đã mua hàng tại Viet Duc Pharmacy.</p></div>
<div class="content">
<?php if ($canView): ?>
<div class="amount"><span>Số tiền đã thanh toán</span><strong><?= number_format(((int)($_GET['vnp_Amount'] ?? 0))/100, 0, ',', '.') ?> đ</strong></div>
<div class="details">
<div class="detail"><span>Mã đơn hàng</span><strong>#<?= (int)$inserted_id ?></strong></div>
<div class="detail"><span>Phương thức</span><strong>VNPay</strong></div>
<div class="detail"><span>Mã giao dịch VNPay</span><strong><?= htmlspecialchars($_GET['vnp_TransactionNo'] ?? '', ENT_QUOTES, 'UTF-8') ?></strong></div>
<div class="detail"><span>Mã tham chiếu</span><strong><?= htmlspecialchars($_GET['vnp_TxnRef'] ?? '', ENT_QUOTES, 'UTF-8') ?></strong></div>
<?php if ((float)($order_info['discount'] ?? 0)>0): ?>
<div class="detail"><span>Mã khuyến mãi</span><strong><?= htmlspecialchars($order_info['coupon_code'] ?? '', ENT_QUOTES, 'UTF-8') ?></strong></div>
<div class="detail"><span>Tiền giảm</span><strong style="color:#08734f">−<?= number_format((float)$order_info['discount'],0,',','.') ?> đ</strong></div>
<?php endif; ?>
</div>
<?php else: ?><div class="warning">Đăng nhập đúng tài khoản để xem thông tin đơn hàng.</div><?php endif; ?>
<div class="actions"><a class="btn primary" href="index.php">Về trang chủ</a><?php if ($canView): ?><a class="btn invoice" href="invoice.php?id=<?= (int)$inserted_id ?>" target="_blank" rel="noopener">Xuất hóa đơn</a><?php endif; ?><a class="btn" href="track-order.php">Đơn mua của tôi</a></div>
<p class="note">Bạn có thể tra cứu trạng thái đơn hàng bất cứ lúc nào.</p></div>
<?php else: ?>
<div class="hero fail"><div class="mark" aria-hidden="true"><svg width="36" height="36" viewBox="0 0 36 36"><path d="M10 10l16 16M26 10L10 26" stroke="white" stroke-width="4" stroke-linecap="round"/></svg></div><div class="eyebrow">KẾT QUẢ GIAO DỊCH</div><h1>Thanh toán chưa hoàn tất!</h1></div><div class="content"><div class="warning" role="alert"><?= htmlspecialchars($error_message, ENT_QUOTES, 'UTF-8') ?></div><div class="actions"><a class="btn primary" href="cart.php">Quay lại giỏ hàng</a><a class="btn" href="track-order.php">Tra cứu đơn hàng</a><a class="btn" href="index.php">Về trang chủ</a></div><p class="note">Nếu đã bị trừ tiền, hãy đối soát giao dịch trước khi thanh toán lại.</p></div>
<?php endif; ?>
</article><footer class="footer">Viet Duc Pharmacy · Kết quả thanh toán trực tuyến</footer>
</main></body></html>
