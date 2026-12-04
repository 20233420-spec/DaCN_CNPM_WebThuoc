<?php
declare(strict_types=1);
require_once __DIR__.'/test_helper_fixed.php';
if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1','::1'], true)) { http_response_code(403); exit; }
header('Content-Type: text/html; charset=UTF-8');
set_time_limit(300);
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    echo '<meta charset="utf-8"><h2>KIỂM THỬ MUA HÀNG, ĐẶT HÀNG VÀ THANH TOÁN</h2><p>Chỉ chạy trên website thử nghiệm dùng shop_db_test. Tạo tài khoản, voucher và đơn hàng thử; giữ dữ liệu để đối chiếu. Không chuyển tiền thật.</p><form method="post"><button name="run" value="1">Chạy 25 Test Case</button></form>'; exit;
}
$tests=[]; $jars=[]; $title='KIỂM THỬ MUA HÀNG, ĐẶT HÀNG VÀ THANH TOÁN';
$port=(int)($_SERVER['SERVER_PORT']??80);
$base='http://127.0.0.1'.($port===80?'':':'.$port).rtrim(str_replace('\\','/',dirname($_SERVER['SCRIPT_NAME'])),'/').'/';
$run='ITPUR'.date('YmdHis').bin2hex(random_bytes(4));
function ck(bool $ok,string $msg): void {if(!$ok) throw new RuntimeException($msg);}
function rows(string $sql, array $params = []): array {
    global $db;
    try {
        $s = $db->prepare($sql);
        if (!$s) throw new RuntimeException($db->error);
    } catch (Throwable $e) {
        throw new RuntimeException('Lỗi chuẩn bị SQL: '.$e->getMessage().' | SQL: '.$sql, 0, $e);
    }
    try {
        if ($params) {
            $types = str_repeat('s', count($params));
            if (!$s->bind_param($types, ...$params)) throw new RuntimeException($s->error);
        }
        if (!$s->execute()) throw new RuntimeException($s->error);
        if ($s->field_count === 0) return [];
        $r = $s->get_result();
        if (!$r) throw new RuntimeException($s->error);
        return $r->fetch_all(MYSQLI_ASSOC);
    } catch (Throwable $e) {
        throw new RuntimeException('Lỗi thực thi SQL: '.$e->getMessage().' | SQL: '.$sql, 0, $e);
    } finally {
        $s->close();
    }
}
function jar(): string {global $jars;$j=tempnam(sys_get_temp_dir(),'itpur');ck($j!==false,'Không tạo được cookie thử.');$jars[]=$j;return $j;}
function req(string $page,string $j,?array $data=null): array {global $base;$c=curl_init($base.$page);curl_setopt_array($c,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_HEADER=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_COOKIEFILE=>$j,CURLOPT_COOKIEJAR=>$j,CURLOPT_TIMEOUT=>15,CURLOPT_CONNECTTIMEOUT=>5]);if($data!==null){curl_setopt($c,CURLOPT_POST,true);curl_setopt($c,CURLOPT_POSTFIELDS,http_build_query($data));}try{$raw=curl_exec($c);ck(is_string($raw),'HTTP: '.curl_error($c));$n=curl_getinfo($c,CURLINFO_HEADER_SIZE);$status=curl_getinfo($c,CURLINFO_HTTP_CODE);ck($status>=200 && $status<400,'HTTP '.$status.' tại '.$page);$header=substr($raw,0,$n);preg_match('/^Location:\s*([^\r\n]+)/mi',$header,$m);return ['status'=>$status,'body'=>substr($raw,$n),'location'=>trim($m[1]??'')];}finally{curl_setopt($c,CURLOPT_COOKIELIST,'FLUSH');curl_close($c);}}
function xp(array $r): DOMXPath {ck($r['status']===200,'Không nhận được trang HTML.');$d=new DOMDocument();ck(@$d->loadHTML('<?xml encoding="UTF-8">'.$r['body']),'HTML không đọc được.');return new DOMXPath($d);}
function textOf(DOMXPath $x,string $q): string {return trim($x->evaluate('string('.$q.')'));}
function cart(string $j,?array $data=null): array {return req('cart.php',$j,$data);}
function quantities(array $r): array {$x=xp($r);$out=[];foreach($x->query('//div[contains(concat(" ",normalize-space(@class)," ")," cart-item-sm ")]') as $node){$btn=$x->query('.//button[@name="update_qty"]',$node)->item(0);if(!$btn instanceof DOMElement)continue;preg_match('/setUpdate\([\'\"](\d+)/',$btn->getAttribute('onclick'),$m);$qty=$x->query('.//div[contains(@class,"qty-control")]/span',$node)->item(0);if(isset($m[1]) && $qty)$out[(int)$m[1]]=(int)trim($qty->textContent);}ksort($out);return $out;}
function expectCart(string $j,array $expected): void {ksort($expected);ck(quantities(cart($j))===$expected,'Sản phẩm hoặc số lượng giỏ hàng không khớp.');}
function add(string $j,int $id,int $times=1): void {for($i=0;$i<$times;$i++){ $r=cart($j,['add_to_cart_id'=>$id]);ck($r['status']===200 && ctype_digit(trim($r['body'])),'Thêm nhanh không trả về số lượng hợp lệ.');}}
function fresh(bool $login=true): string {global $email,$pw;$j=jar();if($login){req('login.php',$j);$r=req('login.php',$j,['email'=>$email,'password'=>$pw,'login'=>1]);ck(in_array($r['status'],[302,303],true)&&basename((string)parse_url($r['location'],PHP_URL_PATH))==='index.php','Đăng nhập khách hàng thất bại.');}return $j;}
function filled(bool $login=true,int $qty=1): string {global $p;$j=fresh($login);add($j,$p['id'],$qty);expectCart($j,[$p['id']=>$qty]);return $j;}
function money(array $r,string $label): int {$x=xp($r);$q='//span[normalize-space(.)="'.$label.'"]/following-sibling::*[1]';$t=textOf($x,$q);ck($t!=='','Không tìm thấy '.$label);return (int)preg_replace('/[^0-9]/','',$t);}
function bill(array $r,float $subtotal,float $discount=0): void {ck(money($r,'Tạm tính:')===(int)round($subtotal),'Sai tạm tính.');if($discount>0)ck(money($r,'Giảm giá:')===(int)round($discount),'Sai giảm giá.');else ck(xp($r)->query('//span[normalize-space(.)="Giảm giá:"]')->length===0,'Vẫn hiển thị giảm giá ngoài mong đợi.');ck(money($r,'Thuế VAT (10%):')===(int)round(($subtotal-$discount)*.1),'Sai VAT.');ck(money($r,'TỔNG CỘNG:')===(int)round(($subtotal-$discount)*1.1),'Sai tổng tiền.');}
function coupon(string $j,string $code): array {return cart($j,['apply_coupon'=>1,'coupon_code'=>$code]);}
function checkout(string $j,string $method='COD',array $override=[]): array {global $run;return cart($j,array_replace(['checkout_action'=>1,'fullname'=>$run,'phone'=>'0900000000','address'=>'Dia chi kiem thu','payment_method'=>$method],$override));}
function orders(): array {global $uid;return rows('SELECT * FROM orders WHERE user_id=? ORDER BY id',[$uid]);}
function rejectOrder(string $j,array $override,string $message): void {$before=orders();$q=quantities(cart($j));$r=checkout($j,'COD',$override);ck(str_contains($r['body'],$message),'Không thấy thông báo từ chối mong đợi.');ck(orders()===$before,'Phát sinh đơn ngoài mong đợi.');expectCart($j,$q);}
function order(string $j,string $method,float $amount,array $items,bool $guest=false): array {global $uid;$before=orders();$r=checkout($j,$method);ck(str_contains($r['body'],'Đặt hàng thành công!'),'Không có thông báo đặt hàng thành công.');$after=orders();ck(count($after)===count($before)+1,'Số đơn hàng không tăng đúng một.');$o=end($after);ck($o['payment_method']===$method && abs((float)$o['total_amount']-$amount)<.01,'Sai phương thức hoặc tổng tiền.');ck($guest?$o['user_id']===null:(int)$o['user_id']===$uid,'Sai người sở hữu đơn.');ck($o['phone']==='0900000000'&&$o['address']==='Dia chi kiem thu','Sai thông tin nhận hàng.');$details=rows('SELECT product_id,quantity,price FROM order_details WHERE order_id=?',[$o['id']]);$actual=[];foreach($details as $d){$id=(int)$d['product_id'];ck(!isset($actual[$id]),'Trùng dòng chi tiết.');$actual[$id]=(int)$d['quantity'];$pr=rows('SELECT price_new FROM products WHERE id=?',[$id]);ck(isset($pr[0])&&abs((float)$d['price']-(float)$pr[0]['price_new'])<.01,'Sai giá chi tiết.');}ksort($actual);ksort($items);ck($actual===$items,'Sai chi tiết đơn hàng.');expectCart($j,[]);return $o;}
function tc(int $n,string $name,callable $f): void {global $tests;try{$detail=$f();$status='PASS';}catch(Throwable $e){$detail=$e->getMessage();$status='FAIL';}$tests[]=['name'=>sprintf('IT-PUR%02d - %s',$n,$name),'status'=>$status,'detail'=>$detail];}
try {ck(extension_loaded('curl')&&class_exists('DOMDocument'),'Cần cURL và DOM.');$db=vdp_db();ck($db instanceof mysqli,'Không kết nối được MySQL.');ck($db->query('SELECT DATABASE()')->fetch_row()[0]==='shop_db_test','Chỉ sử dụng shop_db_test.');$db->set_charset('utf8mb4');
$schema = ['products'=>['id','name','price_new','stock'], 'users'=>['id','fullname','email','password','role'], 'coupons'=>['code','discount_percent','expiry_date','discount_type','discount_value','target_type','min_order_amount','per_user_limit','is_active','eligible_user_id'], 'orders'=>['id','user_id','fullname','phone','address','total_amount','payment_method','status'], 'order_details'=>['order_id','product_id','quantity','price'], 'vnpay_pending'=>['txn_ref','user_id','amount_minor','payload','order_id','paid_at']];
foreach ($schema as $table => $required) {
    $columns = array_column(rows('SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$table]),'COLUMN_NAME');
    $missing = array_diff($required,$columns);
    ck(!$missing,'Bảng '.$table.' thiếu cột: '.implode(', ',$missing).'. Kiểm tra cấu trúc shop_db_test.');
}
$products=rows('SELECT id,name,price_new FROM products WHERE stock>=2 AND price_new>0 ORDER BY id LIMIT 2');ck(count($products)===2,'Cần ít nhất hai sản phẩm tồn kho từ 2 trở lên.');[$p,$p2]=$products;foreach(['p','p2'] as $k){$$k['id']=(int)$$k['id'];$$k['price_new']=(int)$$k['price_new'];}$price=$p['price_new'];$email=strtolower($run).'@example.com';$pw='Test!'.bin2hex(random_bytes(10));rows('INSERT INTO users(fullname,email,password,role) VALUES(?,?,?,?)',[$run,$email,password_hash($pw,PASSWORD_DEFAULT),'customer']);$u=rows('SELECT id FROM users WHERE email=?',[$email]);ck(count($u)===1,'Không tìm được tài khoản thử.');$uid=(int)$u[0]['id'];$valid=$run.'V';$expired=$run.'E';$minimum=$run.'M';foreach([[$valid,1,0],[$expired,-1,0],[$minimum,1,$price*100]] as [$code,$days,$min]){$expiry=rows($days>0?'SELECT DATE_ADD(CURDATE(), INTERVAL 1 DAY) AS expiry':'SELECT DATE_SUB(CURDATE(), INTERVAL 1 DAY) AS expiry')[0]['expiry'];rows('INSERT INTO coupons(code,discount_percent,expiry_date,discount_type,discount_value,target_type,min_order_amount,per_user_limit,is_active,eligible_user_id) VALUES(?,?,?,?,?,?,?,?,?,?)',[$code,10,$expiry,'percent',10,'all',$min,10,1,$uid]);}}catch(Throwable $e){echo htmlspecialchars('Không thể chuẩn bị kiểm thử: '.$e->getMessage(),ENT_QUOTES,'UTF-8');exit;}
tc(1,'Giỏ hàng trống',function(){$j=fresh(false);expectCart($j,[]);ck(str_contains(cart($j)['body'],'Giỏ hàng trống'),'Không có thông báo giỏ trống.');return 'Giỏ mới không có sản phẩm.';});
tc(2,'Thêm sản phẩm vào giỏ',function()use($p){$j=filled(false);ck(str_contains(html_entity_decode(cart($j)['body']),$p['name']),'Không thấy tên sản phẩm.');return 'Sản phẩm đúng, số lượng 1.';});
tc(3,'Thêm lại cùng sản phẩm',function()use($p){$j=filled(false,2);return 'Cùng sản phẩm có số lượng 2.';});
tc(4,'Thêm hai sản phẩm khác nhau',function()use($p,$p2){$j=filled(false);add($j,$p2['id']);expectCart($j,[$p['id']=>1,$p2['id']=>1]);return 'Hai sản phẩm độc lập.';});
tc(5,'Tăng số lượng',function()use($p){$j=filled(false);cart($j,['update_qty'=>1,'product_id'=>$p['id'],'action'=>'plus']);expectCart($j,[$p['id']=>2]);return 'Số lượng tăng từ 1 lên 2.';});
tc(6,'Giảm số lượng',function()use($p){$j=filled(false,2);cart($j,['update_qty'=>1,'product_id'=>$p['id'],'action'=>'minus']);expectCart($j,[$p['id']=>1]);return 'Số lượng giảm từ 2 xuống 1.';});
tc(7,'Xóa sản phẩm khi giảm về 0',function()use($p){$j=filled(false);cart($j,['update_qty'=>1,'product_id'=>$p['id'],'action'=>'minus']);expectCart($j,[]);return 'Sản phẩm đã bị loại khỏi giỏ.';});
tc(8,'Tính tạm tính và VAT',function()use($price){$j=filled(false,2);bill(cart($j),$price*2);return 'Tạm tính, VAT 10% và tổng tiền khớp.';});
tc(9,'Tính tiền nhiều sản phẩm',function()use($p2,$price){$j=filled(false);add($j,$p2['id']);bill(cart($j),$price+$p2['price_new']);return 'Tổng tiền hai sản phẩm và VAT khớp.';});
tc(10,'Áp dụng voucher hợp lệ',function()use($valid,$price){$j=filled();bill(coupon($j,$valid),$price,$price*.1);return 'Giảm 10%, VAT tính trên tiền sau giảm.';});
tc(11,'Voucher không tồn tại',function()use($run,$price){$j=filled();$r=coupon($j,$run.'X');ck(str_contains($r['body'],'Voucher không hợp lệ'),'Thiếu thông báo voucher không hợp lệ.');bill($r,$price);return 'Voucher bị từ chối; không giảm tiền.';});
tc(12,'Voucher hết hạn',function()use($expired,$price){$j=filled();$r=coupon($j,$expired);ck(str_contains($r['body'],'Voucher không hợp lệ'),'Thiếu thông báo từ chối.');bill($r,$price);return 'Không áp dụng voucher hết hạn.';});
tc(13,'Voucher chưa đủ giá trị đơn',function()use($minimum,$price){$j=filled();$r=coupon($j,$minimum);ck(str_contains($r['body'],'Voucher không hợp lệ'),'Thiếu thông báo từ chối.');bill($r,$price);return 'Không giảm tiền khi chưa đủ điều kiện.';});
tc(14,'Bỏ voucher đã áp dụng',function()use($valid,$price){$j=filled();bill(coupon($j,$valid),$price,$price*.1);bill(cart($j,['remove_coupon'=>1]),$price);return 'Tổng tiền trở về mức chưa giảm.';});
tc(15,'Khách chưa đăng nhập không được áp dụng voucher',function()use($valid,$price){$j=filled(false);bill(coupon($j,$valid),$price);return 'Không giảm tiền cho khách chưa xác thực.';});
tc(16,'Thiếu họ tên người nhận',function(){rejectOrder(filled(),['fullname'=>''],'Vui lòng nhập đầy đủ');return 'Không tạo đơn; giỏ giữ nguyên.';});
tc(17,'Thiếu số điện thoại',function(){rejectOrder(filled(),['phone'=>''],'Vui lòng nhập đầy đủ');return 'Không tạo đơn; giỏ giữ nguyên.';});
tc(18,'Thiếu địa chỉ nhận hàng',function(){rejectOrder(filled(),['address'=>''],'Vui lòng nhập đầy đủ');return 'Không tạo đơn; giỏ giữ nguyên.';});
tc(19,'Phương thức thanh toán không hợp lệ',function(){rejectOrder(filled(),['payment_method'=>'INVALID'],'Phương thức thanh toán không hợp lệ');return 'Từ chối phương thức không hợp lệ.';});
tc(20,'Đặt hàng khi giỏ trống',function(){$j=fresh();$before=orders();checkout($j);ck(orders()===$before,'Phát sinh đơn khi giỏ trống.');return 'Không tạo đơn khi không có sản phẩm.';});
tc(21,'Đặt hàng COD nhiều sản phẩm',function()use($p,$p2,$price){$j=filled(true,2);add($j,$p2['id']);$o=order($j,'COD',round(($price*2+$p2['price_new'])*1.1),[$p['id']=>2,$p2['id']=>1]);return 'Đơn COD và chi tiết khớp; giỏ đã trống.';});
tc(22,'Đặt hàng COD có voucher',function()use($p,$price,$valid){$j=filled();bill(coupon($j,$valid),$price,$price*.1);order($j,'COD',round($price*.9*1.1),[$p['id']=>1]);return 'Đơn COD lưu tổng tiền sau giảm và VAT.';});
tc(23,'Đặt hàng chuyển khoản thủ công',function()use($p,$price){$o=order(filled(),'BANK',round($price*1.1),[$p['id']=>1]);ck($o['status']==='pending','Đơn không ở trạng thái chờ.');return 'Đơn BANK được ghi nhận chờ xử lý; chưa xác nhận chuyển tiền.';});
tc(24,'Đặt hàng MoMo thủ công',function()use($p,$price){$o=order(filled(),'MOMO',round($price*1.1),[$p['id']=>1]);ck($o['status']==='pending','Đơn không ở trạng thái chờ.');return 'Đơn MOMO được ghi nhận chờ xử lý; chưa xác nhận chuyển tiền.';});
tc(25,'Khởi tạo giao dịch VNPay Sandbox',function()use($uid,$price,$p){$cfg=__DIR__.'/config/vnpay_config.php';ck(is_file($cfg),'Thiếu cấu hình VNPay.');$vnp_Url='';require $cfg;ck(parse_url($vnp_Url,PHP_URL_HOST)==='sandbox.vnpayment.vn'&&parse_url($vnp_Url,PHP_URL_SCHEME)==='https','Chỉ kiểm thử VNPay Sandbox.');$j=filled();$before=orders();$r=checkout($j,'VNPAY');ck(in_array($r['status'],[302,303],true)&&parse_url($r['location'],PHP_URL_HOST)==='sandbox.vnpayment.vn','Không chuyển hướng Sandbox.');parse_str((string)parse_url($r['location'],PHP_URL_QUERY),$q);$ref=$q['vnp_TxnRef']??'';ck(is_string($ref)&&$ref!=='','Thiếu mã giao dịch.');$amount=(int)round($price*1.1)*100;ck((int)($q['vnp_Amount']??0)===$amount,'Sai số tiền gửi VNPay.');$a=rows('SELECT * FROM vnpay_pending WHERE txn_ref=? AND user_id=?',[$ref,$uid]);ck(count($a)===1&&(int)$a[0]['amount_minor']===$amount&&$a[0]['order_id']===null&&$a[0]['paid_at']===null,'Dữ liệu giao dịch chờ không khớp.');$payload=json_decode($a[0]['payload'],true,512,JSON_THROW_ON_ERROR);ck((int)$payload['items'][0]['id']===$p['id']&&(int)$payload['items'][0]['qty']===1,'Sai sản phẩm giao dịch.');ck(orders()===$before,'Đã ghi đơn trước khi thanh toán.');expectCart($j,[$p['id']=>1]);return 'Khởi tạo giao dịch Sandbox đúng số tiền; chưa thực hiện thanh toán.';});
foreach($jars as $j) if(is_file($j)) unlink($j);
vdp_render($title,$tests);
