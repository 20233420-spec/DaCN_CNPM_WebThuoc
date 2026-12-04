<?php
require_once __DIR__ . '/config/session.php';
vd_session_start('office');
vd_require_role(['admin']);
require_once 'config/db.php';
require_once 'config/coupon_helpers.php';
date_default_timezone_set('Asia/Ho_Chi_Minh');


$orderDetail = null;

if(isset($_GET['order_detail'])){
    $id = (int)$_GET['order_detail'];
    $orderDetail = $conn->query("SELECT * FROM orders WHERE id=$id")->fetch_assoc();
}
// 1. KIỂM TRA ĐĂNG NHẬP
if(!isset($_SESSION['user_id'])){
    header("Location: login.php?scope=office");
    exit();
}



if (isset($_GET['print_invoice'])) {
    $invoiceId = (int)$_GET['print_invoice'];
    $invoiceStmt = $conn->prepare("SELECT * FROM orders WHERE id = ? LIMIT 1");
    $invoiceStmt->bind_param("i", $invoiceId);
    $invoiceStmt->execute();
    $invoiceResult = $invoiceStmt->get_result();
    $invoice = $invoiceResult ? $invoiceResult->fetch_assoc() : null;
    $invoiceStmt->close();

    if (!$invoice) {
        http_response_code(404);
        exit('Không tìm thấy đơn hàng cần xuất hóa đơn.');
    }

    $invoiceEscape = static function ($value) {
        return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
    };
    $statusMap = [
        'pending' => 'Chờ xác nhận',
        'processing' => 'Đang chuẩn bị',
        'shipping' => 'Đang giao hàng',
        'completed' => 'Hoàn thành',
        'cancelled' => 'Đã hủy',
        'Đã duyệt' => 'Đang chuẩn bị',
        'Chờ xử lý' => 'Chờ xác nhận'
    ];
    $rawStatus = (string)($invoice['status'] ?? '');
    $displayStatus = $statusMap[$rawStatus] ?? $rawStatus;
    $invoiceDate = !empty($invoice['created_at'])
        ? date('d/m/Y H:i', strtotime($invoice['created_at']))
        : '';
    ?>
    <!DOCTYPE html>
    <html lang="vi">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>Hóa đơn #<?= (int)$invoice['id'] ?> - VIET DUC PHARMACY</title>
        <style>
            *{box-sizing:border-box}
            body{margin:0;padding:28px;background:#f2f4f7;color:#222;font-family:Arial,sans-serif}
            .invoice{max-width:820px;margin:0 auto;background:#fff;padding:38px;border:1px solid #ddd}
            .invoice-head{display:flex;justify-content:space-between;gap:20px;border-bottom:2px solid #2459a6;padding-bottom:18px}
            h1{margin:0 0 7px;color:#2459a6;font-size:25px}
            h2{text-align:center;margin:28px 0;font-size:22px}
            .muted{color:#666;font-size:13px;line-height:1.7}
            .info{display:grid;grid-template-columns:1fr 1fr;gap:12px 22px;margin:24px 0}
            .products{white-space:pre-wrap;line-height:1.7;background:#f7f8fa;border:1px solid #e1e4e8;border-radius:6px;padding:16px}
            .total{text-align:right;margin-top:22px;color:#c62828;font-size:21px;font-weight:bold}
            .footer{text-align:center;margin-top:48px;color:#666;font-size:13px;line-height:1.7}
            .actions{max-width:820px;margin:0 auto 14px;display:flex;justify-content:flex-end;gap:8px}
            .actions button{border:0;border-radius:5px;padding:10px 17px;background:#2459a6;color:#fff;cursor:pointer}
            .actions .close{background:#666}
            @media print{body{padding:0;background:#fff}.invoice{max-width:none;border:0;padding:15mm}.actions{display:none}}
            @media(max-width:600px){body{padding:10px}.invoice{padding:20px}.invoice-head{display:block}.info{grid-template-columns:1fr}}
        </style>
    </head>
    <body>
        <div class="actions">
            <button type="button" onclick="window.print()">In hóa đơn / Lưu PDF</button>
            <button type="button" class="close" onclick="window.close()">Đóng</button>
        </div>
        <main class="invoice">
            <div class="invoice-head">
                <div><h1>VIET DUC PHARMACY</h1><div class="muted">Website bán thuốc và chăm sóc sức khỏe</div></div>
                <div style="text-align:right">
                    <strong>HÓA ĐƠN BÁN HÀNG</strong><br>
                    <span class="muted">Mã đơn: #<?= (int)$invoice['id'] ?></span><br>
                    <span class="muted">Ngày lập: <?= $invoiceEscape($invoiceDate) ?></span>
                </div>
            </div>
            <h2>HÓA ĐƠN THANH TOÁN</h2>
            <section class="info">
                <div><strong>Khách hàng:</strong> <?= $invoiceEscape($invoice['fullname'] ?? '') ?></div>
                <div><strong>Số điện thoại:</strong> <?= $invoiceEscape($invoice['phone'] ?? '') ?></div>
                <div style="grid-column:1/-1"><strong>Địa chỉ:</strong> <?= $invoiceEscape($invoice['address'] ?? '') ?></div>
                <div><strong>Phương thức thanh toán:</strong> <?= $invoiceEscape($invoice['payment_method'] ?? 'Chưa cập nhật') ?></div>
                <div><strong>Trạng thái đơn hàng:</strong> <?= $invoiceEscape($displayStatus) ?></div>
            </section>
            <h3>Thông tin sản phẩm</h3>
            <div class="products"><?= $invoiceEscape($invoice['products'] ?? '') ?></div>
            <div class="total">Tổng thanh toán: <?= number_format((float)($invoice['total_amount'] ?? 0), 0, ',', '.') ?> VNĐ</div>
            <div class="footer">Cảm ơn Quý khách đã mua hàng tại VIET DUC PHARMACY!<br>Hóa đơn được xuất từ hệ thống quản lý.</div>
        </main>
        <script>window.addEventListener('load',function(){setTimeout(function(){window.print();},300);});</script>
    


</body>
    </html>
    <?php
    exit;
}

    
// QUẢN LÝ PHẢN HỒI ĐÁNH GIÁ: lưu câu trả lời của cửa hàng dưới đánh giá gốc.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reply_review'])) {
    $reviewId = (int)($_POST['review_id'] ?? 0);
    $replyText = trim((string)($_POST['review_reply'] ?? ''));
    if ($reviewId <= 0 || $replyText === '') {
        header('Location: ?view=reviews&status=reply_invalid');
        exit();
    }
    $parentStmt = $conn->prepare("SELECT product_id FROM reviews WHERE id = ? AND COALESCE(parent_id,0)=0 LIMIT 1");
    if (!$parentStmt) {
        header('Location: ?view=reviews&status=reply_error');
        exit();
    }
    $parentStmt->bind_param('i', $reviewId);
    $parentStmt->execute();
    $parentReview = $parentStmt->get_result()->fetch_assoc();
    $parentStmt->close();
    if (!$parentReview) {
        header('Location: ?view=reviews&status=not_found');
        exit();
    }
    $shopName = 'VIET DUC PHARMACY';
    $replyStmt = $conn->prepare("INSERT INTO reviews (product_id, customer_name, rating, comment, parent_id) VALUES (?, ?, 5, ?, ?)");
    if ($replyStmt) {
        $productId = (int)$parentReview['product_id'];
        $replyStmt->bind_param('issi', $productId, $shopName, $replyText, $reviewId);
        $savedReply = $replyStmt->execute();
        $replyStmt->close();
        header('Location: ?view=reviews&status=' . ($savedReply ? 'replied' : 'reply_error'));
    } else {
        header('Location: ?view=reviews&status=reply_error');
    }
    exit();
}

// QUẢN LÝ ĐÁNH GIÁ: chỉ xóa khi quản lý xác nhận bằng POST.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_review'])) {
    $reviewId = (int)($_POST['review_id'] ?? 0);
    if ($reviewId > 0) {
        $conn->begin_transaction();
        try {
            // Xóa cả phản hồi con của đánh giá để tránh bản ghi mồ côi.
            $childStmt = $conn->prepare("DELETE FROM reviews WHERE parent_id = ?");
            if (!$childStmt) throw new Exception('Không thể chuẩn bị truy vấn.');
            $childStmt->bind_param("i", $reviewId);
            if (!$childStmt->execute()) throw new Exception('Không thể xóa phản hồi.');
            $childStmt->close();

            $reviewStmt = $conn->prepare("DELETE FROM reviews WHERE id = ? AND COALESCE(parent_id,0)=0");
            if (!$reviewStmt) throw new Exception('Không thể chuẩn bị truy vấn đánh giá.');
            $reviewStmt->bind_param("i", $reviewId);
            if (!$reviewStmt->execute()) throw new Exception('Không thể xóa đánh giá.');
            $deletedReview = $reviewStmt->affected_rows;
            $reviewStmt->close();
            $conn->commit();
            header("Location: ?view=reviews&status=" . ($deletedReview > 0 ? "deleted" : "not_found"));
            exit();
        } catch (Throwable $e) {
            $conn->rollback();
            header("Location: ?view=reviews&status=delete_error");
            exit();
        }
    }
    header("Location: ?view=reviews&status=not_found");
    exit();
}

$view = $_GET['view'] ?? 'dashboard';

/* =================================
    2. LOGIC XUẤT EXCEL (Tích hợp)
   ================================= */
if(isset($_GET['action']) && $_GET['action'] == 'export'){
    $type = $_GET['view'] ?? 'orders';
    $filename = "VietDuc_BaoCao_" . $type . "_" . date('d-m-Y') . ".xls";
    
    header("Content-Type: application/vnd.ms-excel; charset=utf-8");
    header("Content-Disposition: attachment; filename=$filename");
    echo "\xEF\xBB\xBF"; // UTF-8 BOM để hiển thị đúng tiếng Việt

    if($type == 'orders'){
        echo "Mã đơn\tKhách hàng\tSĐT\tTổng tiền\tTrạng thái\tNgày tạo\n";
        $res = $conn->query("SELECT * FROM orders ORDER BY id DESC");
        while($r = $res->fetch_assoc()) echo "#".$r['id']."\t".$r['fullname']."\t".$r['phone']."\t".$r['total_amount']."\t".$r['status']."\t".$r['created_at']."\n";
    } elseif($type == 'products'){
        echo "ID\tTên sản phẩm\tGiá\tKho\tDanh mục\tMô tả\n";
        $res = $conn->query("SELECT * FROM products ORDER BY id DESC");
        while($r = $res->fetch_assoc()) echo $r['id']."\t".$r['name']."\t".$r['price_new']."\t".$r['stock']."\t".$r['category']."\t".strip_tags($r['description'])."\n";
    } elseif($type == 'newsletter'){
        echo "STT\tEmail\tNgày đăng ký\n";
        $res = $conn->query("SELECT * FROM newsletter ORDER BY id DESC");
        $i=1; while($r = $res->fetch_assoc()) echo ($i++)."\t".$r['email']."\t".$r['created_at']."\n";
    }
    elseif($type == 'users'){
    echo "ID\tHọ tên\tEmail\tVai trò\tNgày tạo\n";
    $res = $conn->query("SELECT * FROM users ORDER BY id DESC");
    while($r = $res->fetch_assoc()){
        echo $r['id']."\t".$r['fullname']."\t".$r['email']."\t".$r['role']."\t".$r['created_at']."\n";
    }
}
    exit();
}

/* =================================
    3. LOGIC XỬ LÝ CRUD
   ================================= */
// HỦY DUYỆT TƯ VẤN
if(isset($_GET['cancel_consult'])){

$id = (int)$_GET['cancel_consult'];

$conn->query("
UPDATE consult_requests
SET status='Chưa liên hệ'
WHERE id=$id
");

header("Location:?view=consult&msg=cancelled");
exit();

}

   // DUYỆT ĐÃ LIÊN HỆ
if(isset($_GET['approve_consult'])){

$id = (int)$_GET['approve_consult'];

$conn->query("
UPDATE consult_requests
SET status='Đã liên hệ'
WHERE id=$id
");

header("Location:?view=consult&msg=approved");
exit();
}
   // XÓA YÊU CẦU TƯ VẤN
if(isset($_GET['delete_consult'])){
    $id = (int)$_GET['delete_consult'];

    $conn->query("DELETE FROM consult_requests WHERE id=$id");

   header("Location:?view=consult&msg=approved");
    exit();
}

// XÓA KHÁCH HÀNG
if(isset($_GET['delete_customer'])){
    $phone = mysqli_real_escape_string($conn,$_GET['delete_customer']);

    $conn->query("DELETE FROM orders WHERE phone='$phone'");

    header("Location:?view=customers");
    exit();
}

require_once __DIR__ . '/orderprocessing_logic.php';

// CẬP NHẬT TRẠNG THÁI ĐƠN HÀNG THEO QUY TRÌNH 5 TRẠNG THÁI
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_order_status'])) {
    $id = (int)($_POST['order_id'] ?? 0);
    $newStatus = vdp_order_new_status($_POST['new_status'] ?? '');

    $stmt = $conn->prepare("SELECT status FROM orders WHERE id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $result = $stmt->get_result();
    $currentOrder = $result ? $result->fetch_assoc() : null;
    $stmt->close();

    if ($currentOrder) {
        if (vdp_order_can_transition($currentOrder['status'], $newStatus)) {

            if ($newStatus === 'processing') {
                $stmt = $conn->prepare(
                    "UPDATE orders SET status = ?, approved_at = NOW() WHERE id = ?"
                );
            } else {
                $stmt = $conn->prepare("UPDATE orders SET status = ? WHERE id = ?");
            }

            $stmt->bind_param("si", $newStatus, $id);
            $stmt->execute();
            $stmt->close();
            $statusMessage = 'updated';
        } else {
            $statusMessage = 'invalid_transition';
        }
    } else {
        $statusMessage = 'not_found';
    }

    $redirectPage = basename($_SERVER['PHP_SELF']);
    if ($redirectPage === 'admin_users.php') {
        header("Location: ?view=orders&status=" . $statusMessage);
    } else {
        header("Location: staff_dashboard.php?view=orders&status=" . $statusMessage);
    }
    exit();
}

// XÓA ĐƠN HÀNG
if(isset($_GET['delete_order'])){
    $id = (int)$_GET['delete_order'];

    $conn->query("DELETE FROM orders WHERE id=$id");

    header("Location:?view=orders&status=deleted");
    exit();
}

// B. SẢN PHẨM
if(isset($_GET['delete_product'])){

$id = (int)$_GET['delete_product'];

/* xoá ảnh chính */
$img = $conn->query("SELECT image FROM products WHERE id=$id")->fetch_assoc();
if($img && !empty($img['image']) && file_exists("images/".$img['image'])){
unlink("images/".$img['image']);
}

/* xoá ảnh phụ */
$gal = $conn->query("SELECT image FROM product_images WHERE product_id=$id");

while($g = $gal->fetch_assoc()){
if(!empty($g['image']) && file_exists("images/".$g['image'])){
unlink("images/".$g['image']);
}
}

$conn->query("DELETE FROM product_images WHERE product_id=$id");
$conn->query("DELETE FROM products WHERE id=$id");

header("Location:?view=products&status=deleted");
exit();
}
// XÓA SẢN PHẨM
if(isset($_GET['delete_product'])){
    $id = (int)$_GET['delete_product'];

    $conn->query("DELETE FROM products WHERE id=$id");

    header("Location:?view=products");
    exit();
}
/* =================================
   F. QUẢN LÝ KHUYẾN MÃI / COUPON
   Các trường nâng cao được bổ sung bằng file SQL đi kèm.
================================= */
if (isset($_POST['save_coupon'])) {
    if (($_SESSION['role'] ?? '') !== 'admin') { http_response_code(403); exit('Không có quyền quản lý khuyến mãi'); }
    $couponId = (int)($_POST['coupon_id'] ?? 0);
    $eligibleUser=(int)($_POST['eligible_user_id'] ?? 0);
    $eligibleProduct=(int)($_POST['eligible_product_id'] ?? 0);
    $minUnit=(float)($_POST['min_unit_price'] ?? 0);
    $minQty=(int)($_POST['min_product_qty'] ?? 0);
    $minProductAmount=(float)($_POST['min_product_amount'] ?? 0);
    $code = strtoupper(trim((string)($_POST['code'] ?? '')));
    $discountType = ($_POST['discount_type'] ?? 'percent') === 'fixed' ? 'fixed' : 'percent';
    $discountValue = (float)($_POST['discount_value'] ?? 0);
    $expiry = trim((string)($_POST['expiry_date'] ?? ''));
    $startDate = trim((string)($_POST['start_date'] ?? date('Y-m-d')));
    $targetType = 'all';
    $targetId = 0;
    $minOrderAmount = (float)($_POST['min_order_amount'] ?? 0);
    $minOrderCount = (int)($_POST['min_order_count'] ?? 0);
    $maxDiscount = (float)($_POST['max_discount_amount'] ?? 0);
    $usageLimit = (int)($_POST['usage_limit'] ?? 0);
    $perUserLimit = (int)($_POST['per_user_limit'] ?? 1);
    $description = trim((string)($_POST['description'] ?? ''));
    $isActive = isset($_POST['is_active']) ? 1 : 0;

    $validDate = static function(string $date): bool {
        $d = DateTime::createFromFormat('!Y-m-d', $date);
        return $d && $d->format('Y-m-d') === $date;
    };

    $allowedTargets = ['all', 'product', 'user', 'order_count', 'amount'];
    $valid = $code !== ''
        && preg_match('/^[A-Z0-9_-]{3,40}$/', $code)
        && $discountValue > 0
        && ($discountType !== 'percent' || $discountValue <= 100)
        && ($discountType !== 'fixed' || $discountValue <= 100000000)
        && $validDate($startDate) && $validDate($expiry)
        && $startDate <= $expiry
        && in_array($targetType, $allowedTargets, true)
        && $minOrderAmount >= 0 && $minOrderCount >= 0
        && $maxDiscount >= 0 && $usageLimit >= 0
        && $perUserLimit >= 1 && $perUserLimit <= 1000;

    if (($targetType === 'product' || $targetType === 'user') && $targetId <= 0) $valid = false;
    if ($targetType === 'order_count' && $minOrderCount < 1) $valid = false;
    if ($targetType === 'amount' && $minOrderAmount <= 0) $valid = false;

    if ($eligibleUser < 0 || $eligibleProduct < 0 || $minUnit < 0 || $minQty < 0 || $minProductAmount < 0) $valid=false;
    if ($eligibleUser && !$conn->query("SELECT id FROM users WHERE role='customer' AND id=".$eligibleUser)->num_rows) $valid=false;
    if ($eligibleProduct && !$conn->query("SELECT id FROM products WHERE id=".$eligibleProduct)->num_rows) $valid=false;
    if (!$valid) {
        header("Location:?view=newsletter&status=coupon_invalid");
        exit();
    }

    $checkCode = $conn->prepare("SELECT id FROM coupons WHERE code=? AND id<>? LIMIT 1");
    $checkCode->bind_param("si", $code, $couponId);
    $checkCode->execute();
    $duplicate = $checkCode->get_result()->num_rows > 0;
    $checkCode->close();
    if ($duplicate) {
        header("Location:?view=newsletter&status=coupon_duplicate");
        exit();
    }

    // Giữ tương thích checkout cũ: discount_percent vẫn lưu phần trăm nếu là %.
    $legacyPercent = $discountType === 'percent' ? (int)round($discountValue) : 0;
    if ($couponId > 0) {
        $stmt = $conn->prepare("UPDATE coupons SET code=?, discount_percent=?, expiry_date=?, discount_type=?, discount_value=?, start_date=?, target_type=?, target_id=NULLIF(?,0), min_order_amount=?, min_order_count=?, max_discount_amount=NULLIF(?,0), usage_limit=NULLIF(?,0), per_user_limit=?, description=?, is_active=?, eligible_user_id=NULLIF(?,0), eligible_product_id=NULLIF(?,0), min_unit_price=?, min_product_qty=?, min_product_amount=? WHERE id=?");
        if (!$stmt) {
            header("Location:?view=newsletter&status=coupon_schema_missing");
            exit();
        }
        $stmt->bind_param("sissdssididiisiiididi", $code, $legacyPercent, $expiry, $discountType, $discountValue, $startDate, $targetType, $targetId, $minOrderAmount, $minOrderCount, $maxDiscount, $usageLimit, $perUserLimit, $description, $isActive, $eligibleUser, $eligibleProduct, $minUnit, $minQty, $minProductAmount, $couponId);
    } else {
        $stmt = $conn->prepare("INSERT INTO coupons (code,discount_percent,expiry_date,discount_type,discount_value,start_date,target_type,target_id,min_order_amount,min_order_count,max_discount_amount,usage_limit,per_user_limit,description,is_active,eligible_user_id,eligible_product_id,min_unit_price,min_product_qty,min_product_amount) VALUES (?,?,?,?,?,?,?,NULLIF(?,0),?,?,NULLIF(?,0),NULLIF(?,0),?,?,?,NULLIF(?,0),NULLIF(?,0),?,?,?)");
        if (!$stmt) {
            header("Location:?view=newsletter&status=coupon_schema_missing");
            exit();
        }
        $stmt->bind_param("sissdssididiisiiidid", $code, $legacyPercent, $expiry, $discountType, $discountValue, $startDate, $targetType, $targetId, $minOrderAmount, $minOrderCount, $maxDiscount, $usageLimit, $perUserLimit, $description, $isActive, $eligibleUser, $eligibleProduct, $minUnit, $minQty, $minProductAmount);
    }
    $saved = $stmt->execute();
    $stmt->close();
    header("Location:?view=newsletter&status=" . ($saved ? ($couponId > 0 ? "coupon_updated" : "coupon_created") : "coupon_error"));
    exit();
}

if (isset($_GET['delete_coupon'])) {
    if (($_SESSION['role'] ?? '') !== 'admin') { http_response_code(403); exit; }
    $id = (int)$_GET['delete_coupon'];
    $stmt = $conn->prepare("UPDATE coupons SET is_active=0 WHERE id=?");
    if ($stmt) {
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $stmt->close();
    }
    header("Location:?view=newsletter&status=coupon_deleted");
    exit();
}
/* =================================
    D. QUẢN LÝ NGƯỜI DÙNG
   ================================= */

// XÓA USER
if (isset($_GET['delete_user'])) {
    $deleteUserId = (int)$_GET['delete_user'];
    $currentUserId = (int)($_SESSION['user_id'] ?? 0);

    // Chặn ở phía máy chủ: không cho tài khoản đang đăng nhập tự xóa.
    if ($deleteUserId <= 0 || $currentUserId <= 0 || $deleteUserId === $currentUserId) {
        header("Location: ?view=users&status=cannot_delete_self");
        exit();
    }

    // Xóa bằng prepared statement.
    $stmt = $conn->prepare("DELETE FROM users WHERE id = ?");
    if ($stmt) {
        $stmt->bind_param("i", $deleteUserId);
        $stmt->execute();
        $deleted = $stmt->affected_rows;
        $stmt->close();

        header("Location: ?view=users&status=" . ($deleted > 0 ? "deleted" : "not_found"));
    } else {
        header("Location: ?view=users&status=delete_error");
    }
    exit();
}

/* =================================
    E. QUẢN LÝ NHÀ SẢN XUẤT
================================= */

// XÓA
if(isset($_GET['delete_nhasx'])){
    $id = (int)$_GET['delete_nhasx'];
    $conn->query("DELETE FROM nhasx WHERE id=$id");
    header("Location:?view=nhasx");
    exit();
}

// THÊM / SỬA SẢN PHẨM
if(isset($_POST['save_product'])){

$id = $_POST['id'] ?? '';

$name = mysqli_real_escape_string($conn,$_POST['name']);
$price = $_POST['price_new'];
$stock = $_POST['stock'];
$category = $_POST['category'];
$subcategory = $_POST['subcategory'];
$desc = mysqli_real_escape_string($conn,$_POST['description']);

$image = "";

/* upload ảnh */
if(!empty($_FILES['images']['name'][0])){

$filename = time().'_'.$_FILES['images']['name'][0];

move_uploaded_file(
$_FILES['images']['tmp_name'][0],
"images/".$filename
);

$image = $filename;

}

/* thêm mới */
if($id == ""){

$conn->query("
INSERT INTO products(name,price_new,stock,category,subcategory,description,image)
VALUES('$name','$price','$stock','$category','$subcategory','$desc','$image')
");

}else{

$img_sql = $image ? ",image='$image'" : "";

$conn->query("
UPDATE products
SET name='$name',
price_new='$price',
stock='$stock',
category='$category',
subcategory='$subcategory',
description='$desc'
$img_sql
WHERE id=$id
");

}

header("Location:?view=products");
exit();

}
// THÊM / SỬA
if(isset($_POST['save_nhasx'])){

$id = $_POST['nhasx_id'] ?? '';

$name = mysqli_real_escape_string($conn,$_POST['name']);
$phone = mysqli_real_escape_string($conn,$_POST['phone']);
$email = mysqli_real_escape_string($conn,$_POST['email']);
$address = mysqli_real_escape_string($conn,$_POST['address']);
$website = mysqli_real_escape_string($conn,$_POST['website']);
$country = mysqli_real_escape_string($conn,$_POST['country']);

$logo = '';

if(!empty($_FILES['logo']['name'])){
    $logo = time().'_'.$_FILES['logo']['name'];
    move_uploaded_file($_FILES['logo']['tmp_name'], 'images/'.$logo);
}

if($id == ''){

$conn->query("
INSERT INTO nhasx(name,phone,email,address,website,logo,country)
VALUES('$name','$phone','$email','$address','$website','$logo','$country')
");

}else{

$logo_sql = $logo ? ", logo='$logo'" : "";

$conn->query("
UPDATE nhasx
SET name='$name',
phone='$phone',
email='$email',
address='$address',
website='$website',
country='$country'
$logo_sql
WHERE id=$id
");

}

header("Location:?view=nhasx");
exit();
}

$editNhasx =
(isset($_GET['edit_nhasx']))
? $conn->query("SELECT * FROM nhasx WHERE id=".(int)$_GET['edit_nhasx'])->fetch_assoc()
: null;
// THÊM / SỬA USER
if(isset($_POST['save_user'])){

    $uid = $_POST['user_id'] ?? '';
    $fullname = mysqli_real_escape_string($conn,$_POST['fullname']);
    $email = mysqli_real_escape_string($conn,$_POST['email']);
    $role = mysqli_real_escape_string($conn,$_POST['role']);
    $password = $_POST['password'];

    if($uid == ''){

        $hash = password_hash($password,PASSWORD_DEFAULT);

        $conn->query("
        INSERT INTO users(fullname,email,password,role)
        VALUES('$fullname','$email','$hash','$role')
        ");

    }else{

        if(!empty($password)){
            $hash = password_hash($password,PASSWORD_DEFAULT);

            $conn->query("
            UPDATE users
            SET fullname='$fullname',
                email='$email',
                password='$hash',
                role='$role'
            WHERE id=$uid
            ");

        }else{

            $conn->query("
            UPDATE users
            SET fullname='$fullname',
                email='$email',
                role='$role'
            WHERE id=$uid
            ");
        }
    }

    header("Location:?view=users&status=saved");
    exit();
}

$editUser = (isset($_GET['edit_user_id']))
? $conn->query("SELECT * FROM users WHERE id=".(int)$_GET['edit_user_id'])->fetch_assoc()
: null;
/* =================================
    4. TRUY VẤN THỐNG KÊ
   ================================= */
$revenue = $conn->query("SELECT SUM(total_amount) as total FROM orders WHERE status='Đã duyệt'")->fetch_assoc()['total'] ?? 0;
$newOrders = $conn->query("SELECT COUNT(*) as total FROM orders WHERE status != 'Đã duyệt'")->fetch_assoc()['total'] ?? 0;
$totalOrders = $conn->query("SELECT COUNT(*) as total FROM orders")->fetch_assoc()['total'] ?? 0;
$totalNews = $conn->query("SELECT COUNT(*) as total FROM newsletter")->fetch_assoc()['total'] ?? 0;


$lowStockThreshold = 10;
$dashboardToday = date('Y-m-d');
$dashboardMonthStart = date('Y-m-01');
$dashboardStats = [
    'today_orders'=>0,'today_revenue'=>0,'month_revenue'=>0,
    'pending'=>0,'processing'=>0,'shipping'=>0,'completed'=>0,'cancelled'=>0,'other'=>0,
    'products'=>0,'stock_units'=>0,'out_stock'=>0,'low_stock'=>0
];
$dashboardScalarQueries = [
    'today_orders' => "SELECT COUNT(*) total FROM orders WHERE DATE(created_at)=CURDATE()",
    'today_revenue' => "SELECT COALESCE(SUM(total_amount),0) total FROM orders WHERE DATE(created_at)=CURDATE() AND status IN ('completed','Đã duyệt')",
    'month_revenue' => "SELECT COALESCE(SUM(total_amount),0) total FROM orders WHERE DATE(created_at) BETWEEN '{$dashboardMonthStart}' AND CURDATE() AND status IN ('completed','Đã duyệt')",
    'products' => "SELECT COUNT(*) total FROM products",
    'stock_units' => "SELECT COALESCE(SUM(stock),0) total FROM products",
    'out_stock' => "SELECT COUNT(*) total FROM products WHERE stock<=0",
    'low_stock' => "SELECT COUNT(*) total FROM products WHERE stock>0 AND stock<={$lowStockThreshold}"
];
foreach ($dashboardScalarQueries as $key=>$sql) {
    $q = $conn->query($sql);
    if ($q) { $row=$q->fetch_assoc(); $dashboardStats[$key] = in_array($key,['today_revenue','month_revenue'],true) ? (float)($row['total']??0) : (int)($row['total']??0); }
}
$statusDashboardSql = "SELECT
    SUM(CASE WHEN status IN ('pending','Chờ xử lý') THEN 1 ELSE 0 END) pending_count,
    SUM(CASE WHEN status='processing' THEN 1 ELSE 0 END) processing_count,
    SUM(CASE WHEN status='shipping' THEN 1 ELSE 0 END) shipping_count,
    SUM(CASE WHEN status IN ('completed','Đã duyệt') THEN 1 ELSE 0 END) completed_count,
    SUM(CASE WHEN status='cancelled' THEN 1 ELSE 0 END) cancelled_count,
    COUNT(*) total_count FROM orders";
$statusDashboardResult = $conn->query($statusDashboardSql);
if ($statusDashboardResult && ($sr=$statusDashboardResult->fetch_assoc())) {
    $dashboardStats['pending']=(int)($sr['pending_count']??0);
    $dashboardStats['processing']=(int)($sr['processing_count']??0);
    $dashboardStats['shipping']=(int)($sr['shipping_count']??0);
    $dashboardStats['completed']=(int)($sr['completed_count']??0);
    $dashboardStats['cancelled']=(int)($sr['cancelled_count']??0);
    $dashboardStats['other']=max(0,(int)($sr['total_count']??0)-$dashboardStats['pending']-$dashboardStats['processing']-$dashboardStats['shipping']-$dashboardStats['completed']-$dashboardStats['cancelled']);
}
$dashboardLowStockRows=[];
$lowStockResult=$conn->query("SELECT id,name,stock,category,price_new FROM products WHERE stock<=".$lowStockThreshold." ORDER BY stock ASC, name ASC LIMIT 12");
if($lowStockResult) while($r=$lowStockResult->fetch_assoc()) $dashboardLowStockRows[]=$r;
$dashboardRecentOrders=[];
$recentOrderResult=$conn->query("SELECT id,fullname,total_amount,status,created_at FROM orders ORDER BY created_at DESC,id DESC LIMIT 8");
if($recentOrderResult) while($r=$recentOrderResult->fetch_assoc()) $dashboardRecentOrders[]=$r;
$dashboardCategoryRows=[];
$categoryStockResult=$conn->query("SELECT COALESCE(NULLIF(category,''),'Chưa phân loại') category,COUNT(*) sku,COALESCE(SUM(stock),0) units FROM products GROUP BY category ORDER BY sku DESC LIMIT 8");
if($categoryStockResult) while($r=$categoryStockResult->fetch_assoc()) $dashboardCategoryRows[]=$r;
$dashboardReviewStats=['total'=>0,'avg_rating'=>0,'positive'=>0,'negative'=>0,'neutral'=>0];
$reviewStatsResult=$conn->query("SELECT COUNT(*) total,COALESCE(ROUND(AVG(rating),1),0) avg_rating,SUM(CASE WHEN rating>=4 THEN 1 ELSE 0 END) positive,SUM(CASE WHEN rating<=2 THEN 1 ELSE 0 END) negative,SUM(CASE WHEN rating=3 THEN 1 ELSE 0 END) neutral FROM reviews WHERE COALESCE(parent_id,0)=0");
if($reviewStatsResult && ($rr=$reviewStatsResult->fetch_assoc())) {
    foreach($dashboardReviewStats as $key=>$value) $dashboardReviewStats[$key]=in_array($key,['avg_rating'],true)?(float)($rr[$key]??0):(int)($rr[$key]??0);
}
$dashboardRecentReviews=[];
$recentReviewsResult=$conn->query("SELECT r.id,r.customer_name,r.rating,r.comment,r.created_at,p.name product_name FROM reviews r LEFT JOIN products p ON p.id=r.product_id WHERE COALESCE(r.parent_id,0)=0 ORDER BY r.created_at DESC,r.id DESC LIMIT 10");
if($recentReviewsResult) while($r=$recentReviewsResult->fetch_assoc()) $dashboardRecentReviews[]=$r;
$dashboardPoorReviews=[];
$poorReviewsResult=$conn->query("SELECT r.id,r.customer_name,r.rating,r.comment,r.created_at,p.name product_name FROM reviews r LEFT JOIN products p ON p.id=r.product_id WHERE COALESCE(r.parent_id,0)=0 AND r.rating<=2 ORDER BY r.created_at DESC,r.id DESC LIMIT 5");
if($poorReviewsResult) while($r=$poorReviewsResult->fetch_assoc()) $dashboardPoorReviews[]=$r;
$dashboardTopProducts=[];
$topDashboardResult=$conn->query("SELECT p.name,COALESCE(SUM(od.quantity),0) quantity_sold FROM order_details od INNER JOIN orders o ON o.id=od.order_id INNER JOIN products p ON p.id=od.product_id WHERE o.created_at >= DATE_SUB(CURDATE(),INTERVAL 30 DAY) AND o.status IN ('completed','Đã duyệt') GROUP BY p.id,p.name ORDER BY quantity_sold DESC LIMIT 5");
if($topDashboardResult) while($r=$topDashboardResult->fetch_assoc()) $dashboardTopProducts[]=$r;
$dashboardStatusLabels=['Chờ xử lý','Đang xử lý','Đang giao','Hoàn thành','Đã hủy','Khác'];
$dashboardStatusValues=[$dashboardStats['pending'],$dashboardStats['processing'],$dashboardStats['shipping'],$dashboardStats['completed'],$dashboardStats['cancelled'],$dashboardStats['other']];
$dashboardCategoryLabels=array_map(fn($r)=>(string)$r['category'],$dashboardCategoryRows);
$dashboardCategoryValues=array_map(fn($r)=>(int)$r['sku'],$dashboardCategoryRows);

$chart_labels = [];
$chart_revenue = [];
$chart_orders = [];

for ($i = 6; $i >= 0; $i--) {

    $date_label = date('d/m', strtotime("-$i days"));
    $date_sql   = date('Y-m-d', strtotime("-$i days"));

    $chart_labels[] = $date_label;

    // doanh thu
    $sql1 = "
    SELECT SUM(total_amount) as total
    FROM orders
    WHERE status='Đã duyệt'
    AND DATE(approved_at)='$date_sql'
    ";

    $r1 = $conn->query($sql1)->fetch_assoc();
    $chart_revenue[] = (float)($r1['total'] ?? 0);

    // Số đơn: đếm tất cả đơn được tạo trong ngày, không phụ thuộc trạng thái.
    // Dùng created_at để thống kê đúng ngày khách đặt hàng.
    $sql2 = "
        SELECT COUNT(*) AS total
        FROM orders
        WHERE DATE(created_at) = '$date_sql'
    ";

    $r2Result = $conn->query($sql2);
    $r2 = $r2Result ? $r2Result->fetch_assoc() : null;
    $chart_orders[] = (int)($r2['total'] ?? 0);
}

/* =================================
   BÁO CÁO & THỐNG KÊ KINH DOANH
   Nguồn dữ liệu: orders, order_details,
   products, customers trong shop_db.
================================= */
$reportPeriod = $_GET['period'] ?? 'month';
$today = date('Y-m-d');
$selectedMonth = $_GET['month'] ?? date('Y-m');
$selectedYear = (int)($_GET['year'] ?? date('Y'));
$reportStart = date('Y-m-01');
$reportEnd = $today;

$validMonth = DateTime::createFromFormat('!Y-m', $selectedMonth);
if (!$validMonth || $validMonth->format('Y-m') !== $selectedMonth) {
    $selectedMonth = date('Y-m');
}
if ($selectedYear < 2000 || $selectedYear > 2100) {
    $selectedYear = (int)date('Y');
}

if ($reportPeriod === 'today') {
    $reportStart = $today;
    $reportEnd = $today;
} elseif ($reportPeriod === 'week') {
    $reportStart = date('Y-m-d', strtotime('-6 days'));
    $reportEnd = $today;
} elseif ($reportPeriod === 'quarter') {
    $quarter = (int)ceil((int)date('n') / 3);
    $selectedQuarter = (int)($_GET['quarter'] ?? $quarter);
    if ($selectedQuarter < 1 || $selectedQuarter > 4) $selectedQuarter = $quarter;
    $selectedYear = (int)($_GET['year'] ?? date('Y'));
    if ($selectedYear < 2000 || $selectedYear > 2100) $selectedYear = (int)date('Y');
    $firstMonth = (($selectedQuarter - 1) * 3) + 1;
    $reportStart = sprintf('%04d-%02d-01', $selectedYear, $firstMonth);
    $reportEnd = date('Y-m-t', strtotime(sprintf('%04d-%02d-01', $selectedYear, $firstMonth + 2)));
    if ($reportEnd > $today) $reportEnd = $today;
} elseif ($reportPeriod === 'year') {
    $reportStart = sprintf('%04d-01-01', $selectedYear);
    $reportEnd = sprintf('%04d-12-31', $selectedYear);
    if ($reportEnd > $today) $reportEnd = $today;
} elseif ($reportPeriod === 'custom') {
    $customStart = $_GET['start_date'] ?? date('Y-m-01');
    $customEnd = $_GET['end_date'] ?? $today;
    $startObj = DateTime::createFromFormat('!Y-m-d', $customStart);
    $endObj = DateTime::createFromFormat('!Y-m-d', $customEnd);
    if ($startObj && $endObj && $startObj->format('Y-m-d') === $customStart &&
        $endObj->format('Y-m-d') === $customEnd && $customStart <= $customEnd) {
        $reportStart = $customStart;
        $reportEnd = $customEnd;
    } else {
        $reportPeriod = 'month';
        $reportStart = $selectedMonth . '-01';
        $reportEnd = ($selectedMonth === date('Y-m')) ? $today : date('Y-m-t', strtotime($reportStart));
    }
} else {
    $reportPeriod = 'month';
    $reportStart = $selectedMonth . '-01';
    $reportEnd = ($selectedMonth === date('Y-m')) ? $today : date('Y-m-t', strtotime($reportStart));
}

/*
 * CSDL hiện tại không có completed_at. Vì vậy các báo cáo thời gian
 * được phân nhóm theo orders.created_at (ngày khách đặt đơn).
 * Doanh thu chỉ cộng đơn completed và dữ liệu cũ "Đã duyệt".
 * Không gọi đây là lợi nhuận vì products không có trường giá vốn.
 */
$completedStatusSql = "('completed', 'Đã duyệt')";
$reportRevenue = 0.0;
$reportOrders = 0;
$reportCompleted = 0;
$reportPending = 0;
$reportProcessing = 0;
$reportShipping = 0;
$reportCancelled = 0;
$reportOtherStatus = 0;
$reportAverage = 0.0;
$reportNewCustomers = 0;
$reportReturningCustomers = 0;

$summaryStmt = $conn->prepare("
    SELECT
        COALESCE(SUM(CASE WHEN status IN ('completed','Đã duyệt')
            THEN total_amount ELSE 0 END), 0) AS revenue,
        COUNT(*) AS total_orders,
        SUM(CASE WHEN status IN ('completed','Đã duyệt') THEN 1 ELSE 0 END) AS completed_orders,
        SUM(CASE WHEN status IN ('pending','Chờ xử lý') THEN 1 ELSE 0 END) AS pending_orders,
        SUM(CASE WHEN status='processing' THEN 1 ELSE 0 END) AS processing_orders,
        SUM(CASE WHEN status='shipping' THEN 1 ELSE 0 END) AS shipping_orders,
        SUM(CASE WHEN status='cancelled' THEN 1 ELSE 0 END) AS cancelled_orders
    FROM orders
    WHERE DATE(created_at) BETWEEN ? AND ?
");
if ($summaryStmt) {
    $summaryStmt->bind_param("ss", $reportStart, $reportEnd);
    $summaryStmt->execute();
    $summary = $summaryStmt->get_result()->fetch_assoc() ?: [];
    $reportRevenue = (float)($summary['revenue'] ?? 0);
    $reportOrders = (int)($summary['total_orders'] ?? 0);
    $reportCompleted = (int)($summary['completed_orders'] ?? 0);
    $reportPending = (int)($summary['pending_orders'] ?? 0);
    $reportProcessing = (int)($summary['processing_orders'] ?? 0);
    $reportShipping = (int)($summary['shipping_orders'] ?? 0);
    $reportCancelled = (int)($summary['cancelled_orders'] ?? 0);
    $reportOtherStatus = max(0, $reportOrders - $reportCompleted - $reportPending - $reportProcessing - $reportShipping - $reportCancelled);
    $summaryStmt->close();
}
$reportAverage = $reportCompleted > 0 ? $reportRevenue / $reportCompleted : 0;

/* So sánh với kỳ liền trước có cùng số ngày. */
$periodDays = max(1, (int)((strtotime($reportEnd) - strtotime($reportStart)) / 86400) + 1);
$previousEnd = date('Y-m-d', strtotime($reportStart . ' -1 day'));
$previousStart = date('Y-m-d', strtotime($previousEnd . ' -' . ($periodDays - 1) . ' days'));
$previousRevenue = 0.0;
$previousOrders = 0;
$previousStmt = $conn->prepare("
    SELECT COALESCE(SUM(CASE WHEN status IN ('completed','Đã duyệt')
        THEN total_amount ELSE 0 END),0) AS revenue, COUNT(*) AS total_orders
    FROM orders WHERE DATE(created_at) BETWEEN ? AND ?
");
if ($previousStmt) {
    $previousStmt->bind_param("ss", $previousStart, $previousEnd);
    $previousStmt->execute();
    $previousRow = $previousStmt->get_result()->fetch_assoc() ?: [];
    $previousRevenue = (float)($previousRow['revenue'] ?? 0);
    $previousOrders = (int)($previousRow['total_orders'] ?? 0);
    $previousStmt->close();
}
$revenueGrowth = $previousRevenue > 0 ? (($reportRevenue - $previousRevenue) / $previousRevenue) * 100 : null;
$orderGrowth = $previousOrders > 0 ? (($reportOrders - $previousOrders) / $previousOrders) * 100 : null;

/* Biểu đồ: theo tháng khi xem năm; theo ngày ở các kỳ còn lại. */
$reportLabels = [];
$reportRevenueData = [];
$reportOrderData = [];
$groupFormat = ($reportPeriod === 'year') ? '%Y-%m' : '%Y-%m-%d';
$chartStmt = $conn->prepare("
    SELECT DATE_FORMAT(created_at, ?) AS period_key,
           COALESCE(SUM(CASE WHEN status IN ('completed','Đã duyệt')
               THEN total_amount ELSE 0 END),0) AS revenue,
           COUNT(*) AS order_count
    FROM orders
    WHERE DATE(created_at) BETWEEN ? AND ?
    GROUP BY DATE_FORMAT(created_at, ?)
    ORDER BY period_key
");
$chartMap = [];
if ($chartStmt) {
    $chartStmt->bind_param("ssss", $groupFormat, $reportStart, $reportEnd, $groupFormat);
    $chartStmt->execute();
    $chartResult = $chartStmt->get_result();
    while ($row = $chartResult->fetch_assoc()) $chartMap[$row['period_key']] = $row;
    $chartStmt->close();
}
if ($reportPeriod === 'year') {
    for ($m = 1; $m <= 12; $m++) {
        $key = sprintf('%04d-%02d', $selectedYear, $m);
        $reportLabels[] = 'Tháng ' . $m;
        $reportRevenueData[] = (float)($chartMap[$key]['revenue'] ?? 0);
        $reportOrderData[] = (int)($chartMap[$key]['order_count'] ?? 0);
    }
} else {
    $cursor = new DateTime($reportStart);
    $lastDay = new DateTime($reportEnd);
    while ($cursor <= $lastDay) {
        $key = $cursor->format('Y-m-d');
        $reportLabels[] = $cursor->format('d/m');
        $reportRevenueData[] = (float)($chartMap[$key]['revenue'] ?? 0);
        $reportOrderData[] = (int)($chartMap[$key]['order_count'] ?? 0);
        $cursor->modify('+1 day');
    }
}

/* Top sản phẩm: dựa trên chi tiết đơn hàng thực tế, không dùng cột sold tổng lũy kế. */
$topProducts = [];
$productStmt = $conn->prepare("
    SELECT p.id, p.name,
           COALESCE(SUM(od.quantity),0) AS quantity_sold,
           COALESCE(SUM(od.quantity * od.price),0) AS product_revenue
    FROM order_details od
    INNER JOIN orders o ON o.id = od.order_id
    INNER JOIN products p ON p.id = od.product_id
    WHERE DATE(o.created_at) BETWEEN ? AND ?
      AND o.status IN ('completed','Đã duyệt')
    GROUP BY p.id, p.name
    ORDER BY quantity_sold DESC, product_revenue DESC
    LIMIT 10
");
if ($productStmt) {
    $productStmt->bind_param("ss", $reportStart, $reportEnd);
    $productStmt->execute();
    $productResult = $productStmt->get_result();
    while ($row = $productResult->fetch_assoc()) $topProducts[] = $row;
    $productStmt->close();
}

/* Phân tích phương thức thanh toán. */
$paymentStats = [];
$paymentStmt = $conn->prepare("
    SELECT payment_method, COUNT(*) AS order_count,
           COALESCE(SUM(CASE WHEN status IN ('completed','Đã duyệt')
               THEN total_amount ELSE 0 END),0) AS revenue
    FROM orders
    WHERE DATE(created_at) BETWEEN ? AND ?
    GROUP BY payment_method
    ORDER BY order_count DESC
");
if ($paymentStmt) {
    $paymentStmt->bind_param("ss", $reportStart, $reportEnd);
    $paymentStmt->execute();
    $paymentResult = $paymentStmt->get_result();
    while ($row = $paymentResult->fetch_assoc()) $paymentStats[] = $row;
    $paymentStmt->close();
}

/* Khách hàng: định danh theo số điện thoại trong orders. */
$topCustomers = [];
$customerStmt = $conn->prepare("
    SELECT phone, MAX(fullname) AS fullname,
           COUNT(*) AS order_count,
           COALESCE(SUM(CASE WHEN status IN ('completed','Đã duyệt')
               THEN total_amount ELSE 0 END),0) AS total_spent
    FROM orders
    WHERE DATE(created_at) BETWEEN ? AND ?
    GROUP BY phone
    ORDER BY total_spent DESC, order_count DESC
    LIMIT 10
");
if ($customerStmt) {
    $customerStmt->bind_param("ss", $reportStart, $reportEnd);
    $customerStmt->execute();
    $customerResult = $customerStmt->get_result();
    while ($row = $customerResult->fetch_assoc()) $topCustomers[] = $row;
    $customerStmt->close();
}
$newCustomerStmt = $conn->prepare("SELECT COUNT(*) AS total FROM customers WHERE DATE(created_at) BETWEEN ? AND ?");
if ($newCustomerStmt) {
    $newCustomerStmt->bind_param("ss", $reportStart, $reportEnd);
    $newCustomerStmt->execute();
    $reportNewCustomers = (int)($newCustomerStmt->get_result()->fetch_assoc()['total'] ?? 0);
    $newCustomerStmt->close();
}
$returningStmt = $conn->prepare("
    SELECT COUNT(*) AS total FROM (
        SELECT phone FROM orders
        WHERE DATE(created_at) BETWEEN ? AND ?
          AND status IN ('completed','Đã duyệt')
        GROUP BY phone HAVING COUNT(*) >= 2
    ) AS returning_customers
");
if ($returningStmt) {
    $returningStmt->bind_param("ss", $reportStart, $reportEnd);
    $returningStmt->execute();
    $reportReturningCustomers = (int)($returningStmt->get_result()->fetch_assoc()['total'] ?? 0);
    $returningStmt->close();
}

/* Danh sách đơn trong kỳ, có phân trang 20 dòng. */
$reportPage = max(1, (int)($_GET['report_page'] ?? 1));
$reportPerPage = 20;
$reportOffset = ($reportPage - 1) * $reportPerPage;
$reportOrderRows = [];
$reportOrderCountStmt = $conn->prepare("SELECT COUNT(*) AS total FROM orders WHERE DATE(created_at) BETWEEN ? AND ?");
$reportOrderTotal = 0;
if ($reportOrderCountStmt) {
    $reportOrderCountStmt->bind_param("ss", $reportStart, $reportEnd);
    $reportOrderCountStmt->execute();
    $reportOrderTotal = (int)($reportOrderCountStmt->get_result()->fetch_assoc()['total'] ?? 0);
    $reportOrderCountStmt->close();
}
$reportTotalPages = max(1, (int)ceil($reportOrderTotal / $reportPerPage));
if ($reportPage > $reportTotalPages) {
    $reportPage = $reportTotalPages;
    $reportOffset = ($reportPage - 1) * $reportPerPage;
}
$orderRowsStmt = $conn->prepare("
    SELECT id, fullname, phone, total_amount, payment_method, status, created_at
    FROM orders
    WHERE DATE(created_at) BETWEEN ? AND ?
    ORDER BY created_at DESC
    LIMIT ? OFFSET ?
");
if ($orderRowsStmt) {
    $orderRowsStmt->bind_param("ssii", $reportStart, $reportEnd, $reportPerPage, $reportOffset);
    $orderRowsStmt->execute();
    $orderRowsResult = $orderRowsStmt->get_result();
    while ($row = $orderRowsResult->fetch_assoc()) $reportOrderRows[] = $row;
    $orderRowsStmt->close();
}

/* Xuất Excel dạng CSV UTF-8 BOM, giữ đúng bộ lọc hiện tại. */
if ($view === 'reports' && isset($_GET['export_report']) && $_GET['export_report'] === 'excel') {
    $filename = 'VietDuc_BaoCao_' . $reportStart . '_den_' . $reportEnd . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    echo "\xEF\xBB\xBF";
    $out = fopen('php://output', 'w');
    fputcsv($out, ['BAO CAO THONG KE VIET DUC PHARMACY']);
    fputcsv($out, ['Tu ngay', $reportStart, 'Den ngay', $reportEnd]);
    fputcsv($out, ['Doanh thu', $reportRevenue, 'Tong don', $reportOrders, 'Don hoan thanh', $reportCompleted]);
    fputcsv($out, ['Don cho xu ly', $reportPending, 'Don dang xu ly', $reportProcessing, 'Don dang giao', $reportShipping, 'Don da huy', $reportCancelled]);
    fputcsv($out, []);
    fputcsv($out, ['TOP SAN PHAM', 'So luong ban', 'Doanh thu']);
    foreach ($topProducts as $item) fputcsv($out, [$item['name'], $item['quantity_sold'], $item['product_revenue']]);
    fputcsv($out, []);
    fputcsv($out, ['TOP KHACH HANG', 'So dien thoai', 'So don', 'Tong chi tieu']);
    foreach ($topCustomers as $item) fputcsv($out, [$item['fullname'], $item['phone'], $item['order_count'], $item['total_spent']]);
    fputcsv($out, []);
    fputcsv($out, ['CHI TIET DON HANG', 'Khach hang', 'So dien thoai', 'Ngay dat', 'Thanh toan', 'Trang thai', 'Tong tien']);
    $allExportStmt = $conn->prepare("
        SELECT id, fullname, phone, created_at, payment_method, status, total_amount
        FROM orders WHERE DATE(created_at) BETWEEN ? AND ? ORDER BY created_at DESC
    ");
    if ($allExportStmt) {
        $allExportStmt->bind_param("ss", $reportStart, $reportEnd);
        $allExportStmt->execute();
        $allExportResult = $allExportStmt->get_result();
        while ($r = $allExportResult->fetch_assoc()) {
            fputcsv($out, [$r['id'], $r['fullname'], $r['phone'], $r['created_at'], $r['payment_method'], $r['status'], $r['total_amount']]);
        }
        $allExportStmt->close();
    }
    fclose($out);
    exit();
}

$sub_categories_json = json_encode([
    'thuc-pham-chuc-nang' => ['vitamin' => 'Vitamin', 'mien-dich' => 'Miễn dịch', 'tieu-hoa' => 'Tiêu hoá'],
    'duoc-my-pham' => ['cham-soc-da-mat' => 'Da mặt', 'kem-chong-nang' => 'Chống nắng'],
    'thuoc' => ['giam-dau-ha-sot' => 'Giảm đau', 'cam-cum' => 'Cảm cúm']
]);
$editProduct = (isset($_GET['edit_id'])) ? $conn->query("SELECT * FROM products WHERE id=".(int)$_GET['edit_id'])->fetch_assoc() : null;
$editCoupon = (isset($_GET['edit_coupon_id'])) ? $conn->query("SELECT * FROM coupons WHERE id=".(int)$_GET['edit_coupon_id'])->fetch_assoc() : null;
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Viet Duc Admin | Quản Trị Hệ Thống</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf-autotable/3.5.23/jspdf.plugin.autotable.min.js"></script>
    <link rel="stylesheet" href="css/admin.user.css">
</head>
<body>

<div class="sidebar">
    <div class="p-4 mb-3">
        <h4 class="text-info fw-bold mb-0">QUẢN LÝ</h4>
        <small class="text-muted">Pharmacy Admin</small>
        
    </div>
    <a href="?view=dashboard" class="<?= $view=='dashboard'?'active':'' ?>"><i class="fas fa-chart-pie me-2"></i> <span>Dashboard</span></a>
    <a href="?view=orders" class="<?= $view=='orders'?'active':'' ?>"><i class="fas fa-shopping-bag me-2"></i> <span>Đơn hàng</span></a>
    <a href="?view=reports" class="<?= $view=='reports'?'active':'' ?>"><i class="fas fa-chart-line me-2"></i> <span>Báo cáo & Thống kê</span></a>
    <a href="?view=products" class="<?= $view=='products'?'active':'' ?>"><i class="fas fa-boxes me-2"></i> <span>Sản phẩm</span></a>
    <a href="?view=reviews" class="<?= $view=='reviews'?'active':'' ?>"><i class="fas fa-star me-2"></i> <span>Quản lý đánh giá</span></a>
    <a href="?view=nhasx" class="<?= $view=='nhasx'?'active':'' ?>"><i class="fas fa-industry me-2"></i><span>Nhà sản xuất</span>
</a>
    <a href="?view=customers" class="<?= $view=='customers'?'active':'' ?>"><i class="fas fa-users me-2"></i> <span>Khách hàng</span></a>
    <a href="?view=consult" class="<?= $view=='consult'?'active':'' ?>">
<i class="fas fa-phone me-2"></i> <span>Tư vấn khách</span>
</a>
   
   <a href="?view=users" class="<?= $view=='users'?'active':'' ?>">
<i class="fas fa-user-shield me-2"></i> <span>Người dùng</span>
</a>
    <a href="?view=newsletter" class="<?= $view=='newsletter'?'active':'' ?>"><i class="fas fa-envelope-open-text me-2"></i> <span>Khuyến mãi</span></a>
     <a href="admin_chat.php"><i class="fas fa-comments me-2"></i> <span>Chat khách hàng</span></a>
     <a href="admin.gocsk.php"><i class="fas fa-heartbeat me-2"></i> <span> Quản lý góc sức khỏe</span>
</a>
<a href="index.php" target="_blank"><i class="fas fa-globe me-2"></i> <span>Xem Website</span>
</a>
    <a href="logout.php?scope=office" class="text-danger mt-5"><i class="fas fa-sign-out-alt me-2"></i> <span>Đăng xuất</span></a>
</div>

<div class="main">
<style id="admin-global-font-20">
/* Đồng bộ cỡ chữ toàn bộ nội dung quản trị theo yêu cầu: 20px */
.main :is(p, span, div, td, th, label, input, select, textarea, button, a, small, strong, li, h1, h2, h3, h4, h5, h6) {
    font-size: 20px !important;
}
/* Giữ kích thước biểu tượng và vùng biểu đồ phù hợp, không làm vỡ bố cục */
.main i, .main .fas, .main .far, .main .fab, .main svg, .main canvas {
    font-size: inherit;
}
.main input, .main select, .main textarea { line-height: 1.4; }
.main button, .main .btn { line-height: 1.35; }
</style>
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h3 class="fw-bold mb-0 text-dark">Hệ thống Quản trị / <span class="text-primary text-capitalize"><?= $view ?></span></h3>
        <?php if($view != 'dashboard' && $view != 'customers' && $view != 'reports'): ?>
        <div>
            <a href="?action=export&view=<?= $view ?>" class="btn btn-success btn-sm btn-round shadow-sm"><i class="fas fa-file-excel me-2"></i>Excel</a>
            <button onclick="exportTableToPDF()" class="btn btn-danger btn-sm btn-round ms-2 shadow-sm"><i class="fas fa-file-pdf me-2"></i>PDF</button>
        </div>
        <?php endif; ?>
    </div>

    <?php if($view=='dashboard'): ?>
    <style>
      .dash-wrap{color:#172b4d}.dash-head{display:flex;justify-content:space-between;align-items:flex-start;gap:14px;flex-wrap:wrap;margin-bottom:18px}.dash-head h4{font-weight:850;margin:0}.dash-muted{color:#718096;font-size:13px}.dash-kpi{height:100%;background:#fff;border:1px solid #e7edf5;border-radius:15px;padding:17px 18px;box-shadow:0 5px 18px rgba(23,43,77,.05);position:relative;overflow:hidden}.dash-kpi .label{font-size:12px;color:#718096;font-weight:750;text-transform:uppercase;letter-spacing:.35px}.dash-kpi .value{font-size:clamp(22px,2vw,30px);font-weight:850;margin:9px 0 3px;line-height:1.2}.dash-kpi .note{font-size:12px;color:#8995a5}.dash-kpi .ico{position:absolute;right:17px;top:16px;font-size:23px;opacity:.16}.dash-panel{background:#fff;border:1px solid #e7edf5;border-radius:15px;padding:20px;box-shadow:0 5px 18px rgba(23,43,77,.045);height:100%}.dash-panel h5{font-size:17px;font-weight:800;margin:0}.dash-chart{height:285px;position:relative;margin-top:15px}.dash-table th{font-size:11px;text-transform:uppercase;color:#718096;background:#f6f8fb;white-space:nowrap}.dash-table td{font-size:13px;vertical-align:middle}.dash-link{font-size:12px;font-weight:700;text-decoration:none}.dash-stock-row{display:flex;justify-content:space-between;gap:12px;padding:11px 0;border-bottom:1px solid #eef1f5}.dash-stock-row:last-child{border-bottom:0}.dash-stock-name{font-weight:700;font-size:13px}.dash-pill{border-radius:30px;padding:4px 9px;font-size:11px;font-weight:800;white-space:nowrap}.dash-alert{background:#fff7ed;color:#c2410c}.dash-danger{background:#fef2f2;color:#b91c1c}.dash-good{background:#ecfdf5;color:#047857}.dash-statline{display:flex;justify-content:space-between;padding:9px 0;border-bottom:1px solid #eef1f5;font-size:13px}.dash-statline:last-child{border-bottom:0}
      .dash-revenue-chart{width:100%;min-width:0;height:clamp(340px,32vw,490px);position:relative}
      .dash-revenue-chart canvas{display:block;width:100%!important;height:100%!important;max-width:100%!important;max-height:none!important}
      @media(max-width:767px){.dash-revenue-chart{height:320px}}
    </style>
    <div class="dash-wrap">
      <div class="dash-head"><div><h4>Tổng quan hoạt động kinh doanh</h4><div class="dash-muted">Dữ liệu cập nhật theo cơ sở dữ liệu hiện tại · <?= date('d/m/Y H:i') ?></div></div><div class="d-flex gap-2 flex-wrap"><a class="btn btn-outline-primary btn-sm" href="?view=orders"><i class="fas fa-receipt me-1"></i> Quản lý đơn</a><a class="btn btn-outline-success btn-sm" href="?view=products"><i class="fas fa-boxes me-1"></i> Quản lý kho</a><a class="btn btn-primary btn-sm" href="?view=reports"><i class="fas fa-chart-line me-1"></i> Báo cáo chi tiết</a></div></div>
      <div class="row g-3 mb-3">
        <div class="col-6 col-xl-3"><div class="dash-kpi"><div class="label">Tổng đơn hàng</div><div class="value"><?= number_format($totalOrders) ?></div><div class="note">Hôm nay: <?= number_format($dashboardStats['today_orders']) ?> đơn</div><i class="fas fa-receipt ico text-primary"></i></div></div>
        <div class="col-6 col-xl-3"><div class="dash-kpi"><div class="label">Doanh thu hôm nay</div><div class="value text-primary"><?= number_format($dashboardStats['today_revenue'],0,',','.') ?>đ</div><div class="note">Đơn hoàn thành/đã duyệt</div><i class="fas fa-money-bill-wave ico text-primary"></i></div></div>
        <div class="col-6 col-xl-3"><div class="dash-kpi"><div class="label">Doanh thu tháng này</div><div class="value text-success"><?= number_format($dashboardStats['month_revenue'],0,',','.') ?>đ</div><div class="note">Từ ngày <?= date('01/m/Y') ?> đến nay</div><i class="fas fa-chart-line ico text-success"></i></div></div>
        <div class="col-6 col-xl-3"><div class="dash-kpi"><div class="label">Đơn chờ xử lý</div><div class="value text-warning"><?= number_format($dashboardStats['pending']) ?></div><div class="note">Cần kiểm tra và xác nhận</div><i class="fas fa-clock ico text-warning"></i></div></div>
      </div>
      <div class="row g-3 mb-3">
        <div class="col-6 col-xl-3"><div class="dash-kpi"><div class="label">Tổng mã sản phẩm</div><div class="value"><?= number_format($dashboardStats['products']) ?></div><div class="note">Tổng số sản phẩm trong cửa hàng</div><i class="fas fa-box ico"></i></div></div>
        <div class="col-6 col-xl-3"><div class="dash-kpi"><div class="label">Tổng tồn kho</div><div class="value text-info"><?= number_format($dashboardStats['stock_units']) ?></div><div class="note">Tổng số lượng đơn vị trong kho</div><i class="fas fa-warehouse ico text-info"></i></div></div>
        <div class="col-6 col-xl-3"><div class="dash-kpi"><div class="label">Sản phẩm sắp hết</div><div class="value text-warning"><?= number_format($dashboardStats['low_stock']) ?></div><div class="note">Tồn từ 1 đến <?= $lowStockThreshold ?> sản phẩm</div><i class="fas fa-exclamation-triangle ico text-warning"></i></div></div>
        <div class="col-6 col-xl-3"><div class="dash-kpi"><div class="label">Sản phẩm hết hàng</div><div class="value text-danger"><?= number_format($dashboardStats['out_stock']) ?></div><div class="note">Tồn kho bằng 0 hoặc âm</div><i class="fas fa-ban ico text-danger"></i></div></div>
      </div>
      <div class="row g-3 mb-3">
        <div class="col-lg-8"><div class="dash-panel"><div class="d-flex justify-content-between align-items-start gap-2"><div><h5>Doanh thu & số đơn trong 7 ngày</h5><div class="dash-muted">Doanh thu tính từ đơn hoàn thành/đã duyệt</div></div><a href="?view=reports" class="dash-link">Xem báo cáo →</a></div><div class="dash-chart dash-revenue-chart"><canvas id="chart"></canvas></div></div></div>
        <div class="col-lg-4"><div class="dash-panel"><h5>Cơ cấu trạng thái đơn hàng</h5><div class="dash-muted">Tổng hợp toàn bộ đơn hiện có</div><div class="dash-chart" style="height:245px"><canvas id="dashboardStatusChart"></canvas></div><div class="dash-statline"><span>Chờ xử lý</span><strong><?= $dashboardStats['pending'] ?></strong></div><div class="dash-statline"><span>Đang xử lý</span><strong><?= $dashboardStats['processing'] ?></strong></div><div class="dash-statline"><span>Đang giao</span><strong><?= $dashboardStats['shipping'] ?></strong></div><div class="dash-statline"><span>Hoàn thành</span><strong class="text-success"><?= $dashboardStats['completed'] ?></strong></div><div class="dash-statline"><span>Đã hủy</span><strong class="text-danger"><?= $dashboardStats['cancelled'] ?></strong></div></div></div>
      </div>
      <div class="row g-3 mb-3">
        <div class="col-lg-7"><div class="dash-panel"><div class="d-flex justify-content-between align-items-center mb-3"><div><h5>Cảnh báo tồn kho</h5><div class="dash-muted">Ngưỡng sắp hết mặc định: <?= $lowStockThreshold ?> đơn vị</div></div><a href="?view=products" class="dash-link">Mở kho hàng →</a></div>
          <?php if(!$dashboardLowStockRows): ?><div class="text-center text-success py-4"><i class="fas fa-check-circle me-2"></i>Chưa có sản phẩm nào dưới ngưỡng tồn kho.</div><?php else: ?>
          <div class="table-responsive"><table class="table table-hover dash-table"><thead><tr><th>Sản phẩm</th><th>Danh mục</th><th>Tồn kho</th><th>Giá bán</th><th>Cảnh báo</th></tr></thead><tbody>
          <?php foreach($dashboardLowStockRows as $pr): ?><tr><td class="fw-bold"><?= htmlspecialchars($pr['name']??'',ENT_QUOTES,'UTF-8') ?></td><td><?= htmlspecialchars($pr['category']??'',ENT_QUOTES,'UTF-8') ?></td><td class="fw-bold <?= (int)$pr['stock']<=0?'text-danger':'text-warning' ?>"><?= (int)$pr['stock'] ?></td><td><?= number_format((float)$pr['price_new'],0,',','.') ?>đ</td><td><span class="dash-pill <?= (int)$pr['stock']<=0?'dash-danger':'dash-alert' ?>"><?= (int)$pr['stock']<=0?'Hết hàng':'Sắp hết' ?></span></td></tr><?php endforeach; ?>
          </tbody></table></div><?php endif; ?></div></div>
        <div class="col-lg-5"><div class="dash-panel"><h5>Sản phẩm theo danh mục</h5><div class="dash-muted">Số mã sản phẩm từng nhóm</div><div class="dash-chart" style="height:260px"><canvas id="dashboardCategoryChart"></canvas></div>
          <?php foreach($dashboardCategoryRows as $cat): ?><div class="dash-statline"><span><?= htmlspecialchars($cat['category'],ENT_QUOTES,'UTF-8') ?> <small class="text-secondary">(<?= number_format((int)$cat['units']) ?> đơn vị tồn)</small></span><strong><?= (int)$cat['sku'] ?> mã</strong></div><?php endforeach; ?>
        </div></div>
      </div>
      <div class="row g-3 mb-3">
        <div class="col-lg-7"><div class="dash-panel"><div class="d-flex justify-content-between align-items-center mb-3"><div><h5>Đơn hàng mới nhất</h5><div class="dash-muted">8 đơn được tạo gần đây</div></div><a href="?view=orders" class="dash-link">Xem tất cả →</a></div><div class="table-responsive"><table class="table table-hover dash-table"><thead><tr><th>Mã đơn</th><th>Khách hàng</th><th>Ngày tạo</th><th>Giá trị</th><th>Trạng thái</th></tr></thead><tbody>
          <?php if(!$dashboardRecentOrders): ?><tr><td colspan="5" class="text-center text-secondary py-4">Chưa có đơn hàng.</td></tr><?php else: foreach($dashboardRecentOrders as $ord): $st=(string)$ord['status']; $stLabel=$st; $stClass='bg-secondary-subtle text-secondary'; if(in_array($st,['pending','Chờ xử lý'],true)){$stLabel='Chờ xử lý';$stClass='bg-warning-subtle text-warning-emphasis';}elseif($st==='processing'){$stLabel='Đang xử lý';$stClass='bg-info-subtle text-info-emphasis';}elseif($st==='shipping'){$stLabel='Đang giao';$stClass='bg-primary-subtle text-primary';}elseif(in_array($st,['completed','Đã duyệt'],true)){$stLabel='Hoàn thành';$stClass='bg-success-subtle text-success';}elseif($st==='cancelled'){$stLabel='Đã hủy';$stClass='bg-danger-subtle text-danger';} ?><tr><td><a href="?view=orders&order_detail=<?= (int)$ord['id'] ?>">#<?= (int)$ord['id'] ?></a></td><td><?= htmlspecialchars($ord['fullname']??'',ENT_QUOTES,'UTF-8') ?></td><td><?= !empty($ord['created_at'])?date('d/m H:i',strtotime($ord['created_at'])):'' ?></td><td class="fw-bold"><?= number_format((float)$ord['total_amount'],0,',','.') ?>đ</td><td><span class="badge <?= $stClass ?>"><?= htmlspecialchars($stLabel,ENT_QUOTES,'UTF-8') ?></span></td></tr><?php endforeach; endif; ?>
          </tbody></table></div></div></div>
        <div class="col-lg-5"><div class="dash-panel"><div class="d-flex justify-content-between align-items-center mb-3"><div><h5>Top sản phẩm bán chạy</h5><div class="dash-muted">Theo số lượng trong 30 ngày gần nhất</div></div><a href="?view=reports" class="dash-link">Chi tiết →</a></div>
          <?php if(!$dashboardTopProducts): ?><div class="text-secondary text-center py-4">Chưa có dữ liệu chi tiết đơn hàng đã hoàn thành trong 30 ngày.</div><?php else: foreach($dashboardTopProducts as $i=>$tp): ?><div class="dash-stock-row"><div><div class="dash-stock-name"><?= ($i+1).'. '.htmlspecialchars($tp['name'],ENT_QUOTES,'UTF-8') ?></div><small class="text-secondary">Số lượng đã bán</small></div><strong class="text-primary"><?= number_format((int)$tp['quantity_sold']) ?></strong></div><?php endforeach; endif; ?>
          <div class="dash-statline mt-2"><span>Đăng ký nhận tin</span><strong><?= number_format((int)$totalNews) ?></strong></div><div class="dash-statline"><span>Đơn đang xử lý</span><strong><?= number_format($dashboardStats['processing']+$dashboardStats['shipping']) ?></strong></div>
        </div></div>
      </div>
      <div class="row g-3 mb-3">
        <div class="col-6 col-xl-3"><div class="dash-kpi"><div class="label">Tổng lượt đánh giá</div><div class="value"><?= number_format($dashboardReviewStats['total']) ?></div><div class="note">Chỉ tính đánh giá gốc của khách hàng</div><i class="fas fa-comments ico"></i></div></div>
        <div class="col-6 col-xl-3"><div class="dash-kpi"><div class="label">Điểm trung bình</div><div class="value text-warning"><?= number_format($dashboardReviewStats['avg_rating'],1) ?> / 5</div><div class="note">Trên <?= number_format($dashboardReviewStats['total']) ?> lượt đánh giá</div><i class="fas fa-star ico text-warning"></i></div></div>
        <div class="col-6 col-xl-3"><div class="dash-kpi"><div class="label">Đánh giá tích cực</div><div class="value text-success"><?= number_format($dashboardReviewStats['positive']) ?></div><div class="note">4–5 sao</div><i class="fas fa-thumbs-up ico text-success"></i></div></div>
        <div class="col-6 col-xl-3"><div class="dash-kpi"><div class="label">Đánh giá tiêu cực</div><div class="value text-danger"><?= number_format($dashboardReviewStats['negative']) ?></div><div class="note">1–2 sao, cần xem xét</div><i class="fas fa-thumbs-down ico text-danger"></i></div></div>
      </div>
      <div class="row g-3 mb-3">
        <div class="col-lg-7"><div class="dash-panel">
          <div class="d-flex justify-content-between align-items-center mb-3"><div><h5>Đánh giá sản phẩm gần đây</h5><div class="dash-muted">Phản hồi trực tiếp từ khách hàng, mới nhất trước</div></div><a href="?view=reviews" class="dash-link">Quản lý tất cả đánh giá →</a></div>
          <?php if(!$dashboardRecentReviews): ?><div class="text-center text-secondary py-4">Chưa có đánh giá sản phẩm.</div><?php else: ?>
          <div class="table-responsive"><table class="table table-hover dash-table"><thead><tr><th>Sản phẩm</th><th>Khách hàng</th><th>Đánh giá</th><th>Nội dung</th><th>Ngày</th></tr></thead><tbody>
          <?php foreach($dashboardRecentReviews as $rev): $rating=(int)($rev['rating']??0); ?><tr><td class="fw-bold"><?= htmlspecialchars($rev['product_name']??'Sản phẩm đã xóa',ENT_QUOTES,'UTF-8') ?></td><td><?= htmlspecialchars($rev['customer_name']??'',ENT_QUOTES,'UTF-8') ?></td><td><span class="text-warning"><?= str_repeat('★',max(0,min(5,$rating))) ?></span><span class="text-secondary"><?= str_repeat('☆',5-max(0,min(5,$rating))) ?></span><small class="d-block text-secondary"><?= $rating ?>/5</small></td><td style="min-width:190px;max-width:300px;white-space:normal"><?= nl2br(htmlspecialchars($rev['comment']??'',ENT_QUOTES,'UTF-8')) ?></td><td><?= !empty($rev['created_at'])?date('d/m/Y H:i',strtotime($rev['created_at'])):'' ?></td></tr><?php endforeach; ?>
          </tbody></table></div><?php endif; ?>
        </div></div>
        <div class="col-lg-5"><div class="dash-panel">
          <h5>Phản hồi chưa tốt cần chú ý</h5><div class="dash-muted mb-3">Đánh giá 1–2 sao để quản lý kiểm tra chất lượng sản phẩm/dịch vụ</div>
          <?php if(!$dashboardPoorReviews): ?><div class="text-center text-success py-4"><i class="fas fa-check-circle me-2"></i>Chưa có đánh giá 1–2 sao.</div><?php else: foreach($dashboardPoorReviews as $bad): ?><div class="dash-stock-row" style="align-items:flex-start"><div style="min-width:0"><div class="dash-stock-name"><?= htmlspecialchars($bad['product_name']??'Sản phẩm đã xóa',ENT_QUOTES,'UTF-8') ?></div><small class="text-secondary"><?= htmlspecialchars($bad['customer_name']??'',ENT_QUOTES,'UTF-8') ?> · <?= !empty($bad['created_at'])?date('d/m/Y',strtotime($bad['created_at'])):'' ?></small><div class="mt-1" style="font-size:13px;white-space:normal"><?= nl2br(htmlspecialchars($bad['comment']??'',ENT_QUOTES,'UTF-8')) ?></div></div><span class="dash-pill dash-danger"><?= (int)$bad['rating'] ?>/5 sao</span></div><?php endforeach; endif; ?>
          <div class="dash-statline mt-2"><span>Đánh giá trung lập (3 sao)</span><strong><?= number_format($dashboardReviewStats['neutral']) ?></strong></div>
        </div></div>
      </div>
    </div>
    <?php endif; ?>

    <?php if ($view === 'reports'): ?>
    <style>
      .report-page{color:#172033}
      /* ĐỒNG BỘ CỠ CHỮ TOÀN BỘ KHU VỰC BÁO CÁO & THỐNG KÊ */
      .report-page,
      .report-page * {
        font-size: 20px !important;
      }
      .report-page canvas {
        font-size: 20px !important;
      }
      .report-heading{display:flex;justify-content:space-between;align-items:flex-start;gap:16px;flex-wrap:wrap;margin-bottom:20px}
      .report-heading p{color:#718096;margin:5px 0 0}
      .report-filter,.report-panel,.report-kpi{background:#fff;border:1px solid #e7ecf3;border-radius:14px;box-shadow:0 4px 18px rgba(15,35,70,.045)}
      .report-filter{padding:18px;margin-bottom:20px}
      .report-kpi{padding:18px;height:100%;position:relative;overflow:hidden}
      .report-kpi .kpi-label{font-size:11px;font-weight:750;letter-spacing:.5px;color:#718096;text-transform:uppercase}
      .report-kpi .kpi-value{font-size:clamp(20px,2vw,27px);font-weight:800;color:#172033;margin:9px 0 5px;line-height:1.25}
      .report-kpi .kpi-note{font-size:11px;color:#8994a5}
      .report-kpi .kpi-icon{position:absolute;right:16px;top:16px;width:38px;height:38px;border-radius:11px;display:grid;place-items:center;font-size:16px}
      .report-panel{padding:20px;margin-bottom:20px}
      .report-panel h5{font-weight:750;margin:0;font-size:16px}
      .report-subtitle{font-size:12px;color:#8994a5;margin-top:5px}
      .report-chart-wrap{height:320px;position:relative;margin-top:16px}
      .report-table th{font-size:11px;text-transform:uppercase;letter-spacing:.35px;color:#718096;background:#f7f9fc;white-space:nowrap}
      .report-table td{vertical-align:middle;font-size:13px}
      .report-pill{display:inline-block;padding:5px 9px;border-radius:20px;font-size:11px;font-weight:700;white-space:nowrap}
      .report-stat-line{display:flex;justify-content:space-between;gap:10px;padding:10px 0;border-bottom:1px solid #eef1f5;font-size:13px}
      .report-stat-line:last-child{border-bottom:0}
      /* Customer insight section: prevent KPI cards from stretching into empty blocks */
      .report-customer-row{align-items:stretch}
      .report-customer-stack{display:flex;flex-direction:column;gap:14px;height:100%}
      .report-customer-kpi{height:auto!important;min-height:0;flex:1;padding:17px 18px;border-radius:14px}
      .report-customer-kpi .kpi-value{font-size:29px;margin:7px 0 3px}
      .customer-card-footer{display:flex;align-items:center;justify-content:space-between;margin-top:14px;padding-top:10px;border-top:1px solid #edf1f6;color:#8491a3;font-size:11px}
      .customer-card-tag{font-size:10px;font-weight:800;letter-spacing:.7px;padding:4px 8px;border-radius:20px;background:#f2f6fb;color:#63748b}
      .report-customer-new{background:linear-gradient(135deg,#fff 0%,#f8fffc 100%)}
      .report-customer-return{background:linear-gradient(135deg,#fff 0%,#fbf9ff 100%)}
      .report-top-customers{padding:18px 20px}
      .report-top-badge{font-size:10px;font-weight:800;letter-spacing:.5px;color:#a36a12;background:#fff5df;border:1px solid #f6e6bd;border-radius:20px;padding:6px 10px}
      .report-customer-rank{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:11px 0;border-bottom:1px solid #eef1f5}
      .report-customer-rank:last-child{border-bottom:0}
      .customer-rank-left{display:flex;align-items:center;gap:10px;min-width:0}
      .customer-rank-number{width:23px;height:23px;flex:0 0 23px;border-radius:8px;display:grid;place-items:center;background:#f1f4f8;color:#64748b;font-size:11px;font-weight:800}
      .customer-rank-number.rank-1{background:#fff1cb;color:#b77908}
      .customer-rank-number.rank-2{background:#edf1f6;color:#65758b}
      .customer-rank-number.rank-3{background:#f8e9dc;color:#a75b2a}
      .customer-rank-avatar{width:34px;height:34px;flex:0 0 34px;border-radius:11px;display:grid;place-items:center;background:#edf4ff;color:#3476cf;font-weight:800}
      .customer-rank-info{display:flex;flex-direction:column;min-width:0}
      .customer-rank-info strong{font-size:12px;color:#25344a;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
      .customer-rank-info small{font-size:10px;color:#8995a5;margin-top:3px}
      .customer-rank-total{font-size:12px;color:#1769d2;white-space:nowrap}
      .report-empty-state{display:flex;align-items:center;justify-content:center;gap:10px;min-height:125px;color:#8b98a9;font-size:13px}
      .report-empty-state i{font-size:22px;opacity:.55}
      /* Tăng khả năng đọc cho khu vực phân tích sản phẩm và thanh toán */
      .report-detail-panel{padding:23px}
      .report-detail-panel h5{font-size:19px;line-height:1.35;font-weight:800;color:#172b4d}
      .report-detail-panel .report-subtitle{font-size:13px;line-height:1.5;margin-top:7px}
      .report-detail-panel .report-table th{font-size:12px;letter-spacing:.45px;padding:12px 10px}
      .report-detail-panel .report-table td{font-size:14px;padding:11px 10px;line-height:1.5}
      .report-products-panel .report-table td:nth-child(2){min-width:260px;font-weight:600}
      .report-products-panel .report-table td:nth-child(1){font-size:14px;font-weight:700;color:#52627a}
      .report-payment-panel .report-chart-wrap{height:245px!important;margin-top:20px}
      .report-payment-panel .report-table td:first-child{font-weight:600}
      .report-payment-panel .report-table td:nth-child(2),
      .report-payment-panel .report-table td:nth-child(3){font-variant-numeric:tabular-nums}
      @media(max-width:768px){
        .report-detail-panel{padding:16px}
        .report-detail-panel h5{font-size:17px}
        .report-detail-panel .report-table th{font-size:11px}
        .report-detail-panel .report-table td{font-size:13px;padding:9px 8px}
        .report-payment-panel .report-chart-wrap{height:220px!important}
      }
      .report-section-title{font-size:16px;font-weight:750}
      .report-growth{font-size:11px;font-weight:700}
      .report-note{border:1px solid #f2dfb5;background:#fffaf0;color:#806020;border-radius:10px;padding:11px 13px;font-size:12px}
      .report-pagination .page-link{color:#315f9f}
      @media(max-width:768px){
        .report-panel{padding:14px}
        .report-chart-wrap{height:260px}
        .report-customer-stack{gap:10px}
        .report-customer-kpi{padding:14px}
        .report-top-customers{padding:15px}
        .customer-rank-total{font-size:11px}
      }
      @media print{
        .sidebar,.report-filter,.report-actions,.main>div:first-child,.pagination,.btn{display:none!important}
        .main{margin:0!important;padding:0!important;width:100%!important}
        .report-panel,.report-kpi{box-shadow:none;break-inside:avoid}
        body{background:#fff!important}
        .report-page{padding:0!important}
      }
    </style>

    <div class="report-page">
      <div class="report-heading">
        <div>
          <h3 class="fw-bold mb-0">Báo cáo &amp; Thống kê</h3>
          <p>Theo dõi doanh thu, đơn hàng, sản phẩm và khách hàng theo kỳ báo cáo</p>
        </div>
        <div class="d-flex gap-2 report-actions">
          <a class="btn btn-outline-success" href="?view=reports&amp;period=<?= urlencode($reportPeriod) ?>&amp;month=<?= urlencode($selectedMonth) ?>&amp;year=<?= (int)$selectedYear ?>&amp;quarter=<?= (int)($_GET['quarter'] ?? 1) ?>&amp;start_date=<?= urlencode($reportStart) ?>&amp;end_date=<?= urlencode($reportEnd) ?>&amp;export_report=excel">
            <i class="fas fa-file-excel me-2"></i>Xuất Excel
          </a>
          <button type="button" class="btn btn-outline-danger" onclick="window.print()">
            <i class="fas fa-file-pdf me-2"></i>In / Lưu PDF
          </button>
        </div>
      </div>

      <form method="GET" class="report-filter report-actions">
        <input type="hidden" name="view" value="reports">
        <div class="row g-3 align-items-end">
          <div class="col-xl-2 col-md-4">
            <label class="form-label fw-semibold small">Kỳ báo cáo</label>
            <select name="period" id="report-period" class="form-select" onchange="toggleReportFields()">
              <option value="today" <?= $reportPeriod==='today'?'selected':'' ?>>Hôm nay</option>
              <option value="week" <?= $reportPeriod==='week'?'selected':'' ?>>7 ngày gần nhất</option>
              <option value="month" <?= $reportPeriod==='month'?'selected':'' ?>>Theo tháng</option>
              <option value="quarter" <?= $reportPeriod==='quarter'?'selected':'' ?>>Theo quý</option>
              <option value="year" <?= $reportPeriod==='year'?'selected':'' ?>>Theo năm</option>
              <option value="custom" <?= $reportPeriod==='custom'?'selected':'' ?>>Tùy chọn ngày</option>
            </select>
          </div>
          <div class="col-xl-2 col-md-4" id="report-month-field" style="<?= $reportPeriod==='month'?'':'display:none' ?>">
            <label class="form-label fw-semibold small">Tháng</label>
            <input type="month" name="month" class="form-control" value="<?= htmlspecialchars($selectedMonth) ?>">
          </div>
          <div class="col-xl-2 col-md-4" id="report-quarter-field" style="<?= $reportPeriod==='quarter'?'':'display:none' ?>">
            <label class="form-label fw-semibold small">Quý</label>
            <select name="quarter" class="form-select">
              <?php for($q=1;$q<=4;$q++): ?>
              <option value="<?= $q ?>" <?= (int)($_GET['quarter'] ?? ceil(date('n')/3))===$q?'selected':'' ?>>Quý <?= $q ?></option>
              <?php endfor; ?>
            </select>
          </div>
          <div class="col-xl-2 col-md-4" id="report-year-field" style="<?= in_array($reportPeriod,['year','quarter'],true)?'':'display:none' ?>">
            <label class="form-label fw-semibold small">Năm</label>
            <select name="year" class="form-select">
              <?php for($y=(int)date('Y');$y>=(int)date('Y')-5;$y--): ?>
              <option value="<?= $y ?>" <?= $selectedYear===$y?'selected':'' ?>><?= $y ?></option>
              <?php endfor; ?>
            </select>
          </div>
          <div class="col-xl-2 col-md-4" id="report-start-field" style="<?= $reportPeriod==='custom'?'':'display:none' ?>">
            <label class="form-label fw-semibold small">Từ ngày</label>
            <input type="date" name="start_date" class="form-control" value="<?= htmlspecialchars($_GET['start_date'] ?? $reportStart) ?>">
          </div>
          <div class="col-xl-2 col-md-4" id="report-end-field" style="<?= $reportPeriod==='custom'?'':'display:none' ?>">
            <label class="form-label fw-semibold small">Đến ngày</label>
            <input type="date" name="end_date" class="form-control" value="<?= htmlspecialchars($_GET['end_date'] ?? $reportEnd) ?>">
          </div>
          <div class="col-xl-2 col-md-4">
            <button class="btn btn-primary w-100"><i class="fas fa-filter me-2"></i>Áp dụng</button>
          </div>
        </div>
        <div class="small text-muted mt-3"><i class="far fa-calendar-alt me-1"></i>
          Kỳ báo cáo: <strong><?= date('d/m/Y',strtotime($reportStart)) ?></strong> – <strong><?= date('d/m/Y',strtotime($reportEnd)) ?></strong>
         
        </div>
      </form>

      <div class="row g-3 mb-4">
        <div class="col-xl-3 col-md-6">
          <div class="report-kpi">
            <span class="kpi-icon" style="background:#eaf2ff;color:#2875df"><i class="fas fa-coins"></i></span>
            <div class="kpi-label">Doanh thu ghi nhận</div>
            <div class="kpi-value"><?= number_format($reportRevenue,0,',','.') ?>đ</div>
            <div class="kpi-note">Đơn hoàn thành / trạng thái cũ đã duyệt</div>
            <div class="report-growth mt-2 <?= $revenueGrowth===null?'text-muted':($revenueGrowth>=0?'text-success':'text-danger') ?>">
              <?= $revenueGrowth===null?'Chưa có dữ liệu kỳ trước':(($revenueGrowth>=0?'↑ ':'↓ ').number_format(abs($revenueGrowth),1).'% so với kỳ trước') ?>
            </div>
          </div>
        </div>
        <div class="col-xl-3 col-md-6">
          <div class="report-kpi">
            <span class="kpi-icon" style="background:#e8f7ef;color:#15945b"><i class="fas fa-receipt"></i></span>
            <div class="kpi-label">Tổng đơn hàng</div>
            <div class="kpi-value"><?= number_format($reportOrders) ?></div>
            <div class="kpi-note">Tất cả trạng thái trong kỳ</div>
            <div class="report-growth mt-2 <?= $orderGrowth===null?'text-muted':($orderGrowth>=0?'text-success':'text-danger') ?>">
              <?= $orderGrowth===null?'Chưa có dữ liệu kỳ trước':(($orderGrowth>=0?'↑ ':'↓ ').number_format(abs($orderGrowth),1).'% so với kỳ trước') ?>
            </div>
          </div>
        </div>
        <div class="col-xl-3 col-md-6">
          <div class="report-kpi">
            <span class="kpi-icon" style="background:#fff4e5;color:#d58a18"><i class="fas fa-chart-line"></i></span>
            <div class="kpi-label">Giá trị đơn hoàn thành TB</div>
            <div class="kpi-value"><?= number_format($reportAverage,0,',','.') ?>đ</div>
            <div class="kpi-note">Doanh thu / số đơn hoàn thành</div>
          </div>
        </div>
        <div class="col-xl-3 col-md-6">
          <div class="report-kpi">
            <span class="kpi-icon" style="background:#f2ecff;color:#805ad5"><i class="fas fa-user-check"></i></span>
            <div class="kpi-label">Đơn hoàn thành</div>
            <div class="kpi-value"><?= number_format($reportCompleted) ?></div>
            <div class="kpi-note">Tỷ lệ hoàn thành: <?= $reportOrders>0?number_format($reportCompleted/$reportOrders*100,1):'0.0' ?>%</div>
          </div>
        </div>
      </div>

      <div class="row g-3 mb-4">
        <div class="col-xl-8">
          <div class="report-panel h-100">
            <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
              <div><h5>Xu hướng doanh thu và đơn hàng</h5><div class="report-subtitle">Doanh thu chỉ tính đơn hoàn thành; số đơn gồm mọi trạng thái</div></div>
              <span class="badge bg-light text-dark"><?= $reportPeriod==='year'?'Theo tháng':'Theo ngày' ?></span>
            </div>
            <div class="report-chart-wrap"><canvas id="reportRevenueChart"></canvas></div>
          </div>
        </div>
        <div class="col-xl-4">
          <div class="report-panel h-100">
            <h5>Cơ cấu trạng thái đơn hàng</h5>
            <div class="report-subtitle">Phân loại toàn bộ đơn phát sinh trong kỳ</div>
            <div class="report-chart-wrap" style="height:245px"><canvas id="reportStatusChart"></canvas></div>
            <div class="report-stat-line"><span>Hoàn thành</span><strong><?= $reportCompleted ?></strong></div>
            <div class="report-stat-line"><span>Chờ xử lý</span><strong><?= $reportPending ?></strong></div>
            <div class="report-stat-line"><span>Đang xử lý</span><strong><?= $reportProcessing ?></strong></div>
            <div class="report-stat-line"><span>Đang giao</span><strong><?= $reportShipping ?></strong></div>
            <div class="report-stat-line"><span>Đã hủy</span><strong><?= $reportCancelled ?></strong></div>
            <?php if($reportOtherStatus>0): ?><div class="report-stat-line"><span>Trạng thái khác</span><strong><?= $reportOtherStatus ?></strong></div><?php endif; ?>
          </div>
        </div>
      </div>

      <div class="row g-3 mb-4">
        <div class="col-xl-7">
          <div class="report-panel h-100 report-detail-panel report-products-panel">
            <h5>Top 10 sản phẩm bán chạy</h5>
            <div class="table-responsive mt-3">
              <table class="table table-hover report-table mb-0">
                <thead><tr><th>#</th><th>Sản phẩm</th><th class="text-end">SL bán</th><th class="text-end">Doanh thu</th></tr></thead>
                <tbody>
                <?php if(!$topProducts): ?><tr><td colspan="4" class="text-center text-muted py-4">Chưa có dữ liệu chi tiết sản phẩm trong kỳ.</td></tr>
                <?php else: foreach($topProducts as $i=>$product): ?>
                  <tr><td><?= $i+1 ?></td><td class="fw-semibold"><?= htmlspecialchars($product['name']) ?></td><td class="text-end"><?= number_format((int)$product['quantity_sold']) ?></td><td class="text-end fw-bold text-primary"><?= number_format((float)$product['product_revenue'],0,',','.') ?>đ</td></tr>
                <?php endforeach; endif; ?>
                </tbody>
              </table>
            </div>
          </div>
        </div>
        <div class="col-xl-5">
          <div class="report-panel h-100 report-detail-panel report-payment-panel">
            <h5>Phương thức thanh toán</h5>
            <div class="report-subtitle">Số đơn và doanh thu theo phương thức thanh toán</div>
            <div class="report-chart-wrap" style="height:220px"><canvas id="reportPaymentChart"></canvas></div>
            <div class="table-responsive mt-2">
              <table class="table table-sm report-table mb-0">
                <thead><tr><th>Phương thức</th><th class="text-end">Đơn</th><th class="text-end">Doanh thu</th></tr></thead>
                <tbody>
                <?php if(!$paymentStats): ?><tr><td colspan="3" class="text-center text-muted">Chưa có dữ liệu</td></tr>
                <?php else: foreach($paymentStats as $pay): ?>
                  <tr><td><?= htmlspecialchars($pay['payment_method'] ?: 'Khác') ?></td><td class="text-end"><?= (int)$pay['order_count'] ?></td><td class="text-end"><?= number_format((float)$pay['revenue'],0,',','.') ?>đ</td></tr>
                <?php endforeach; endif; ?>
                </tbody>
              </table>
            </div>
          </div>
        </div>
      </div>

      <div class="row g-3 mb-4 report-customer-row">
        <div class="col-xl-4 col-lg-5">
          <div class="report-customer-stack">
            <div class="report-kpi report-customer-kpi report-customer-new">
              <div class="d-flex align-items-start justify-content-between">
                <div>
                  <div class="kpi-label">Khách hàng mới</div>
                  <div class="kpi-value"><?= number_format($reportNewCustomers) ?></div>
                  <div class="kpi-note">Đăng ký trong kỳ báo cáo</div>
                </div>
                <span class="kpi-icon" style="position:static;background:#eaf8f5;color:#159b83"><i class="fas fa-user-plus"></i></span>
              </div>
              <div class="customer-card-footer">
                <span><i class="fas fa-user-plus me-1"></i> Tệp khách mới</span>
                <span class="customer-card-tag">NEW</span>
              </div>
            </div>

            <div class="report-kpi report-customer-kpi report-customer-return">
              <div class="d-flex align-items-start justify-content-between">
                <div>
                  <div class="kpi-label">Khách hàng quay lại</div>
                  <div class="kpi-value"><?= number_format($reportReturningCustomers) ?></div>
                  <div class="kpi-note">Có từ 2 đơn hoàn thành trong kỳ</div>
                </div>
                <span class="kpi-icon" style="position:static;background:#f1edff;color:#805ad5"><i class="fas fa-users"></i></span>
              </div>
              <div class="customer-card-footer">
                <span><i class="fas fa-repeat me-1"></i> Khách mua lặp lại</span>
                <span class="customer-card-tag">LOYAL</span>
              </div>
            </div>
          </div>
        </div>

        <div class="col-xl-8 col-lg-7">
          <div class="report-panel report-top-customers h-100 mb-0">
            <div class="d-flex justify-content-between align-items-start gap-2 flex-wrap mb-2">
              <div>
                <h5>Top khách hàng theo chi tiêu</h5>
                <div class="report-subtitle">Xếp hạng theo tổng giá trị đơn hoàn thành trong kỳ</div>
              </div>
              <span class="report-top-badge"><i class="fas fa-crown me-1"></i> TOP 5</span>
            </div>
            <?php if(!$topCustomers): ?>
              <div class="report-empty-state"><i class="fas fa-user-friends"></i><span>Chưa có dữ liệu khách hàng trong kỳ này.</span></div>
            <?php else: foreach(array_slice($topCustomers,0,5) as $i=>$customer): ?>
              <div class="report-customer-rank">
                <div class="customer-rank-left">
                  <span class="customer-rank-number rank-<?= $i+1 ?>"><?= $i+1 ?></span>
                  <span class="customer-rank-avatar"><?= strtoupper(substr(trim($customer['fullname'] ?: 'K'),0,1)) ?></span>
                  <span class="customer-rank-info">
                    <strong><?= htmlspecialchars($customer['fullname'] ?: 'Khách hàng') ?></strong>
                    <small><?= htmlspecialchars($customer['phone']) ?> <span class="mx-1">·</span> <?= (int)$customer['order_count'] ?> đơn</small>
                  </span>
                </div>
                <strong class="customer-rank-total"><?= number_format((float)$customer['total_spent'],0,',','.') ?>đ</strong>
              </div>
            <?php endforeach; endif; ?>
          </div>
        </div>
      </div>

      <div class="report-panel">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
          <div><h5>Chi tiết đơn hàng</h5><div class="report-subtitle">Có <?= number_format($reportOrderTotal) ?> đơn trong kỳ · Hiển thị <?= $reportPerPage ?> đơn mỗi trang</div></div>
          <span class="badge bg-primary-subtle text-primary">Trang <?= $reportPage ?>/<?= $reportTotalPages ?></span>
        </div>
        <div class="table-responsive">
          <table class="table table-hover report-table mb-0">
            <thead><tr><th>Mã đơn</th><th>Khách hàng</th><th>Số điện thoại</th><th>Ngày đặt</th><th>Thanh toán</th><th>Trạng thái</th><th class="text-end">Tổng tiền</th></tr></thead>
            <tbody>
            <?php if(!$reportOrderRows): ?><tr><td colspan="7" class="text-center text-muted py-4">Không có đơn hàng trong kỳ đã chọn.</td></tr>
            <?php else: foreach($reportOrderRows as $ro):
              $statusText = $ro['status']; $statusClass = 'bg-secondary-subtle text-secondary';
              if(in_array($statusText,['completed','Đã duyệt'],true)){ $statusText='Hoàn thành'; $statusClass='bg-success-subtle text-success'; }
              elseif(in_array($statusText,['pending','Chờ xử lý'],true)){ $statusText='Chờ xử lý'; $statusClass='bg-warning-subtle text-warning'; }
              elseif($statusText==='processing'){ $statusText='Đang xử lý'; $statusClass='bg-info-subtle text-info'; }
              elseif($statusText==='shipping'){ $statusText='Đang giao'; $statusClass='bg-primary-subtle text-primary'; }
              elseif($statusText==='cancelled'){ $statusText='Đã hủy'; $statusClass='bg-danger-subtle text-danger'; }
            ?>
              <tr>
                <td class="fw-bold">#<?= (int)$ro['id'] ?></td>
                <td><?= htmlspecialchars($ro['fullname']) ?></td>
                <td><?= htmlspecialchars($ro['phone']) ?></td>
                <td><?= date('d/m/Y H:i',strtotime($ro['created_at'])) ?></td>
                <td><?= htmlspecialchars($ro['payment_method']) ?></td>
                <td><span class="report-pill <?= $statusClass ?>"><?= htmlspecialchars($statusText) ?></span></td>
                <td class="text-end fw-bold"><?= number_format((float)$ro['total_amount'],0,',','.') ?>đ</td>
              </tr>
            <?php endforeach; endif; ?>
            </tbody>
          </table>
        </div>
        <?php if($reportTotalPages>1): ?>
        <nav class="mt-3 report-actions"><ul class="pagination pagination-sm justify-content-end report-pagination mb-0">
          <?php for($pg=1;$pg<=$reportTotalPages;$pg++): if($pg===1 || $pg===$reportTotalPages || abs($pg-$reportPage)<=2): ?>
          <li class="page-item <?= $pg===$reportPage?'active':'' ?>"><a class="page-link" href="?view=reports&amp;period=<?= urlencode($reportPeriod) ?>&amp;month=<?= urlencode($selectedMonth) ?>&amp;year=<?= $selectedYear ?>&amp;quarter=<?= (int)($_GET['quarter'] ?? 1) ?>&amp;start_date=<?= urlencode($reportStart) ?>&amp;end_date=<?= urlencode($reportEnd) ?>&amp;report_page=<?= $pg ?>"><?= $pg ?></a></li>
          <?php elseif(abs($pg-$reportPage)===3): ?><li class="page-item disabled"><span class="page-link">…</span></li><?php endif; endfor; ?>
        </ul></nav>
        <?php endif; ?>
      </div>

      
    </div>

    <script>
    function toggleReportFields(){
      const p=document.getElementById('report-period').value;
      document.getElementById('report-month-field').style.display=p==='month'?'':'none';
      document.getElementById('report-quarter-field').style.display=p==='quarter'?'':'none';
      document.getElementById('report-year-field').style.display=(p==='year'||p==='quarter')?'':'none';
      ['report-start-field','report-end-field'].forEach(id=>{
        document.getElementById(id).style.display=p==='custom'?'':'none';
      });
    }
    document.addEventListener('DOMContentLoaded',function(){
      const labels=<?= json_encode($reportLabels,JSON_UNESCAPED_UNICODE) ?>;
      const revenues=<?= json_encode($reportRevenueData) ?>;
      const orderCounts=<?= json_encode($reportOrderData) ?>;
      const paymentLabels=<?= json_encode(array_map(function($x){return $x['payment_method'] ?: 'Khác';},$paymentStats),JSON_UNESCAPED_UNICODE) ?>;
      const paymentOrders=<?= json_encode(array_map(function($x){return (int)$x['order_count'];},$paymentStats)) ?>;
      if(window.Chart){
        // Đồng bộ chữ trong biểu đồ với cỡ chữ 20px của toàn bộ báo cáo.
        Chart.defaults.font.size = 20;
        const revenueCanvas=document.getElementById('reportRevenueChart');
        if(revenueCanvas){
          new Chart(revenueCanvas,{
            data:{labels:labels,datasets:[
              {type:'bar',label:'Doanh thu (VNĐ)',data:revenues,backgroundColor:'rgba(47,116,224,.18)',borderColor:'#2f74e0',borderWidth:1.5,borderRadius:5,yAxisID:'y'},
              {type:'line',label:'Số đơn',data:orderCounts,borderColor:'#16a36a',backgroundColor:'#16a36a',tension:.3,pointRadius:2.5,borderWidth:2,yAxisID:'y1'}
            ]},
            options:{responsive:true,maintainAspectRatio:false,interaction:{mode:'index',intersect:false},
              plugins:{legend:{position:'bottom'}},
              scales:{y:{beginAtZero:true,position:'left',ticks:{callback:v=>new Intl.NumberFormat('vi-VN',{notation:'compact'}).format(v)}},
                y1:{beginAtZero:true,position:'right',grid:{drawOnChartArea:false},ticks:{precision:0}}}}
          });
        }
        const statusCanvas=document.getElementById('reportStatusChart');
        if(statusCanvas){
          new Chart(statusCanvas,{type:'doughnut',
            data:{labels:['Hoàn thành','Chờ xử lý','Đang xử lý','Đang giao','Đã hủy','Khác'],
              datasets:[{data:[<?= $reportCompleted ?>,<?= $reportPending ?>,<?= $reportProcessing ?>,<?= $reportShipping ?>,<?= $reportCancelled ?>,<?= $reportOtherStatus ?>],
                backgroundColor:['#16a36a','#f4b740','#42a5f5','#647eea','#e05252','#9aa6b2'],borderWidth:0}]},
            options:{responsive:true,maintainAspectRatio:false,cutout:'65%',plugins:{legend:{position:'bottom'}}}
          });
        }
        const paymentCanvas=document.getElementById('reportPaymentChart');
        if(paymentCanvas){
          new Chart(paymentCanvas,{type:'bar',
            data:{labels:paymentLabels,datasets:[{label:'Số đơn',data:paymentOrders,backgroundColor:'rgba(105,85,190,.72)',borderRadius:5}]},
            options:{responsive:true,maintainAspectRatio:false,indexAxis:'y',plugins:{legend:{display:false}},scales:{x:{beginAtZero:true,ticks:{precision:0}}}}
          });
        }
      }
    });
    </script>
    <?php endif; ?>

    <?php if($view=='orders'): ?>
        <?php if (($_GET['status'] ?? '') === 'updated'): ?>
            <div class="alert alert-success">Cập nhật trạng thái đơn hàng thành công!</div>
        <?php elseif (($_GET['status'] ?? '') === 'invalid_transition'): ?>
            <div class="alert alert-warning">Không thể chuyển đơn hàng sang trạng thái này!</div>
        <?php elseif (($_GET['status'] ?? '') === 'not_found'): ?>
            <div class="alert alert-danger">Không tìm thấy đơn hàng!</div>
        <?php endif; ?>

        <div class="table-box">

        <?php if($orderDetail): ?>

<div class="card mb-4 shadow">
<div class="card-header bg-primary text-white fw-bold d-flex justify-content-between align-items-center">

<span>Chi tiết đơn hàng #<?= (int)$orderDetail['id'] ?></span>

<div class="d-flex gap-2">
<a href="?print_invoice=<?= (int)$orderDetail['id'] ?>" target="_blank" rel="noopener" class="btn btn-sm btn-light">
<i class="fas fa-file-invoice me-1"></i> Xuất hóa đơn
</a>
<a href="?view=orders" class="btn btn-sm btn-light">
<i class="fas fa-times"></i> Đóng
</a>
</div>

</div>

<div class="card-body">

<p><b>Khách hàng:</b> <?= $orderDetail['fullname'] ?></p>

<p><b>SĐT:</b> <?= $orderDetail['phone'] ?></p>

<p><b>Địa chỉ:</b> <?= $orderDetail['address'] ?></p>

<p><b>Sản phẩm:</b></p>

<div class="bg-light p-3 rounded">
<?= nl2br($orderDetail['products']) ?>
</div>

<p class="mt-3">
<b>Tổng tiền:</b>
<span class="text-danger fw-bold">
<?= number_format($orderDetail['total_amount']) ?>đ
</span>
</p>

<p>
<b>Phương thức:</b>
<?= $orderDetail['payment_method'] ?>
</p>

<p>
<b>Ngày tạo:</b>
<?= date('d/m/Y H:i',strtotime($orderDetail['created_at'])) ?>
</p>

</div>
</div>

<?php endif; ?>
            <div class="table-responsive">
                <table class="table table-hover align-middle" id="main-table">
                    <thead class="table-light">
                        <tr><th>Mã đơn</th><th>Khách hàng</th><th>SĐT</th><th>Thanh toán</th><th>Trạng thái</th><th class="text-end">Thao tác</th></tr>
                    </thead>
                    <tbody>
                        <?php $orders = $conn->query("SELECT * FROM orders ORDER BY id DESC");
                        while($o = $orders->fetch_assoc()): ?>
                        <tr>
                            <td class="fw-bold">#<?= $o['id'] ?></td>
                            <td>
<a href="?view=orders&order_detail=<?= $o['id'] ?>" 
class="fw-bold text-primary text-decoration-none">
<?= $o['fullname'] ?>
</a>
</td>
                            <td><?= $o['phone'] ?></td>
                            <td class="text-primary fw-bold"><?= number_format($o['total_amount']) ?>đ</td>
                            <?php
$orderStatus = $o['status'];
if ($orderStatus === 'Đã duyệt') $orderStatus = 'processing';
if ($orderStatus === 'Chờ xử lý') $orderStatus = 'pending';
$statusLabels = [
    'pending' => ['Chờ xác nhận', 'bg-warning text-dark'],
    'processing' => ['Đang chuẩn bị', 'bg-info text-dark'],
    'shipping' => ['Đang giao hàng', 'bg-primary'],
    'completed' => ['Hoàn thành', 'bg-success'],
    'cancelled' => ['Đã hủy', 'bg-danger']
];
$statusInfo = $statusLabels[$orderStatus] ?? [$o['status'], 'bg-secondary'];
?>
<td><span class="badge <?= $statusInfo[1] ?>"><?= htmlspecialchars($statusInfo[0]) ?></span></td>
<td class="text-end">
    <div class="d-flex justify-content-end flex-wrap gap-1">
        <?php
        $nextActions = [
            'pending' => ['processing' => 'Xác nhận đơn', 'cancelled' => 'Hủy đơn'],
            'processing' => ['shipping' => 'Bắt đầu giao', 'cancelled' => 'Hủy đơn'],
            'shipping' => ['completed' => 'Hoàn thành']
        ];
        foreach (($nextActions[$orderStatus] ?? []) as $nextStatus => $buttonLabel):
        ?>
            <form method="post" class="d-inline" data-confirm="Bạn chắc chắn muốn <?= htmlspecialchars($buttonLabel, ENT_QUOTES, 'UTF-8') ?>?">
                <input type="hidden" name="order_id" value="<?= (int)$o['id'] ?>">
                <input type="hidden" name="new_status" value="<?= htmlspecialchars($nextStatus) ?>">
                <button type="submit" name="update_order_status" value="1" class="btn btn-sm <?= $nextStatus === 'cancelled' ? 'btn-outline-danger' : 'btn-outline-success' ?>"><?= htmlspecialchars($buttonLabel) ?></button>
            </form>
        <?php endforeach; ?>
        <a href="?print_invoice=<?= (int)$o['id'] ?>" target="_blank" rel="noopener"
           class="btn btn-sm btn-outline-primary" title="Xuất hóa đơn cho đơn hàng này">
            <i class="fas fa-file-invoice"></i> Hóa đơn
        </a>
        <a href="?view=orders&delete_order=<?= (int)$o['id'] ?>" class="btn btn-sm btn-outline-danger" data-confirm="Xóa hẳn đơn hàng này?"><i class="fas fa-trash"></i></a>
    </div>
</td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

   <?php if($view=='products'): ?>
    <div class="mb-3 text-end">

<a href="themsp.php" class="btn btn-success btn-round shadow-sm">
<i class="fas fa-plus me-2"></i> Thêm sản phẩm
</a>

</div>
           <div class="col-md-12">
                <div class="table-box">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle" id="main-table">
                            <thead><tr><th>Ảnh</th><th>Tên sản phẩm</th><th>Giá</th><th>Kho</th><th>Thao tác</th></tr></thead>
                            <tbody>
                                <?php $prods = $conn->query("SELECT * FROM products ORDER BY id DESC");
                                while($p = $prods->fetch_assoc()): ?>
                                <tr>
<td>
<img 
src="images/<?= !empty($p['image']) ? htmlspecialchars($p['image']) : 'no-image.png' ?>" 
width="45" 
height="45" 
style="object-fit:cover;border-radius:8px;">
</td>                                    <td class="fw-bold"><?= $p['name'] ?></td>
                                    <td><?= number_format($p['price_new']) ?>đ</td>
                                    <td><?= $p['stock'] ?></td>
                                    <td>
<td>

<a href="themsp.php?action=edit&id=<?= $p['id'] ?>" 
class="btn btn-sm btn-outline-primary border-0">
<i class="fas fa-edit"></i>
</a>

<a href="?view=products&delete_product=<?= $p['id'] ?>"
class="btn btn-sm btn-outline-danger border-0"
data-confirm="Xóa sản phẩm này?">
<i class="fas fa-trash"></i>
</a>

</td>
                                </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>
    <?php if($view=='consult'): ?>
<?php if(isset($_GET['msg']) && $_GET['msg']=='approved'): ?>

<div class="alert alert-success">
Đã đánh dấu khách đã liên hệ
</div>

<?php endif; ?>

<?php if(isset($_GET['msg']) && $_GET['msg']=='cancelled'): ?>

<div class="alert alert-warning">
Đã hủy trạng thái liên hệ
</div>

<?php endif; ?>

<div class="table-box">

<h5 class="fw-bold mb-4">Danh sách khách cần tư vấn</h5>

<table class="table table-hover align-middle">

<thead class="table-light">
<tr>
<th>ID</th>
<th>Số điện thoại</th>
<th>Ngày gửi</th>
<th>Trạng thái</th>
<th>Thao tác</th>
</tr>
</thead>

<tbody>

<?php
$list = $conn->query("SELECT * FROM consult_requests ORDER BY id ASC");

while($c = $list->fetch_assoc()):
?>

<tr>

<td><?= $c['id'] ?></td>

<td class="fw-bold text-primary">
<?= $c['phone'] ?>
</td>

<td>
<?= date('d/m/Y H:i',strtotime($c['created_at'])) ?>
</td>
<td>

<?php
$status = $c['status'];

if($status == "Đã liên hệ"){
$badge = "bg-success";
}else{
$badge = "bg-warning";
$status = "Chưa liên hệ";
}
?>

<span class="badge <?= $badge ?>">
<?= $status ?>
</span>

</td>
<td>

<!-- GỌI KHÁCH -->
<a href="tel:<?= $c['phone'] ?>"
class="btn btn-sm btn-primary">
<i class="fas fa-phone"></i>
</a>

<!-- CHAT ZALO -->
<a href="https://zalo.me/<?= $c['phone'] ?>"
target="_blank"
class="btn btn-sm btn-info">
<i class="fas fa-comment"></i>
</a>

<?php if($c['status'] != 'Đã liên hệ'): ?>

<a href="?view=consult&approve_consult=<?= $c['id'] ?>"
class="btn btn-sm btn-success">
Duyệt
</a>

<?php else: ?>

<a href="?view=consult&cancel_consult=<?= $c['id'] ?>"
class="btn btn-sm btn-warning">
Hủy
</a>

<?php endif; ?>

<a href="?view=consult&delete_consult=<?= $c['id'] ?>"
class="btn btn-sm btn-danger"
data-confirm="Xóa yêu cầu này?">
<i class="fas fa-trash"></i>
</a>

</td>

</tr>

<?php endwhile; ?>

</tbody>

</table>

</div>

<?php endif; ?>

    <?php if($view=='customers'): ?>
        
<div class="table-box">
    <h5 class="fw-bold mb-4">Khách hàng chi tiêu nhiều nhất</h5>

    <table class="table table-hover align-middle">
        <thead class="table-light">
            <tr>
<th>Rank</th>
<th>Họ và tên</th>
<th>Số điện thoại</th>
<th>Số đơn</th>
<th>Tổng chi tiêu</th>
<th>Xóa</th>
</tr>
        </thead>

        <tbody>

     <?php
$cust = $conn->query("
SELECT 
fullname,
phone,
COUNT(id) AS orders,
SUM(total_amount) AS total
FROM orders
GROUP BY phone, fullname
ORDER BY total DESC
");

while($c = $cust->fetch_assoc()):

$rank = "🥉 Đồng";

if($c['total'] >= 10000000){
    $rank = "💎 Kim cương";
}
elseif($c['total'] >= 5000000){
    $rank = "🥇 Vàng";
}
elseif($c['total'] >= 2000000){
    $rank = "🥈 Bạc";
}
?>

<tr>
<td><?= $rank ?></td>
<td><?= $c['fullname'] ?></td>
<td><?= $c['phone'] ?></td>
<td><?= $c['orders'] ?> đơn</td>
<td><?= number_format($c['total']) ?>đ</td>
<td>
<a href="?view=customers&delete_customer=<?= $c['phone'] ?>"
class="btn btn-sm btn-danger"
data-confirm="Xóa toàn bộ đơn của khách này?">
<i class="fas fa-trash"></i>
</a>
</td>
</tr>

<?php endwhile; ?>
        </tbody>
    </table>

</div>
<?php endif; ?>

   <?php if($view=='users'): ?>

<?php if (($_GET['status'] ?? '') === 'cannot_delete_self'): ?>
<div class="alert alert-warning alert-dismissible fade show" role="alert">
    Bạn không thể xóa tài khoản đang đăng nhập.
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
</div>
<?php elseif (($_GET['status'] ?? '') === 'deleted'): ?>
<div class="alert alert-success alert-dismissible fade show" role="alert">
    Đã xóa tài khoản thành công.
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
</div>
<?php elseif (($_GET['status'] ?? '') === 'not_found'): ?>
<div class="alert alert-info alert-dismissible fade show" role="alert">
    Không tìm thấy tài khoản cần xóa.
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
</div>
<?php elseif (($_GET['status'] ?? '') === 'delete_error'): ?>
<div class="alert alert-danger" role="alert">
    Không thể xóa tài khoản. Vui lòng thử lại.
</div>
<?php endif; ?>

<div class="row">

<div class="col-md-4">

<div class="table-box">

<h5 class="fw-bold mb-3">
<?= $editUser ? 'Cập nhật' : 'Thêm' ?> Tài khoản
</h5>

<form method="POST">

<input type="hidden" name="user_id" value="<?= $editUser['id'] ?? '' ?>">

<input
name="fullname"
class="form-control mb-2"
placeholder="Họ tên"
value="<?= htmlspecialchars($editUser['fullname'] ?? '') ?>"
required>

<input
name="email"
type="email"
class="form-control mb-2"
placeholder="Email"
value="<?= htmlspecialchars($editUser['email'] ?? '') ?>"
required>

<input
name="password"
type="password"
class="form-control mb-2"
placeholder="Mật khẩu (để trống nếu không đổi)">

<select name="role" class="form-select mb-3">

<option value="admin"
<?= ($editUser['role']??'')=='admin'?'selected':'' ?>>
Quản trị
</option>

<option value="staff"
<?= ($editUser['role']??'')=='staff'?'selected':'' ?>>
Nhân viên
</option>

<option value="customer"
<?= ($editUser['role']??'')=='customer'?'selected':'' ?>>
Khách hàng
</option>

</select>

<button name="save_user" class="btn btn-primary w-100 btn-round">
Lưu tài khoản
</button>

</form>

</div>

</div>


<div class="col-md-8">

<div class="table-box">

<h5 class="fw-bold mb-3">Danh sách tài khoản</h5>

<table class="table table-hover align-middle" id="main-table">

<thead class="table-light">
<tr>
<th>ID</th>
<th>Họ tên</th>
<th>Email</th>
<th>Vai trò</th>
<th class="text-end">Thao tác</th>
</tr>
</thead>

<tbody>

<?php
$users=$conn->query("SELECT * FROM users ORDER BY id DESC");
while($u=$users->fetch_assoc()):
?>

<tr>

<td><?= $u['id'] ?></td>

<td><?= htmlspecialchars($u['fullname']) ?></td>

<td><?= htmlspecialchars($u['email']) ?></td>

<td>

<?php if($u['role']=='admin'): ?>
<span class="badge bg-danger">Quản trị</span>

<?php elseif($u['role']=='staff'): ?>
<span class="badge bg-primary">Nhân viên</span>

<?php else: ?>
<span class="badge bg-success">Khách hàng</span>
<?php endif; ?>

</td>

<td class="text-end">

<td>

<td class="text-end">

<a href="?view=users&edit_user_id=<?= $u['id'] ?>"
class="btn btn-sm btn-outline-primary border-0">
<i class="fas fa-edit"></i>
</a>

<?php if ((int)$u['id'] !== (int)($_SESSION['user_id'] ?? 0)): ?>
<a href="?view=users&delete_user=<?= (int)$u['id'] ?>"
class="btn btn-sm btn-outline-danger border-0"
data-confirm="Bạn có chắc chắn muốn xóa tài khoản này?"
title="Xóa tài khoản">
<i class="fas fa-trash"></i>
</a>
<?php else: ?>
<button type="button"
class="btn btn-sm btn-outline-secondary border-0"
disabled
title="Không thể xóa tài khoản đang đăng nhập"
aria-label="Không thể xóa tài khoản đang đăng nhập">
<i class="fas fa-lock"></i>
</button>
<?php endif; ?>

</td>

</td>

</tr>

<?php endwhile; ?>

</tbody>

</table>

</div>

</div>

</div>

<?php endif; ?>
<?php if($view=='nhasx'): ?>
<style>
/* Sửa riêng giao diện Nhà sản xuất: không để bảng tràn khỏi khung */
.main .manufacturer-layout{display:grid;grid-template-columns:minmax(280px, minmax(300px, 0.9fr)) minmax(0, 2fr);gap:20px;align-items:start}
.main .manufacturer-card{background:#fff;border:1px solid #e5eaf1;border-radius:16px;padding:20px;min-width:0;box-shadow:0 5px 18px rgba(23,43,77,.05)}
.main .manufacturer-card h5{font-size:20px;font-weight:800;margin-bottom:16px}
.main .manufacturer-form .form-control{font-size:18px!important;min-height:44px;margin-bottom:10px}
.main .manufacturer-form .btn{font-size:19px!important;min-height:44px}
.main .manufacturer-table-wrap{width:100%;max-width:100%;overflow-x:auto;border:1px solid #edf0f4;border-radius:10px}
.main .manufacturer-table{width:100%;min-width:1050px;margin:0;table-layout:auto}
.main .manufacturer-table th{white-space:nowrap;background:#f5f7fb;font-size:17px!important;padding:13px 12px}
.main .manufacturer-table td{font-size:17px!important;padding:13px 12px;vertical-align:middle;overflow-wrap:anywhere}
.main .manufacturer-table td:nth-child(3){min-width:150px;font-weight:600}
.main .manufacturer-table td:nth-child(5){min-width:190px}
.main .manufacturer-table td:nth-child(6){min-width:220px;max-width:260px}
.main .manufacturer-table td:nth-child(6) a{overflow-wrap:anywhere;word-break:break-word}
.main .manufacturer-table .manufacturer-logo{width:48px;height:48px;object-fit:contain;border-radius:7px;background:#fff}
.main .manufacturer-actions{white-space:nowrap;min-width:100px}
@media(max-width:1100px){.main .manufacturer-layout{grid-template-columns:1fr}.main .manufacturer-table{min-width:1000px}}
</style>

<div class="manufacturer-layout">
  <section class="manufacturer-card">
    <h5><?= $editNhasx ? 'Cập nhật' : 'Thêm' ?> Nhà sản xuất</h5>
    <form method="POST" enctype="multipart/form-data" class="manufacturer-form">
      <input type="hidden" name="nhasx_id" value="<?= htmlspecialchars((string)($editNhasx['id'] ?? ''),ENT_QUOTES,'UTF-8') ?>">
      <input name="name" class="form-control" placeholder="Tên nhà sản xuất" value="<?= htmlspecialchars((string)($editNhasx['name'] ?? ''),ENT_QUOTES,'UTF-8') ?>" required>
      <input name="phone" class="form-control" placeholder="Số điện thoại" value="<?= htmlspecialchars((string)($editNhasx['phone'] ?? ''),ENT_QUOTES,'UTF-8') ?>">
      <input name="email" type="email" class="form-control" placeholder="Email" value="<?= htmlspecialchars((string)($editNhasx['email'] ?? ''),ENT_QUOTES,'UTF-8') ?>">
      <input name="address" class="form-control" placeholder="Địa chỉ" value="<?= htmlspecialchars((string)($editNhasx['address'] ?? ''),ENT_QUOTES,'UTF-8') ?>">
      <input name="website" type="url" class="form-control" placeholder="Website (https://...)" value="<?= htmlspecialchars((string)($editNhasx['website'] ?? ''),ENT_QUOTES,'UTF-8') ?>">
      <input name="country" class="form-control" placeholder="Quốc gia" value="<?= htmlspecialchars((string)($editNhasx['country'] ?? ''),ENT_QUOTES,'UTF-8') ?>">
      <label class="form-label fw-semibold mt-1">Logo nhà sản xuất</label>
      <input type="file" name="logo" accept="image/*" class="form-control mb-3">
      <?php if(!empty($editNhasx['logo'])): ?>
        <div class="mb-3"><img src="images/<?= htmlspecialchars((string)$editNhasx['logo'],ENT_QUOTES,'UTF-8') ?>" class="manufacturer-logo" alt="Logo hiện tại"><span class="ms-2 text-secondary">Logo hiện tại</span></div>
      <?php endif; ?>
      <button type="submit" name="save_nhasx" value="1" class="btn btn-primary w-100 btn-round"><?= $editNhasx ? 'Cập nhật nhà sản xuất' : 'Thêm nhà sản xuất' ?></button>
      <?php if($editNhasx): ?><a href="?view=nhasx" class="btn btn-outline-secondary w-100 mt-2">Hủy chỉnh sửa</a><?php endif; ?>
    </form>
  </section>

  <section class="manufacturer-card">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
      <h5 class="mb-0">Danh sách nhà sản xuất</h5>
      <span class="badge bg-primary">Quản lý thông tin nhà cung cấp</span>
    </div>
    <div class="manufacturer-table-wrap">
      <table class="table table-hover align-middle manufacturer-table">
        <thead><tr>
          <th>ID</th><th>Logo</th><th>Tên nhà sản xuất</th><th>Số điện thoại</th>
          <th>Email</th><th>Website</th><th>Quốc gia</th><th class="text-end">Thao tác</th>
        </tr></thead>
        <tbody>
        <?php
          $list=$conn->query("SELECT * FROM nhasx ORDER BY id ASC");
          if($list && $list->num_rows>0):
            while($m=$list->fetch_assoc()):
        ?>
          <tr>
            <td><?= (int)$m['id'] ?></td>
            <td><?php if(!empty($m['logo'])): ?><img src="images/<?= htmlspecialchars((string)$m['logo'],ENT_QUOTES,'UTF-8') ?>" class="manufacturer-logo" alt="Logo nhà sản xuất"><?php else: ?><span class="text-secondary">Chưa có</span><?php endif; ?></td>
            <td><?= htmlspecialchars((string)($m['name'] ?? ''),ENT_QUOTES,'UTF-8') ?></td>
            <td><?= htmlspecialchars((string)($m['phone'] ?? ''),ENT_QUOTES,'UTF-8') ?></td>
            <td><?= htmlspecialchars((string)($m['email'] ?? ''),ENT_QUOTES,'UTF-8') ?></td>
            <td><?php if(!empty($m['website'])): ?><a href="<?= htmlspecialchars((string)$m['website'],ENT_QUOTES,'UTF-8') ?>" target="_blank" rel="noopener noreferrer"><?= htmlspecialchars((string)$m['website'],ENT_QUOTES,'UTF-8') ?></a><?php else: ?><span class="text-secondary">Chưa cập nhật</span><?php endif; ?></td>
            <td><?= htmlspecialchars((string)($m['country'] ?? ''),ENT_QUOTES,'UTF-8') ?></td>
            <td class="text-end manufacturer-actions">
              <a href="?view=nhasx&edit_nhasx=<?= (int)$m['id'] ?>" class="btn btn-sm btn-outline-primary" title="Sửa"><i class="fas fa-edit"></i></a>
              <a href="?view=nhasx&delete_nhasx=<?= (int)$m['id'] ?>" class="btn btn-sm btn-outline-danger" title="Xóa" data-confirm="Xóa nhà sản xuất này?"><i class="fas fa-trash"></i></a>
            </td>
          </tr>
        <?php endwhile; else: ?>
          <tr><td colspan="8" class="text-center text-secondary py-4">Chưa có nhà sản xuất nào.</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
    <div class="text-secondary mt-2" style="font-size:15px">Nếu màn hình hẹp, kéo thanh cuộn ngang trong bảng để xem đầy đủ các cột.</div>
  </section>
</div>
<?php endif; ?>

<?php if($view=='newsletter'): ?>
        <div class="row">
            <div class="col-md-5">
                <div class="table-box">
                    <h5 class="fw-bold mb-3">Tạo Voucher</h5>
                    <?php
                    // Thông báo giao diện riêng cho thao tác voucher.
                    $couponNotices = [
                        'invalid_expiry' => [
                            'type' => 'warning',
                            'title' => 'Ngày hết hạn chưa hợp lệ',
                            'message' => 'Vui lòng chọn ngày hôm nay hoặc một ngày trong tương lai.',
                            'icon' => 'fa-calendar-xmark'
                        ],
                        'coupon_created' => [
                            'type' => 'success',
                            'title' => 'Tạo voucher thành công!',
                            'message' => 'Voucher mới đã được lưu vào hệ thống.',
                            'icon' => 'fa-circle-check'
                        ],
                        'coupon_updated' => [
                            'type' => 'success',
                            'title' => 'Cập nhật voucher thành công!',
                            'message' => 'Thông tin voucher đã được cập nhật.',
                            'icon' => 'fa-circle-check'
                        ],
                        'coupon_invalid' => ['type'=>'warning','title'=>'Thông tin chưa hợp lệ','message'=>'Kiểm tra mã, mức giảm, điều kiện và ngày áp dụng.','icon'=>'fa-triangle-exclamation'],
                        'coupon_duplicate' => ['type'=>'warning','title'=>'Mã đã tồn tại','message'=>'Hãy sử dụng một mã khuyến mại khác.','icon'=>'fa-copy'],
                        'coupon_schema_missing' => ['type'=>'error','title'=>'Chưa cập nhật cơ sở dữ liệu','message'=>'Hãy chạy file SQL nâng cấp khuyến mại trước khi sử dụng.','icon'=>'fa-database'],
                        'coupon_deleted' => ['type'=>'success','title'=>'Đã ngừng mã','message'=>'Mã được tắt và giữ lịch sử.','icon'=>'fa-trash'],
                        'coupon_error' => [
                            'type' => 'danger',
                            'title' => 'Chưa thể lưu voucher',
                            'message' => 'Đã xảy ra lỗi khi lưu. Vui lòng kiểm tra dữ liệu và thử lại.',
                            'icon' => 'fa-circle-exclamation'
                        ]
                    ];
                    $couponNotice = $couponNotices[$_GET['status'] ?? ''] ?? null;
                    ?>

                    <?php if ($couponNotice): ?>
                        <style>
                            .vd-notice-overlay {
                                position: fixed; inset: 0; z-index: 99999;
                                display: flex; align-items: center; justify-content: center;
                                padding: 20px; background: rgba(15, 23, 42, .48);
                                backdrop-filter: blur(3px);
                                animation: vdNoticeFade .2s ease-out;
                            }
                            .vd-notice-card {
                                width: min(100%, 430px); background: #fff; border-radius: 20px;
                                padding: 30px 28px 24px; text-align: center;
                                box-shadow: 0 22px 70px rgba(15, 23, 42, .24);
                                transform-origin: center; animation: vdNoticePop .25s ease-out;
                            }
                            .vd-notice-icon {
                                width: 68px; height: 68px; margin: 0 auto 17px;
                                display: grid; place-items: center; border-radius: 50%;
                                font-size: 29px;
                            }
                            .vd-notice-card.success .vd-notice-icon { color: #16a36a; background: #e8f8f0; }
                            .vd-notice-card.warning .vd-notice-icon { color: #d28a12; background: #fff5df; }
                            .vd-notice-card.danger .vd-notice-icon { color: #dc3545; background: #fff0f1; }
                            .vd-notice-title { margin: 0 0 9px; color: #172033; font-size: 21px; font-weight: 750; }
                            .vd-notice-message { margin: 0 0 23px; color: #687386; font-size: 14px; line-height: 1.65; }
                            .vd-notice-button {
                                min-width: 125px; border: 0; border-radius: 10px;
                                padding: 10px 22px; color: #fff; font-weight: 650;
                                background: #2563eb; transition: .2s;
                            }
                            .vd-notice-button:hover { background: #1d4ed8; transform: translateY(-1px); }
                            @keyframes vdNoticeFade { from { opacity: 0; } to { opacity: 1; } }
                            @keyframes vdNoticePop { from { opacity: 0; transform: translateY(10px) scale(.97); } to { opacity: 1; transform: translateY(0) scale(1); } }
                            @media (max-width: 480px) { .vd-notice-card { padding: 26px 20px 22px; } }
                        </style>
                        <div class="vd-notice-overlay" id="vdCouponNotice" role="alertdialog"
                             aria-modal="true" aria-labelledby="vdCouponNoticeTitle">
                            <div class="vd-notice-card <?= htmlspecialchars($couponNotice['type'], ENT_QUOTES, 'UTF-8') ?>">
                                <div class="vd-notice-icon">
                                    <i class="fas <?= htmlspecialchars($couponNotice['icon'], ENT_QUOTES, 'UTF-8') ?>"></i>
                                </div>
                                <h4 class="vd-notice-title" id="vdCouponNoticeTitle">
                                    <?= htmlspecialchars($couponNotice['title'], ENT_QUOTES, 'UTF-8') ?>
                                </h4>
                                <p class="vd-notice-message">
                                    <?= htmlspecialchars($couponNotice['message'], ENT_QUOTES, 'UTF-8') ?>
                                </p>
                                <button type="button" class="vd-notice-button" id="vdCouponNoticeClose">Đã hiểu</button>
                            </div>
                        </div>
                        <script>
                            (function () {
                                const overlay = document.getElementById('vdCouponNotice');
                                const closeButton = document.getElementById('vdCouponNoticeClose');
                                if (!overlay || !closeButton) return;

                                function closeNotice() {
                                    overlay.style.opacity = '0';
                                    overlay.style.transition = 'opacity .18s ease';
                                    window.setTimeout(function () { overlay.remove(); }, 180);
                                }

                                closeButton.addEventListener('click', closeNotice);
                                overlay.addEventListener('click', function (event) {
                                    if (event.target === overlay) closeNotice();
                                });
                                document.addEventListener('keydown', function onKeydown(event) {
                                    if (event.key === 'Escape') {
                                        closeNotice();
                                        document.removeEventListener('keydown', onKeydown);
                                    }
                                });
                                window.setTimeout(closeNotice, 5000);
                            })();
                        </script>
                    <?php endif; ?>
                    <form method="POST" class="coupon-form">
                        <input type="hidden" name="coupon_id" value="<?= (int)($editCoupon['id'] ?? 0) ?>">
                        <div class="mb-3">
                            <label class="form-label fw-bold">Mã khuyến mại</label>
                            <input name="code" class="form-control" placeholder="VD: VIP10, DONHANG5, THUOC15"
                                   value="<?= htmlspecialchars($editCoupon['code'] ?? '', ENT_QUOTES, 'UTF-8') ?>" required maxlength="40">
                            <div class="form-text">Chỉ dùng chữ in hoa, số, dấu gạch ngang hoặc gạch dưới.</div>
                        </div>
                        <div class="row g-2">
                            <div class="col-md-6 mb-2">
                                <label class="form-label fw-bold">Kiểu giảm</label>
                                <select name="discount_type" id="couponDiscountType" class="form-select">
                                    <option value="percent" <?= (($editCoupon['discount_type'] ?? 'percent') === 'percent') ? 'selected' : '' ?>>Giảm theo phần trăm (%)</option>
                                    <option value="fixed" <?= (($editCoupon['discount_type'] ?? '') === 'fixed') ? 'selected' : '' ?>>Giảm số tiền cố định (VNĐ)</option>
                                </select>
                            </div>
                            <div class="col-md-6 mb-2">
                                <label class="form-label fw-bold">Giá trị giảm</label>
                                <input name="discount_value" id="couponDiscountValue" type="number" min="1" step="1" class="form-control"
                                       value="<?= htmlspecialchars((string)($editCoupon['discount_value'] ?? $editCoupon['discount_percent'] ?? 10), ENT_QUOTES, 'UTF-8') ?>" required>
                            </div>
                        </div>
                        <div class="row g-2">
                            <div class="col-md-6 mb-2">
                                <label class="form-label fw-bold">Ngày bắt đầu</label>
                                <input name="start_date" type="date" class="form-control" value="<?= htmlspecialchars($editCoupon['start_date'] ?? date('Y-m-d'), ENT_QUOTES, 'UTF-8') ?>" required>
                            </div>
                            <div class="col-md-6 mb-2">
                                <label class="form-label fw-bold">Ngày kết thúc</label>
                                <input name="expiry_date" type="date" class="form-control" value="<?= htmlspecialchars($editCoupon['expiry_date'] ?? '', ENT_QUOTES, 'UTF-8') ?>" required>
                            </div>
                        </div>
                        <hr>
                        <h6 class="fw-bold">Điều kiện áp dụng mã</h6>
                        <p class="small text-muted">Các điều kiện bên dưới phải đồng thời thỏa mãn. 0 = không đặt ngưỡng. Tiền giảm chỉ tính trên hàng phù hợp, trước VAT.</p>
                        <div class="mb-2"><label class="form-label">Tài khoản nhận mã</label><select name="eligible_user_id" class="form-select"><option value="0">Mọi khách hàng</option>
                        <?php $selectedUser=(int)($editCoupon['eligible_user_id'] ?? (($editCoupon['target_type'] ?? '')==='user' ? $editCoupon['target_id'] : 0)); $rs=$conn->query("SELECT id,fullname,email FROM users WHERE role='customer' ORDER BY fullname"); while($u=$rs->fetch_assoc()): ?>
                        <option value="<?= (int)$u['id'] ?>" <?= $selectedUser===(int)$u['id']?'selected':'' ?>><?= htmlspecialchars($u['fullname'].' — '.$u['email']) ?></option><?php endwhile; ?></select></div>
                        <div class="mb-2"><label class="form-label">Mặt hàng được giảm</label><select name="eligible_product_id" class="form-select"><option value="0">Mọi mặt hàng đáp ứng điều kiện</option>
                        <?php $selectedProduct=(int)($editCoupon['eligible_product_id'] ?? (($editCoupon['target_type'] ?? '')==='product' ? $editCoupon['target_id'] : 0)); $rs=$conn->query("SELECT id,name,price_new FROM products ORDER BY name"); while($p=$rs->fetch_assoc()): ?>
                        <option value="<?= (int)$p['id'] ?>" <?= $selectedProduct===(int)$p['id']?'selected':'' ?>><?= htmlspecialchars($p['name']) ?> — <?= number_format($p['price_new']) ?>đ</option><?php endwhile; ?></select></div>
                        <div class="mb-2"><label>Đơn giá tối thiểu từng sản phẩm (VNĐ)</label><input class="form-control" type="number" min="0" step="1" name="min_unit_price" value="<?= (float)($editCoupon['min_unit_price'] ?? 0) ?>"><small class="text-muted">Ví dụ 10000001: chỉ mặt hàng có đơn giá trên 10 triệu.</small></div>
                        <div class="mb-2"><label>Số lượng hàng phù hợp tối thiểu</label><input class="form-control" type="number" min="0" name="min_product_qty" value="<?= (int)($editCoupon['min_product_qty'] ?? 0) ?>"></div>
                        <div class="mb-2"><label>Tổng tiền hàng phù hợp tối thiểu (VNĐ)</label><input class="form-control" type="number" min="0" step="1" name="min_product_amount" value="<?= (float)($editCoupon['min_product_amount'] ?? 0) ?>"><small class="text-muted">Khác tổng cả giỏ: chỉ cộng các mặt hàng thỏa điều kiện.</small></div>
                        <div class="row g-2">
                            <div class="col-md-6 mb-2" id="couponMinAmountWrap">
                                <label class="form-label">Giá trị đơn tối thiểu (VNĐ)</label>
                                <input name="min_order_amount" type="number" min="0" step="1000" class="form-control" value="<?= (float)($editCoupon['min_order_amount'] ?? 0) ?>">
                            </div>
                            <div class="col-md-6 mb-2" id="couponMinCountWrap">
                                <label class="form-label">Số đơn hoàn thành tối thiểu</label>
                                <input name="min_order_count" type="number" min="0" class="form-control" value="<?= (int)($editCoupon['min_order_count'] ?? 0) ?>">
                            </div>
                            <div class="col-md-6 mb-2">
                                <label class="form-label">Giảm tối đa (VNĐ, 0 = không giới hạn)</label>
                                <input name="max_discount_amount" type="number" min="0" step="1000" class="form-control" value="<?= (float)($editCoupon['max_discount_amount'] ?? 0) ?>">
                            </div>
                            <div class="col-md-6 mb-2">
                                <label class="form-label">Tổng lượt sử dụng (0 = không giới hạn)</label>
                                <input name="usage_limit" type="number" min="0" class="form-control" value="<?= (int)($editCoupon['usage_limit'] ?? 0) ?>">
                            </div>
                            <div class="col-md-6 mb-2">
                                <label class="form-label">Lượt dùng tối đa / tài khoản</label>
                                <input name="per_user_limit" type="number" min="1" max="1000" class="form-control" value="<?= (int)($editCoupon['per_user_limit'] ?? 1) ?>">
                            </div>
                            <div class="col-md-6 mb-2 d-flex align-items-end">
                                <div class="form-check form-switch mb-2">
                                    <input class="form-check-input" type="checkbox" name="is_active" id="couponActive" value="1" <?= !isset($editCoupon['is_active']) || (int)$editCoupon['is_active'] === 1 ? 'checked' : '' ?>>
                                    <label class="form-check-label fw-bold" for="couponActive">Đang kích hoạt</label>
                                </div>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Mô tả / ghi chú nội bộ</label>
                            <textarea name="description" class="form-control" rows="2" maxlength="500" placeholder="VD: Ưu đãi khách VIP tháng 12..."><?= htmlspecialchars($editCoupon['description'] ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>
                        </div>
                        <div class="alert alert-info py-2 small">
                            
                        </div>
                        <button name="save_coupon" value="1" class="btn btn-primary w-100 btn-round">
                            <?= !empty($editCoupon['id']) ? 'CẬP NHẬT KHUYẾN MẠI' : 'TẠO MÃ KHUYẾN MẠI' ?>
                        </button>
                        <?php if (!empty($editCoupon['id'])): ?>
                            <a href="?view=newsletter" class="btn btn-outline-secondary w-100 mt-2">Hủy chỉnh sửa</a>
                        <?php endif; ?>
                    </form>
                    <script>
                    (function(){
                        const discountType = document.getElementById('couponDiscountType');
                        const discountValue = document.getElementById('couponDiscountValue');
                        discountType.addEventListener('change', function(){
                            discountValue.max = discountType.value === 'percent' ? '100' : '100000000';
                            discountValue.placeholder = discountType.value === 'percent' ? 'Ví dụ 10' : 'Ví dụ 100000';
                        });
                    })();
                    </script>
                </div>
            </div>
            <div class="col-md-7">
                <div class="table-box">
                    <h5 class="fw-bold mb-3">Danh sách Email Newsletter</h5>
                    
                    <table class="table table-sm" id="main-table">
                        <thead class="table-light"><tr><th>Email</th><th>Ngày đăng ký</th></tr></thead>
                        <tbody>
                            <?php $news = $conn->query("SELECT * FROM newsletter ORDER BY id DESC");
                            while($n = $news->fetch_assoc()): ?>
                            <tr><td><?= $n['email'] ?></td><td><?= date('d/m/Y H:i', strtotime($n['created_at'])) ?></td></tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>

                    <h5 class="fw-bold mt-4 mb-3">Danh sách mã khuyến mại đã phát hành</h5>
<div class="table-responsive">
<table class="table table-hover align-middle">
<thead class="table-light">
<tr><th>Mã / mô tả</th><th>Mức giảm</th><th>Điều kiện</th><th>Thời hạn</th><th>Trạng thái</th><th>Thao tác</th></tr>
</thead>
<tbody>
<?php
$coupons = $conn->query("SELECT * FROM coupons ORDER BY id DESC");
if ($coupons):
while($c = $coupons->fetch_assoc()):
    $targetLabels = ['all'=>'Toàn bộ khách hàng','product'=>'Theo mặt hàng','user'=>'Theo tài khoản','order_count'=>'Theo số đơn hoàn thành','amount'=>'Theo giá trị đơn'];
    $targetLabel = $targetLabels[$c['target_type'] ?? 'all'] ?? 'Toàn bộ khách hàng';
    $discountLabel = (($c['discount_type'] ?? 'percent') === 'fixed')
        ? number_format((float)($c['discount_value'] ?? 0)).'đ'
        : (float)($c['discount_value'] ?? $c['discount_percent'] ?? 0).'%';
    $activeNow = (int)($c['is_active'] ?? 1) === 1 && ($c['start_date'] ?? '1000-01-01') <= date('Y-m-d') && $c['expiry_date'] >= date('Y-m-d');
?>
<tr>
<td><strong class="text-primary"><?= htmlspecialchars($c['code'], ENT_QUOTES, 'UTF-8') ?></strong>
<div class="small text-muted"><?= htmlspecialchars($c['description'] ?? '', ENT_QUOTES, 'UTF-8') ?></div></td>
<td class="fw-bold"><?= $discountLabel ?>
<?php if (!empty($c['max_discount_amount'])): ?><div class="small text-muted">Tối đa <?= number_format((float)$c['max_discount_amount']) ?>đ</div><?php endif; ?></td>
<td><div class="small fw-bold"><?= htmlspecialchars(couponConditionLabel($c)) ?></div>
<?php $cid=(int)$c['id']; $used=0; try { $usage=$conn->query("SELECT COUNT(*) n FROM coupon_usage WHERE coupon_id=$cid"); if($usage) $used=(int)$usage->fetch_assoc()['n']; } catch(Throwable $e) { $used=null; } ?>
<div class="small">Đã dùng: <?= $used===null?'Chưa nâng cấp SQL':$used ?></div>
<?php $eu=(int)($c['eligible_user_id'] ?? 0); $ep=(int)($c['eligible_product_id'] ?? 0); if($eu){$urow=$conn->query("SELECT fullname FROM users WHERE id=$eu")->fetch_assoc(); ?><div class="small">Tài khoản: <?= htmlspecialchars($urow['fullname'] ?? ('#'.$eu)) ?></div><?php } if($ep){$prow=$conn->query("SELECT name FROM products WHERE id=$ep")->fetch_assoc(); ?><div class="small">Mặt hàng: <?= htmlspecialchars($prow['name'] ?? ('#'.$ep)) ?></div><?php } ?>
<?php if ((float)($c['min_order_amount'] ?? 0) > 0): ?><div class="small">Đơn từ <?= number_format((float)$c['min_order_amount']) ?>đ</div><?php endif; ?>
<?php if ((int)($c['min_order_count'] ?? 0) > 0): ?><div class="small">Đã hoàn thành <?= (int)$c['min_order_count'] ?> đơn</div><?php endif; ?>
<?php if (in_array($c['target_type'] ?? 'all',['product','user'],true)): ?><div class="small">ID đối tượng: <?= (int)($c['target_id'] ?? 0) ?></div><?php endif; ?>
<div class="small text-muted">Tổng lượt: <?= (int)($c['usage_limit'] ?? 0) === 0 ? 'Không giới hạn' : (int)$c['usage_limit'] ?> · Mỗi tài khoản: <?= (int)($c['per_user_limit'] ?? 1) ?></div>
</td>
<td class="small"><?= !empty($c['start_date']) ? date('d/m/Y',strtotime($c['start_date'])) : '—' ?> – <?= date('d/m/Y',strtotime($c['expiry_date'])) ?></td>
<td><?php if ($activeNow): ?><span class="badge bg-success">Đang chạy</span><?php elseif ((int)($c['is_active'] ?? 1) !== 1): ?><span class="badge bg-secondary">Đã tắt</span><?php elseif (($c['start_date'] ?? '') > date('Y-m-d')): ?><span class="badge bg-warning text-dark">Chưa bắt đầu</span><?php else: ?><span class="badge bg-danger">Hết hạn</span><?php endif; ?></td>
<td class="text-nowrap">
<a href="?view=newsletter&edit_coupon_id=<?= (int)$c['id'] ?>" class="btn btn-sm btn-outline-primary" title="Sửa"><i class="fas fa-edit"></i></a>
<a href="?view=newsletter&delete_coupon=<?= (int)$c['id'] ?>" class="btn btn-sm btn-outline-danger" data-confirm="Ngừng kích hoạt mã này?"><i class="fas fa-trash"></i></a>
</td>
</tr>
<?php endwhile; else: ?>
<tr><td colspan="6" class="text-center text-muted">Chưa có mã khuyến mại.</td></tr>
<?php endif; ?>
</tbody>
</table>
</div>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($view === 'reviews'): ?>
      <?php
        $reviewFilter = (int)($_GET['rating'] ?? 0);
        if ($reviewFilter < 0 || $reviewFilter > 5) $reviewFilter = 0;
        $reviewSearch = trim((string)($_GET['q'] ?? ''));
        $reviewRows = [];
        $reviewWhere = "WHERE COALESCE(r.parent_id,0)=0";
        $reviewTypes = '';
        $reviewParams = [];
        if ($reviewFilter > 0) { $reviewWhere .= " AND r.rating=?"; $reviewTypes .= 'i'; $reviewParams[] = $reviewFilter; }
        if ($reviewSearch !== '') {
            $reviewWhere .= " AND (r.customer_name LIKE ? OR r.comment LIKE ? OR p.name LIKE ?)";
            $like = '%' . $reviewSearch . '%';
            $reviewTypes .= 'sss';
            array_push($reviewParams, $like, $like, $like);
        }
        $reviewSql = "SELECT r.id,r.customer_name,r.rating,r.comment,r.created_at,r.product_id,p.name product_name,
                      (SELECT COUNT(*) FROM reviews child WHERE child.parent_id=r.id) reply_count
                      FROM reviews r LEFT JOIN products p ON p.id=r.product_id
                      $reviewWhere ORDER BY r.created_at DESC,r.id DESC LIMIT 200";
        $reviewStmt = $conn->prepare($reviewSql);
        if ($reviewStmt) {
            if ($reviewTypes !== '') $reviewStmt->bind_param($reviewTypes, ...$reviewParams);
            $reviewStmt->execute();
            $reviewResult = $reviewStmt->get_result();
            while ($row = $reviewResult->fetch_assoc()) $reviewRows[] = $row;
            $reviewStmt->close();
        }
        $reviewNotice = $_GET['status'] ?? '';
      ?>
      <style>
        .review-admin-card{background:#fff;border:1px solid #e7edf5;border-radius:15px;padding:20px;box-shadow:0 5px 18px rgba(23,43,77,.045)}
        .review-admin-stat{border:1px solid #e8edf5;border-radius:12px;padding:15px;background:#fff}
        .review-admin-stat strong{font-size:25px;display:block}
        .review-comment{white-space:normal;overflow-wrap:anywhere;max-width:440px;line-height:1.6;font-size:18px}
        /* Tăng cỡ chữ khu vực nội dung bên phải trong trang Quản lý đánh giá */
        .review-admin-card .table{font-size:18px;}
        .review-admin-card .table thead th{font-size:18px;vertical-align:middle;}
        .review-admin-card .table tbody td{font-size:18px;vertical-align:middle;line-height:1.5;}
        .review-admin-card .table tbody td .small{font-size:16px!important;}
        .review-admin-card .table tbody td .badge{font-size:14px;padding:6px 9px;}
        .review-admin-card .table tbody td .bg-light{font-size:18px!important;line-height:1.55;min-width:210px;}
        .review-admin-card .table textarea.form-control{font-size:18px;line-height:1.5;min-width:220px;}
        .review-admin-card .table .btn{font-size:16px;}
        @media(max-width:900px){.review-admin-card .table{min-width:1050px;}}
      </style>
      <div class="review-admin-card mb-3">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
          <div><h4 class="fw-bold mb-1">Quản lý đánh giá sản phẩm</h4><div class="text-secondary small">Theo dõi phản hồi tốt, trung lập và chưa tốt từ khách hàng.</div></div>
          <span class="badge bg-primary fs-6"><?= count($reviewRows) ?> đánh giá hiển thị</span>
        </div>
        <?php if ($reviewNotice === 'deleted'): ?><div class="alert alert-success">Đã xóa đánh giá và các phản hồi liên quan.</div>
        <?php elseif ($reviewNotice === 'delete_error'): ?><div class="alert alert-danger">Không thể xóa đánh giá. Vui lòng kiểm tra cấu trúc bảng reviews.</div>
        <?php elseif ($reviewNotice === 'not_found'): ?><div class="alert alert-warning">Không tìm thấy đánh giá cần xử lý.</div><?php elseif ($reviewNotice === 'replied'): ?><div class="alert alert-success">Đã gửi phản hồi của cửa hàng.</div><?php elseif ($reviewNotice === 'reply_invalid'): ?><div class="alert alert-warning">Vui lòng nhập nội dung phản hồi.</div><?php elseif ($reviewNotice === 'reply_error'): ?><div class="alert alert-danger">Gửi phản hồi thất bại. Vui lòng kiểm tra bảng reviews.</div><?php endif; ?>
        <form method="GET" class="row g-2 align-items-end">
          <input type="hidden" name="view" value="reviews">
          <div class="col-md-6"><label class="form-label fw-semibold">Tìm khách hàng, nội dung hoặc sản phẩm</label><input class="form-control" name="q" value="<?= htmlspecialchars($reviewSearch,ENT_QUOTES,'UTF-8') ?>" placeholder="Nhập từ khóa..."></div>
          <div class="col-md-3"><label class="form-label fw-semibold">Lọc theo số sao</label><select class="form-select" name="rating"><option value="0">Tất cả đánh giá</option><?php for($star=1;$star<=5;$star++): ?><option value="<?= $star ?>" <?= $reviewFilter===$star?'selected':'' ?>><?= $star ?> sao</option><?php endfor; ?></select></div>
          <div class="col-md-3 d-flex gap-2"><button class="btn btn-primary flex-fill">Lọc đánh giá</button><a href="?view=reviews" class="btn btn-outline-secondary">Đặt lại</a></div>
        </form>
      </div>
      <div class="row g-3 mb-3">
        <div class="col-6 col-lg-3"><div class="review-admin-stat"><span class="text-secondary small">Tổng đánh giá</span><strong><?= number_format($dashboardReviewStats['total']) ?></strong><span class="text-secondary small">Lượt đánh giá gốc</span></div></div>
        <div class="col-6 col-lg-3"><div class="review-admin-stat"><span class="text-secondary small">Tích cực · 4–5 sao</span><strong class="text-success"><?= number_format($dashboardReviewStats['positive']) ?></strong><span class="text-secondary small">Khách hàng hài lòng</span></div></div>
        <div class="col-6 col-lg-3"><div class="review-admin-stat"><span class="text-secondary small">Trung lập · 3 sao</span><strong class="text-warning"><?= number_format($dashboardReviewStats['neutral']) ?></strong><span class="text-secondary small">Cần theo dõi</span></div></div>
        <div class="col-6 col-lg-3"><div class="review-admin-stat"><span class="text-secondary small">Chưa tốt · 1–2 sao</span><strong class="text-danger"><?= number_format($dashboardReviewStats['negative']) ?></strong><span class="text-secondary small">Ưu tiên kiểm tra</span></div></div>
      </div>
      <div class="review-admin-card">
        <div class="table-responsive">
          <table class="table table-hover align-middle">
            <thead class="table-light"><tr><th>Sản phẩm</th><th>Khách hàng</th><th>Đánh giá</th><th>Nội dung</th><th>Ngày gửi</th><th>Phản hồi</th><th>Thao tác</th></tr></thead>
            <tbody>
            <?php if (!$reviewRows): ?><tr><td colspan="7" class="text-center text-secondary py-5">Không tìm thấy đánh giá phù hợp.</td></tr>
            <?php else: foreach($reviewRows as $rev): $rating=(int)$rev['rating']; ?>
              <tr>
                <td class="fw-semibold"><?= htmlspecialchars($rev['product_name'] ?? 'Sản phẩm đã xóa',ENT_QUOTES,'UTF-8') ?><div class="small text-secondary">ID #<?= (int)$rev['product_id'] ?></div></td>
                <td><?= htmlspecialchars($rev['customer_name'] ?? 'Khách hàng',ENT_QUOTES,'UTF-8') ?></td>
                <td><span class="text-warning"><?= str_repeat('★',max(0,min(5,$rating))) ?></span><span class="text-secondary"><?= str_repeat('☆',5-max(0,min(5,$rating))) ?></span><div class="small"><?= $rating ?>/5</div></td>
                <td><div class="review-comment"><?= nl2br(htmlspecialchars($rev['comment'] ?? '',ENT_QUOTES,'UTF-8')) ?></div></td>
                <td class="small"><?= !empty($rev['created_at']) ? date('d/m/Y H:i',strtotime($rev['created_at'])) : '' ?></td>
                <td>
                  <span class="badge <?= (int)$rev['reply_count']>0?'bg-success':'bg-secondary' ?>"><?= (int)$rev['reply_count'] ?> phản hồi</span>
                  <?php
                    $replyListStmt = $conn->prepare("SELECT customer_name,comment,created_at FROM reviews WHERE parent_id=? ORDER BY created_at ASC");
                    $parentReviewId = (int)$rev['id'];
                    $replyListStmt->bind_param('i', $parentReviewId);
                    $replyListStmt->execute();
                    $replyListResult = $replyListStmt->get_result();
                  ?>
                  <?php while($replyItem = $replyListResult->fetch_assoc()): ?>
                    <div class="mt-2 p-2 rounded bg-light small"><strong><?= htmlspecialchars($replyItem['customer_name'] ?? 'Cửa hàng',ENT_QUOTES,'UTF-8') ?>:</strong><br><?= nl2br(htmlspecialchars($replyItem['comment'] ?? '',ENT_QUOTES,'UTF-8')) ?><div class="text-secondary mt-1"><?= !empty($replyItem['created_at']) ? date('d/m/Y H:i',strtotime($replyItem['created_at'])) : '' ?></div></div>
                  <?php endwhile; $replyListStmt->close(); ?>
                  <form method="POST" class="mt-2" style="min-width:220px"><input type="hidden" name="review_id" value="<?= (int)$rev['id'] ?>"><textarea class="form-control form-control-sm mb-2" name="review_reply" rows="2" maxlength="2000" placeholder="Nhập phản hồi của cửa hàng..." required></textarea><button class="btn btn-sm btn-primary" name="reply_review" value="1"><i class="fas fa-reply me-1"></i>Gửi phản hồi</button></form>
                </td>
                <td><form method="POST" onsubmit="return confirm('Bạn chắc chắn muốn xóa đánh giá này và các phản hồi liên quan?');"><input type="hidden" name="review_id" value="<?= (int)$rev['id'] ?>"><button class="btn btn-sm btn-outline-danger" name="delete_review" value="1"><i class="fas fa-trash me-1"></i>Xóa</button></form></td>
              </tr>
            <?php endforeach; endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    <?php endif; ?>
</div>

<script>
    // 1. Logic danh mục sản phẩm con động
    const subData = <?= $sub_categories_json ?>;
    const currentSub = "<?= $editProduct['subcategory'] ?? '' ?>";
    function loadSub() {
        const mainCat = document.getElementById('main-cat').value;
        const subCatSelect = document.getElementById('sub-cat');
        subCatSelect.innerHTML = '<option value="">-- Chọn loại phụ --</option>';
        if(subData[mainCat]) {
            Object.keys(subData[mainCat]).forEach(key => {
                const opt = document.createElement('option');
                opt.value = key; opt.text = subData[mainCat][key];
                if(key === currentSub) opt.selected = true;
                subCatSelect.appendChild(opt);
            });
        }
    }
    window.onload = loadSub;

    // 2. Xuất dữ liệu ra PDF (Sử dụng thư viện jsPDF)
    function exportTableToPDF() {
        const { jsPDF } = window.jspdf;
        const doc = new jsPDF();
        doc.setFont("helvetica", "normal");
        doc.text("VIET DUC PHARMACY - BAO CAO <?= strtoupper($view) ?>", 14, 15);
        doc.autoTable({ 
            html: '#main-table', 
            startY: 20,
            styles: { fontSize: 8 },
            headStyles: { fillColor: [15, 23, 42] }
        });
        doc.save('Bao_cao_<?= $view ?>_' + new Date().toLocaleDateString() + '.pdf');
    }

   // Biểu đồ trạng thái đơn và cơ cấu danh mục trên Dashboard.
if (window.Chart) {
  const ds=document.getElementById('dashboardStatusChart');
  if(ds) new Chart(ds,{type:'doughnut',data:{labels:<?= json_encode($dashboardStatusLabels,JSON_UNESCAPED_UNICODE) ?>,datasets:[{data:<?= json_encode($dashboardStatusValues) ?>,backgroundColor:['#f5b942','#36a2eb','#647eea','#16a36a','#e05252','#9aa6b2'],borderWidth:0}]},options:{responsive:true,maintainAspectRatio:false,cutout:'62%',plugins:{legend:{position:'bottom'}}}});
  const dc=document.getElementById('dashboardCategoryChart');
  if(dc) new Chart(dc,{type:'bar',data:{labels:<?= json_encode($dashboardCategoryLabels,JSON_UNESCAPED_UNICODE) ?>,datasets:[{label:'Số mã sản phẩm',data:<?= json_encode($dashboardCategoryValues) ?>,backgroundColor:'rgba(37,99,235,.72)',borderRadius:6}]},options:{indexAxis:'y',responsive:true,maintainAspectRatio:false,plugins:{legend:{display:false}},scales:{x:{beginAtZero:true,ticks:{precision:0}}}}});
}

   // 3. Khởi tạo Biểu đồ Doanh thu
const canvas = document.getElementById("chart");

if (canvas) {

let chart;
const ctx = canvas.getContext("2d");

function loadChart() {

fetch("get_chart_data.php?t=" + Date.now())
.then(res => res.json())
.then(res => {

if (!chart) {

chart = new Chart(ctx, {
type: 'line',

data: {
labels: res.labels,
datasets: [
{
label: 'Doanh thu',
yAxisID: 'y',
data: res.data,
borderColor: '#2563eb',
backgroundColor: 'rgba(37,99,235,0.2)',
borderWidth: 3,
tension: 0.4,
fill: true
},
{
label: 'Số đơn',
yAxisID: 'yOrders',
data: res.orders,
borderColor: '#16a34a',
backgroundColor: 'rgba(22,163,74,0.2)',
borderWidth: 3,
tension: 0.4,
fill: true
}
]
},

options: {
responsive: true,
maintainAspectRatio: false,
interaction: {mode: 'index', intersect: false},
plugins: {
legend: { display: true, labels: {font: {size: 14}, padding: 20} }
},
scales: {
x: {ticks: {font: {size: 12}}},
y: {beginAtZero: true, position: 'left', title: {display:true,text:'Doanh thu (VNĐ)'}, ticks: {font:{size:12},callback: value => Number(value).toLocaleString('vi-VN')}},
yOrders: {beginAtZero:true, position:'right', title:{display:true,text:'Số đơn'},ticks:{precision:0,font:{size:12}},grid:{drawOnChartArea:false}}
}
}

});

} else {

chart.data.labels = res.labels;
chart.data.datasets[0].data = res.data;
chart.data.datasets[1].data = res.orders;

chart.update();

}

});

}

loadChart();

/* tự cập nhật mỗi 3 giây */
setInterval(loadChart, 3000);

}
</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>


<!-- Hộp thoại xác nhận dùng chung, thay thế confirm() mặc định của trình duyệt -->
<div class="vd-confirm-overlay" id="vdConfirmModal" aria-hidden="true">
    <section class="vd-confirm-card" role="dialog" aria-modal="true"
             aria-labelledby="vdConfirmTitle" aria-describedby="vdConfirmMessage">
        <div class="vd-confirm-icon"><i class="fas fa-circle-question"></i></div>
        <h4 id="vdConfirmTitle">Xác nhận thao tác</h4>
        <p id="vdConfirmMessage">Bạn có chắc chắn muốn thực hiện thao tác này?</p>
        <div class="vd-confirm-actions">
            <button type="button" class="vd-confirm-cancel" id="vdConfirmCancel">Hủy</button>
            <button type="button" class="vd-confirm-accept" id="vdConfirmAccept">Đồng ý</button>
        </div>
    </section>
</div>
<style>
    .vd-confirm-overlay {
        position: fixed; inset: 0; z-index: 100000;
        display: none; align-items: center; justify-content: center;
        padding: 20px; background: rgba(15, 23, 42, .52);
        backdrop-filter: blur(3px);
    }
    .vd-confirm-overlay.is-open { display: flex; animation: vdConfirmFade .18s ease-out; }
    .vd-confirm-card {
        width: min(100%, 420px); padding: 28px 26px 22px;
        border-radius: 18px; background: #fff; text-align: center;
        box-shadow: 0 22px 70px rgba(15, 23, 42, .25);
        animation: vdConfirmPop .2s ease-out;
    }
    .vd-confirm-icon {
        width: 62px; height: 62px; margin: 0 auto 15px;
        display: grid; place-items: center; border-radius: 50%;
        color: #2563eb; background: #eff6ff; font-size: 27px;
    }
    .vd-confirm-card h4 { margin: 0 0 9px; color: #172033; font-size: 20px; font-weight: 750; }
    .vd-confirm-card p { margin: 0 0 23px; color: #64748b; font-size: 14px; line-height: 1.65; }
    .vd-confirm-actions { display: flex; justify-content: center; gap: 10px; }
    .vd-confirm-actions button {
        min-width: 112px; padding: 10px 18px; border-radius: 9px;
        font-weight: 650; cursor: pointer; transition: .18s;
    }
    .vd-confirm-cancel { color: #475569; background: #fff; border: 1px solid #cbd5e1; }
    .vd-confirm-cancel:hover { background: #f1f5f9; }
    .vd-confirm-accept { color: #fff; background: #2563eb; border: 1px solid #2563eb; }
    .vd-confirm-accept:hover { background: #1d4ed8; }
    @keyframes vdConfirmFade { from { opacity: 0; } to { opacity: 1; } }
    @keyframes vdConfirmPop { from { opacity: 0; transform: translateY(9px) scale(.97); } to { opacity: 1; transform: translateY(0) scale(1); } }
</style>
<script>
(function () {
    const modal = document.getElementById('vdConfirmModal');
    if (!modal) return;

    const message = document.getElementById('vdConfirmMessage');
    const accept = document.getElementById('vdConfirmAccept');
    const cancel = document.getElementById('vdConfirmCancel');
    let pendingAction = null;
    let previousFocus = null;

    function closeModal() {
        modal.classList.remove('is-open');
        modal.setAttribute('aria-hidden', 'true');
        document.body.style.overflow = '';
        pendingAction = null;
        if (previousFocus && typeof previousFocus.focus === 'function') previousFocus.focus();
    }

    function openModal(text, action) {
        pendingAction = action;
        previousFocus = document.activeElement;
        message.textContent = text || 'Bạn có chắc chắn muốn thực hiện thao tác này?';
        modal.classList.add('is-open');
        modal.setAttribute('aria-hidden', 'false');
        document.body.style.overflow = 'hidden';
        accept.focus();
    }

    // Chặn submit form có data-confirm (ví dụ xác nhận/hủy đơn hàng).
    document.addEventListener('submit', function (event) {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || !form.hasAttribute('data-confirm')) return;
        if (form.dataset.confirmed === '1') {
            delete form.dataset.confirmed;
            return;
        }
        event.preventDefault();
        openModal(form.getAttribute('data-confirm'), function () {
            form.dataset.confirmed = '1';
            if (typeof form.requestSubmit === 'function') {
                form.requestSubmit(event.submitter || undefined);
            } else {
                form.submit();
            }
        });
    }, true);

    // Chặn click liên kết xóa có data-confirm.
    document.addEventListener('click', function (event) {
        const link = event.target.closest('a[data-confirm]');
        if (!link) return;
        event.preventDefault();
        openModal(link.getAttribute('data-confirm'), function () {
            window.location.href = link.href;
        });
    }, true);

    accept.addEventListener('click', function () {
        const action = pendingAction;
        closeModal();
        if (typeof action === 'function') action();
    });
    cancel.addEventListener('click', closeModal);
    modal.addEventListener('click', function (event) {
        if (event.target === modal) closeModal();
    });
    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && modal.classList.contains('is-open')) closeModal();
    });
})();
</script>
</body>
</html>