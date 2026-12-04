<?php
require_once __DIR__.'/purchase_logic.php';
$rows=[];
function tc($name,$type,$expected,callable $run) {
    global $rows;
    try { $actual=$run(); $ok=$actual === $expected; } catch(Throwable $e) { $ok=false; }
    $rows[]=['UT-PUR'.str_pad((string)(count($rows)+1),2,'0',STR_PAD_LEFT),$name,$type,$ok?'PASS':'FAIL'];
}
tc('Thêm sản phẩm mới','N',[[1=>1],1],function(){ $c=[]; $n=vdp_purchase_add($c,1); return [$c,$n]; });
tc('Thêm sản phẩm đã có','N',[[1=>3],3],function(){ $c=[1=>2]; $n=vdp_purchase_add($c,1); return [$c,$n]; });
tc('Tăng số lượng','N',[1=>3],function(){ $c=[1=>2]; vdp_purchase_update($c,1,'plus'); return $c; });
tc('Giảm số lượng','N',[1=>1],function(){ $c=[1=>2]; vdp_purchase_update($c,1,'minus'); return $c; });
tc('Giảm từ 1 xuống 0, xóa sản phẩm','B',[],function(){ $c=[1=>1]; vdp_purchase_update($c,1,'minus'); return $c; });
tc('Cập nhật sản phẩm không tồn tại','A',[1=>2],function(){ $c=[1=>2]; vdp_purchase_update($c,2,'plus'); return $c; });
tc('Hành động cập nhật không hợp lệ','A',[1=>2],function(){ $c=[1=>2]; vdp_purchase_update($c,1,'invalid'); return $c; });
tc('Tính tiền một sản phẩm','N',60000,fn()=>vdp_purchase_subtotal(20000,3));
tc('Tính tổng tiền nhiều sản phẩm','N',90000,fn()=>vdp_purchase_total([['subtotal'=>60000],['subtotal'=>30000]]));
tc('Tổng tiền giỏ hàng trống','B',0,fn()=>vdp_purchase_total([]));
tc('Chuẩn hóa mã giảm giá','N','SALE10',fn()=>vdp_purchase_coupon_code(' sale10 '));
tc('Mã giảm giá rỗng','A','',fn()=>vdp_purchase_coupon_code(''));
tc('Tính tiền sau giảm giá, VAT và tổng thanh toán','N',['after_discount'=>90000,'vat'=>9000.0,'final_total'=>99000.0],fn()=>vdp_purchase_amounts(100000,10000));
tc('Tính tiền không giảm giá','N',['after_discount'=>100000,'vat'=>10000.0,'final_total'=>110000.0],fn()=>vdp_purchase_amounts(100000,0));
tc('Làm tròn tổng thanh toán','B',111.0,fn()=>vdp_purchase_amounts(101,0)['final_total']);
$valid=['fullname'=>'Nguyen Van A','phone'=>'0900000000','address'=>'Ha Noi','payment_method'=>'COD'];
$missing='Vui lòng nhập đầy đủ họ tên, số điện thoại và địa chỉ nhận hàng.';
foreach (['fullname'=>'họ tên','phone'=>'số điện thoại','address'=>'địa chỉ'] as $key=>$label) tc('Thiếu '.$label,'A',$missing,fn()=>vdp_purchase_checkout_error(vdp_purchase_checkout_data(array_replace($valid,[$key=>''])),'',''));
tc('Chuẩn hóa thông tin người nhận','N',['fullname'=>'Nguyen Van A','phone'=>'0900000000','address'=>'Ha Noi','method'=>'COD'],fn()=>vdp_purchase_checkout_data(['fullname'=>' Nguyen Van A ','phone'=>' 0900000000 ','address'=>' Ha Noi ']));
foreach (['COD','BANK','MOMO','VNPAY'] as $method) tc('Chấp nhận phương thức '.$method,'N','',fn()=>vdp_purchase_checkout_error(vdp_purchase_checkout_data(array_replace($valid,['payment_method'=>$method])),'',''));
tc('Phương thức thanh toán không hợp lệ','A','Phương thức thanh toán không hợp lệ.',fn()=>vdp_purchase_checkout_error(vdp_purchase_checkout_data(array_replace($valid,['payment_method'=>'UNKNOWN'])),'',''));
tc('Từ chối đặt hàng khi voucher báo lỗi','A','Voucher không hợp lệ',fn()=>vdp_purchase_checkout_error(vdp_purchase_checkout_data($valid),'Voucher không hợp lệ','SALE10'));
$passed=count(array_filter($rows,fn($r)=>$r[3]==='PASS')); $total=count($rows); $failed=$total-$passed;
if(PHP_SAPI==='cli'){foreach($rows as $r) echo implode(' | ',$r).PHP_EOL; echo "Total: $total | Passed: $passed | Failed: $failed\n"; exit($failed?1:0);}
function h($s){return htmlspecialchars((string)$s,ENT_QUOTES,'UTF-8');}
?>
<!doctype html><html lang="vi"><meta charset="utf-8"><title>UNIT TEST – PURCHASE</title><style>body{font-family:Arial;margin:40px auto;max-width:1000px;color:#17233a}table{border-collapse:collapse;width:100%}td,th{border:1px solid #ccc;padding:10px;text-align:left}th{background:#14244a;color:white}tr:nth-child(even){background:#f3f4f6}.PASS{color:green;font-weight:bold}.FAIL{color:red;font-weight:bold}</style><h1>UNIT TEST – PURCHASE</h1><p>Kiểm thử độc lập: không gọi HTTP, không kết nối MySQL, không thực hiện thanh toán.</p><p>Total: <?= $total ?> | Passed: <?= $passed ?> | Failed: <?= $failed ?></p><table><tr><th>ID</th><th>Nội dung</th><th>Type</th><th>Result</th></tr><?php foreach($rows as $r): ?><tr><?php foreach($r as $i=>$v): ?><td class="<?= $i===3?h($v):'' ?>"><?= h($v) ?></td><?php endforeach ?></tr><?php endforeach ?></table></html>
