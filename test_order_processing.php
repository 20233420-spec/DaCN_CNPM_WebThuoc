<?php
declare(strict_types=1);
require_once __DIR__.'/test_helper_fixed.php';
if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1','::1'], true)) { http_response_code(403); exit; }
header('Content-Type: text/html; charset=UTF-8');
set_time_limit(300);
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
 echo '<meta charset="utf-8"><h2>KIỂM THỬ XỬ LÝ VÀ THEO DÕI ĐƠN HÀNG</h2><p>Chỉ chạy với shop_db_test. Tạo tài khoản và đơn COD thử, giữ lại để đối chiếu. Không thanh toán thật.</p><p>Admin: admin_users.php?view=orders<br>Staff: staff_dashboard.php?view=orders</p><form method="post"><button name="run" value="1">Chạy 15 Test Case</button></form>'; exit;
}
$tests=[]; $jars=[]; $title='KIỂM THỬ XỬ LÝ VÀ THEO DÕI ĐƠN HÀNG';
$port=(int)($_SERVER['SERVER_PORT']??80);
$base='http://127.0.0.1'.($port===80?'':':'.$port).rtrim(str_replace('\\','/',dirname($_SERVER['SCRIPT_NAME'])),'/').'/';
$run='ITORD'.date('YmdHis').bin2hex(random_bytes(4));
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
function req(string $page,string $j,?array $data=null): array {global $base;$c=curl_init($base.$page);curl_setopt_array($c,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_HEADER=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_COOKIEFILE=>$j,CURLOPT_COOKIEJAR=>$j,CURLOPT_TIMEOUT=>15,CURLOPT_CONNECTTIMEOUT=>5]);if($data!==null){curl_setopt($c,CURLOPT_POST,true);curl_setopt($c,CURLOPT_POSTFIELDS,http_build_query($data));}try{$raw=curl_exec($c);ck(is_string($raw),'HTTP: '.curl_error($c));$n=curl_getinfo($c,CURLINFO_HEADER_SIZE);$status=curl_getinfo($c,CURLINFO_HTTP_CODE);ck($status>0,'Không nhận được HTTP tại '.$page);$header=substr($raw,0,$n);preg_match('/^Location:\s*([^\r\n]+)/mi',$header,$m);return ['status'=>$status,'body'=>substr($raw,$n),'location'=>trim($m[1]??'')];}finally{curl_setopt($c,CURLOPT_COOKIELIST,'FLUSH');curl_close($c);}}

function tc(int $n,string $name,callable $f): void {global $tests;try{$detail=$f();$status='PASS';}catch(Throwable $e){$detail=$e->getMessage();$status='FAIL';}$tests[]=['name'=>sprintf('IT-ORD%02d - %s',$n,$name),'status'=>$status,'detail'=>$detail];}
function signin(string $role): string {global $users,$pw;$j=jar();req('login.php',$j);$r=req('login.php',$j,['email'=>$users[$role]['email'],'password'=>$pw,'login'=>1]);$dest=['buyer'=>'index.php','other'=>'index.php','admin'=>'admin_users.php','staff'=>'staff_dashboard.php'][$role];ck(in_array($r['status'],[302,303],true)&&basename((string)parse_url($r['location'],PHP_URL_PATH))===$dest,'Đăng nhập '.$role.' thất bại.');return $j;}
function createOrder(string $j,int $qty,string $tag): array {global $p,$users,$run;$name=$run.$tag;$phone='09'.str_pad((string)random_int(0,99999999),8,'0',STR_PAD_LEFT);for($i=0;$i<$qty;$i++){ $r=req('cart.php',$j,['add_to_cart_id'=>$p['id']]);ck($r['status']===200&&trim($r['body'])===(string)($i+1),'Không thêm được sản phẩm.'); }$r=req('cart.php',$j,['checkout_action'=>1,'fullname'=>$name,'phone'=>$phone,'address'=>'Dia chi kiem thu '.$tag,'payment_method'=>'COD']);ck($r['status']===200&&str_contains($r['body'],'Đặt hàng thành công!'),'Không tạo được đơn COD.');$a=rows('SELECT * FROM orders WHERE fullname=? AND user_id=?',[$name,$users['buyer']['id']]);ck(count($a)===1,'Không tìm thấy đúng một đơn thử.');return $a[0];}
function currentOrder(): array {global $o;$a=rows('SELECT * FROM orders WHERE id=?',[$o['id']]);ck(count($a)===1,'Không tìm thấy đơn thử.');return $a[0];}
function plain(array $r): string {$d=new DOMDocument();@$d->loadHTML('<?xml encoding="UTF-8">'.$r['body']);$x=new DOMXPath($d);foreach(iterator_to_array($x->query('//script|//style')) as $n) $n->parentNode->removeChild($n);return $d->textContent;}
function denied(array $r): bool {return in_array($r['status'],[401,403],true)||(in_array($r['status'],[301,302,303,307,308],true)&&in_array(basename((string)parse_url($r['location'],PHP_URL_PATH)),['login.php','index.php'],true));}
function managementPage(string $role): string {
    $pages=['admin'=>'admin_users.php','staff'=>'staff_dashboard.php'];
    ck(isset($pages[$role]),'Vai trò không hợp lệ.');
    $file=$pages[$role];
    ck(is_file(__DIR__.'/'.$file),'Không tìm thấy '.$file);
    return $file.'?view=orders';
}
function verifyOrderListing(array $r,array $order): void {
    ck($r['status']===200,'Không mở được danh sách đơn: HTTP '.$r['status']);
    $d=new DOMDocument(); @$d->loadHTML('<?xml encoding="UTF-8">'.$r['body']);
    $x=new DOMXPath($d);
    foreach($x->query('//table//tr') as $row){
        $cells=$x->query('./td',$row);
        if($cells->length<2) continue;
        $id=trim($cells->item(0)->textContent);
        if(ltrim($id,'# ')===(string)$order['id'] && str_contains($row->textContent,(string)$order['fullname']) && str_contains($row->textContent,(string)$order['phone'])) return;
    }
    ck(false,'Không tìm thấy dòng có đúng mã đơn, tên và số điện thoại của đơn thử #'.$order['id'].'.');
}
function invoiceMissing(array $r): bool {
    if(denied($r)||$r['status']===404) return true;
    if($r['status']!==200) return false;
    $t=plain($r);
    return preg_match('/(?:không tìm thấy|không tồn tại|không hợp lệ).{0,45}(?:đơn hàng|hóa đơn|hoá đơn)|(?:đơn hàng|hóa đơn|hoá đơn).{0,45}(?:không tồn tại|không tìm thấy|không hợp lệ)/isu',$t)===1;
}
function responsePreview(array $r): string {return 'HTTP '.$r['status'].'; '.substr(preg_replace('/\s+/u',' ',trim(plain($r)))??'',0,450);}

try {ck(extension_loaded('curl')&&class_exists('DOMDocument'),'Cần cURL và DOM.');$db=vdp_db();ck($db instanceof mysqli,'Không kết nối được MySQL.');ck($db->query('SELECT DATABASE()')->fetch_row()[0]==='shop_db_test','Chỉ chạy với shop_db_test.');$db->set_charset('utf8mb4');$p=rows('SELECT id,name,price_new FROM products WHERE stock>=2 AND price_new>0 ORDER BY id LIMIT 1')[0]??null;ck($p!==null,'Cần sản phẩm còn ít nhất 2 đơn vị.');$pw='Test!'.bin2hex(random_bytes(12));$users=[];foreach(['buyer'=>'customer','other'=>'customer','admin'=>'admin','staff'=>'staff'] as $k=>$role){$email=strtolower($run).$k.'@example.com';rows('INSERT INTO users(fullname,email,password,role) VALUES(?,?,?,?)',[$run.$k,$email,password_hash($pw,PASSWORD_DEFAULT),$role]);$users[$k]=['id'=>$db->insert_id,'email'=>$email];}$buyer=signin('buyer');$o=createOrder($buyer,2,'A');}catch(Throwable $e){echo htmlspecialchars('Không thể chuẩn bị kiểm thử: '.$e->getMessage(),ENT_QUOTES,'UTF-8');foreach($jars as $j) if(is_file($j)) unlink($j);exit;}
tc(1,'Đơn hàng xuất hiện trong cơ sở dữ liệu',function(){global $o;ck((int)currentOrder()['id']===(int)$o['id'],'Sai mã đơn.');return 'Đơn COD thử đã được lưu.';});
tc(2,'Đơn hàng gắn đúng tài khoản khách hàng',function(){global $users;ck((int)currentOrder()['user_id']===(int)$users['buyer']['id'],'Sai chủ đơn.');return 'Đơn thuộc đúng khách hàng.';});
tc(3,'Trạng thái ban đầu của đơn',function(){ $a=currentOrder();ck($a['status']==='pending'&&$a['approved_at']===null,'Đơn mới không ở trạng thái chờ hoặc đã có thời điểm duyệt.');return 'Đơn chờ xử lý, chưa duyệt.';});
tc(4,'Chi tiết đơn hàng',function(){global $o,$p;$d=rows('SELECT product_id,quantity,price FROM order_details WHERE order_id=?',[$o['id']]);ck(count($d)===1&&(int)$d[0]['product_id']===(int)$p['id']&&(int)$d[0]['quantity']===2&&abs((float)$d[0]['price']-(float)$p['price_new'])<.01,'Chi tiết không khớp.');return 'Đúng sản phẩm, số lượng và đơn giá.';});
tc(5,'Thông tin người nhận và phương thức thanh toán',function(){global $o,$run;$a=currentOrder();ck($a['fullname']===$run.'A'&&$a['phone']===$o['phone']&&$a['address']==='Dia chi kiem thu A'&&$a['payment_method']==='COD','Sai thông tin đơn.');return 'Thông tin nhận hàng và COD đúng.';});
tc(6,'Tổng tiền đơn hàng',function(){global $p;ck(abs((float)currentOrder()['total_amount']-round((float)$p['price_new']*2*1.1))<.01,'Tổng tiền không khớp.');return 'Tổng tiền gồm VAT 10% chính xác.';});
tc(7,'Mở hóa đơn của đơn vừa đặt',function(){
    global $buyer,$o;
    $r=req('invoice.php?id='.$o['id'],$buyer);
    $t=trim(preg_replace('/\s+/u',' ',plain($r))??'');
    ck($r['status']===200,'Không mở được hóa đơn: '.responsePreview($r));
    ck(preg_match('/h[oóò]a đơn bán hàng/iu',$t)===1,'Không tìm thấy tiêu đề hóa đơn.');
    ck(preg_match('/Mã đơn\s*:\s*#?\s*'.preg_quote((string)$o['id'],'/').'(?!\d)/iu',$t)===1,'Mã đơn trên hóa đơn không khớp.');
    foreach(['fullname','phone','address','payment_method'] as $field){
        ck(trim((string)$o[$field])!==''&&str_contains($t,trim(preg_replace('/\s+/u',' ',(string)$o[$field])??'')),'Hóa đơn không khớp trường '.$field.'.');
    }
    ck(preg_match('/Tổng tiền\s*:\s*([0-9][0-9., ]*)\s*(?:đ|₫|VNĐ|VND)/iu',$t,$m)===1,'Không đọc được tổng tiền hóa đơn.');
    $amount=(float)preg_replace('/[^0-9]/','',$m[1]);
    ck(abs($amount-(float)$o['total_amount'])<0.01,'Tổng tiền hóa đơn không khớp MySQL.');
    return 'Hóa đơn đúng mã đơn, người nhận, số điện thoại, địa chỉ, phương thức và tổng tiền; chi tiết sản phẩm đã kiểm tra tại IT-ORD04.';
});
tc(8,'Khách hàng khác không được xem hóa đơn',function(){global $o;$r=req('invoice.php?id='.$o['id'],signin('other'));ck(denied($r),'Chưa xác minh được từ chối truy cập hóa đơn (HTTP '.$r['status'].').');return 'Từ chối tài khoản không sở hữu đơn.';});
tc(9,'Khách chưa đăng nhập không được xem hóa đơn riêng',function(){global $o;$r=req('invoice.php?id='.$o['id'],jar());ck(denied($r),'Chưa xác minh được từ chối truy cập hóa đơn (HTTP '.$r['status'].').');return 'Không cấp quyền xem hóa đơn cho phiên mới.';});
tc(10,'Mã hóa đơn không tồn tại',function(){global $buyer;$id=(int)rows('SELECT COALESCE(MAX(id),0)+1 AS n FROM orders')[0]['n'];$r=req('invoice.php?id='.$id,$buyer);ck(invoiceMissing($r),'Chưa xác minh được xử lý mã không tồn tại: '.responsePreview($r));return 'Không cấp hóa đơn cho mã không tồn tại.';});
tc(11,'Tạo đơn tiếp theo không ghi đè đơn cũ',function(){global $buyer,$o;$old=currentOrder();$new=createOrder($buyer,1,'B');ck((int)$new['id']!==(int)$o['id']&&currentOrder()===$old,'Đơn cũ bị thay đổi hoặc trùng ID.');return 'Hai đơn độc lập.';});
tc(12,'Mở trang theo dõi đơn hàng',function(){global $buyer;$r=req('track-order.php',$buyer);ck($r['status']===200,'Không mở được trang theo dõi đơn.');$d=new DOMDocument();@$d->loadHTML('<?xml encoding="UTF-8">'.$r['body']);$x=new DOMXPath($d);ck($x->query('//form')->length>0,'Chưa tìm thấy biểu mẫu tra cứu.');return 'Trang theo dõi mở được và có biểu mẫu; chưa kiểm tra kết quả tra cứu.';});
tc(13,'Admin xem đơn hàng mới',function(){global $o;$r=req(managementPage('admin'),signin('admin'));verifyOrderListing($r,$o);return 'Admin nhìn thấy đơn thử.';});
tc(14,'Staff xem đơn hàng mới',function(){global $o;$r=req(managementPage('staff'),signin('staff'));verifyOrderListing($r,$o);return 'Staff nhìn thấy đơn thử.';});
tc(15,'Khách hàng không truy cập trang quản lý đơn',function(){ $j=signin('other');foreach(['admin','staff'] as $role){$r=req(managementPage($role),$j);ck(denied($r),'Chưa xác minh được chặn truy cập trang '.$role.'.');}return 'Hai trang quản lý đều từ chối khách hàng.';});
foreach($jars as $j) if(is_file($j)) unlink($j);
vdp_render($title,$tests);
