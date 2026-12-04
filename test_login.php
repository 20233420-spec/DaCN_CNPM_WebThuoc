<?php
declare(strict_types=1);
require_once __DIR__ . '/test_helper_fixed.php';
if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1','::1'], true)) { http_response_code(403); exit('Chỉ chạy trên localhost.'); }
header('Content-Type: text/html; charset=UTF-8');
set_time_limit(240);
$title = 'KIỂM THỬ CHỨC NĂNG ĐĂNG NHẬP';
$cfg = ['product'=>'product.php', 'cart'=>'cart.php', 'admin'=>'admin_users.php', 'logout'=>'logout.php?scope=office'];
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
 echo '<meta charset="utf-8"><h2>KIỂM THỬ CHỨC NĂNG ĐĂNG NHẬP</h2><p>Chỉ chạy trên bản sao website dùng shop_db_test. Tạo tài khoản thử riêng cho ba vai trò; không đổi mật khẩu tài khoản hiện có.</p><form method="post"><button name="run" value="1">Chạy 20 Test Case</button></form>'; exit;
}
$tests=[]; $jars=[]; $users=[]; $scopes=[];
$port=(int)($_SERVER['SERVER_PORT']??80);
$base='http://127.0.0.1'.($port===80?'':':'.$port).rtrim(str_replace('\\','/',dirname($_SERVER['SCRIPT_NAME'])),'/').'/';
$run='itlog'.date('YmdHis').bin2hex(random_bytes(4));
$pw='Login!'.bin2hex(random_bytes(12)).'aA';
try {
 if (!extension_loaded('curl') || !extension_loaded('mysqli') || !class_exists('DOMDocument')) throw new RuntimeException('Cần bật cURL, MySQLi và DOM.');
 $db=vdp_db(); if (!$db instanceof mysqli) throw new RuntimeException('Không kết nối được MySQL.');
 $db->set_charset('utf8mb4');
 if ($db->query('SELECT DATABASE()')->fetch_row()[0] !== 'shop_db_test') throw new RuntimeException('Chỉ chạy với shop_db_test.');
 require_once __DIR__.'/config/session.php';
 $savedCookies=$_COOKIE; $_COOKIE=[];
 try {
  foreach (['customer','office'] as $scope) {
   if(session_status()===PHP_SESSION_ACTIVE) session_write_close();
   session_id(''); vd_session_start($scope);
   if(session_status()!==PHP_SESSION_ACTIVE) throw new RuntimeException('Không khởi tạo được cấu hình session '.$scope);
   $scopes[$scope]=['name'=>session_name(),'path'=>session_save_path()?:sys_get_temp_dir(),'handler'=>ini_get('session.save_handler'),'serializer'=>ini_get('session.serialize_handler')];
   session_write_close();
  }
 } finally { $_COOKIE=$savedCookies; header_remove('Set-Cookie'); }
 foreach (['customer','admin','staff'] as $role) {
  $email=$run.'-'.$role.'@example.com'; $name='Test Login '.$role; $hash=password_hash($pw,PASSWORD_DEFAULT);
  $stmt=$db->prepare('INSERT INTO users(fullname,email,password,role) VALUES(?,?,?,?)');
  $stmt->bind_param('ssss',$name,$email,$hash,$role); $stmt->execute();
  $users[$role]=['id'=>(int)$db->insert_id,'email'=>$email,'fullname'=>$name,'role'=>$role]; $stmt->close();
 }
} catch(Throwable $e) { echo htmlspecialchars($e->getMessage(),ENT_QUOTES,'UTF-8'); exit; }
class Blocked extends RuntimeException {}
function check(bool $ok,string $msg): void {if(!$ok) throw new RuntimeException($msg);}
function blocked(string $msg): void {throw new Blocked($msg);}
function jar(): string {global $jars; $p=tempnam(sys_get_temp_dir(),'regit_'); if($p===false) throw new Blocked('Không tạo được cookie jar.'); $jars[]=$p;return $p;}
function makeRequest(string $url,string $jar,?array $post=null): CurlHandle { $c=curl_init($url);if($c===false) throw new Blocked('Không khởi tạo được cURL.');curl_setopt_array($c,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_HEADER=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_COOKIEFILE=>$jar,CURLOPT_COOKIEJAR=>$jar,CURLOPT_TIMEOUT=>15,CURLOPT_CONNECTTIMEOUT=>5]);if($post!==null){curl_setopt($c,CURLOPT_POST,true);curl_setopt($c,CURLOPT_POSTFIELDS,http_build_query($post));}return $c; }
function unpackHttp(CurlHandle $c,string|false $raw): array {if($raw===false) throw new Blocked('HTTP không chạy được: '.curl_error($c));$n=curl_getinfo($c,CURLINFO_HEADER_SIZE);$status=curl_getinfo($c,CURLINFO_HTTP_CODE);return ['status'=>$status,'header'=>substr($raw,0,$n),'body'=>substr($raw,$n),'cookies'=>curl_getinfo($c,CURLINFO_COOKIELIST)?:[]];}
function request(string $url,string $jar,?array $post=null): array { $c=makeRequest($url,$jar,$post);try{return unpackHttp($c,curl_exec($c));}finally{curl_setopt($c,CURLOPT_COOKIELIST,'FLUSH');curl_close($c);unset($c);} }
function formData(string $page, string $cookie, array $values): array {
    global $base;
    $r = request($base . $page, $cookie);
    if ($r['status'] !== 200) {
        throw new Blocked('Không mở được biểu mẫu ' . $page . ' (HTTP ' . $r['status'] . ').');
    }
    $dom = new DOMDocument();
    if (!@$dom->loadHTML('<?xml encoding="UTF-8">' . $r['body'])) {
        throw new Blocked('Không đọc được HTML của ' . $page);
    }
    $xp = new DOMXPath($dom);
    $forms = $xp->query('//form');
    if ($forms === false) throw new Blocked('Không đọc được danh sách form.');
    foreach ($forms as $form) {
        if (!($form instanceof DOMElement)) continue;
        $names = [];
        $data = [];
        $elements = $xp->query('.//input|.//button', $form);
        if ($elements === false) continue;
        foreach ($elements as $el) {
            if (!($el instanceof DOMElement)) continue;
            $name = $el->getAttribute('name');
            if ($name === '' || $el->hasAttribute('disabled')) continue;
            $names[] = $name;
            $type = strtolower($el->getAttribute('type'));
            if ($type === 'hidden') {
                $data[$name] = $el->getAttribute('value');
            } elseif ($type === 'submit' || ($el->tagName === 'button' && $type === '')) {
                $data[$name] = $el->getAttribute('value') ?: '1';
            }
        }
        if (count(array_diff(array_keys($values), $names)) !== 0) continue;
        if (strtolower($form->getAttribute('method')) !== 'post') continue;
        $action = $form->getAttribute('action');
        if ($action !== '' && !in_array($action, [$page, './'.$page, basename($page)], true)) {
            throw new Blocked('Form có action khác dự kiến: cần kiểm tra mã nguồn.');
        }
        return array_replace($data, $values);
    }
    throw new Blocked('Không tìm thấy form có các trường ' . implode(', ', array_keys($values)) . ' tại ' . $page . '.');
}
function logCase(int $n, string $name, callable $fn): void {
    global $tests;
    $id = 'IT-LOG' . str_pad((string)$n, 2, '0', STR_PAD_LEFT) . ' - ' . $name;
    try {
        $detail = $fn();
        $status = 'PASS';
    } catch (Blocked $e) {
        $status = 'FAIL'; $detail = 'Không xác minh được: '.$e->getMessage();
    } catch (Throwable $e) {
        $status = 'FAIL'; $detail = $e->getMessage();
    }
    $tests[] = ['name'=>$id, 'status'=>$status, 'detail'=>$detail];
}
function visibleText(array $r): string {
    $dom = new DOMDocument();
    if (!@$dom->loadHTML('<?xml encoding="UTF-8">'.$r['body'])) return '';
    $xp = new DOMXPath($dom);
    $nodes = $xp->query('//script|//style|//head|//template');
    if ($nodes !== false) {
        foreach (iterator_to_array($nodes) as $node) {
            if ($node instanceof DOMNode && $node->parentNode) $node->parentNode->removeChild($node);
        }
    }
    return html_entity_decode($dom->textContent, ENT_QUOTES, 'UTF-8');
}
function target(array $r): string {
    return preg_match('/^Location:\s*([^\r\n]+)/mi',$r['header'],$m) ? basename((string)parse_url(trim($m[1]),PHP_URL_PATH)) : '';
}
function loginRequest(string $j,string $email,string $password): array {
    global $base;
    $payload=formData('login.php',$j,['email'=>$email,'password'=>$password]);
    return request($base.'login.php',$j,$payload);
}
function rawSession(array $r,string $scope): string {
    global $scopes;
    $c=$scopes[$scope];
    check($c['handler']==='files' && $c['serializer']==='php' && !str_contains($c['path'],';'),'Cấu hình lưu session chưa được hỗ trợ.');
    foreach($r['cookies'] as $line) {
        $p=explode("\t",$line);
        if(count($p)<7 || $p[5]!==$c['name']) continue;
        check(preg_match('/^[a-zA-Z0-9,-]{1,128}$/D',$p[6])===1,'Cookie session không hợp lệ.');
        $file=rtrim($c['path'],'/\\').DIRECTORY_SEPARATOR.'sess_'.$p[6];
        if(!is_file($file)) return '';
        $raw=file_get_contents($file); check($raw!==false,'Không đọc được session.'); return $raw;
    }
    return '';
}
function hasField(string $raw,string $key,mixed $value): bool {
    return preg_match('/(?:^|[;}])'.preg_quote($key,'/').'\|'.preg_quote(serialize($value),'/').'/',$raw)===1;
}
function authenticated(string $raw): bool {return preg_match('/(?:^|[;}])user_id\|(?:i:[1-9]\d*;|s:\d+:"[1-9]\d*";)/',$raw)===1;}
function verifyUser(array $r,string $role): void {
    global $users;
    $scope=$role==='customer'?'customer':'office'; $u=$users[$role]; $raw=rawSession($r,$scope);
    foreach(['user_id'=>$u['id'],'role'=>$role,'fullname'=>$u['fullname'],'email'=>$u['email']] as $key=>$value) check(hasField($raw,$key,$value),'Phiên không khớp trường '.$key.' của '.$role.'.');
}
function successLogin(string $role,?string $j=null,?string $email=null): array {
    global $users,$pw;
    $j=$j??jar(); $r=loginRequest($j,$email??$users[$role]['email'],$pw);
    $expected=['customer'=>'index.php','admin'=>'admin_users.php','staff'=>'staff_dashboard.php'][$role];
    check(in_array($r['status'],[302,303],true)&&target($r)===$expected,'Chuyển hướng không đúng: HTTP '.$r['status'].' / '.target($r));
    verifyUser($r,$role); return [$j,$r];
}
function rejectLogin(string $email,string $password,string $message,?string $j=null): string {
    $j=$j??jar(); $r=loginRequest($j,$email,$password);
    check($r['status']===200 && str_contains(visibleText($r),$message),'Không nhận được thông báo mong đợi: '.$message.' (HTTP '.$r['status'].').');
    foreach(['customer','office'] as $s) check(!authenticated(rawSession($r,$s)),'Phát sinh phiên đăng nhập ngoài mong đợi.');
    return $message.' Không tạo phiên xác thực.';
}
function denied(array $r): bool {
    return in_array($r['status'],[401,403],true) || (in_array($r['status'],[301,302,303,307,308],true)&&in_array(target($r),['login.php','index.php'],true));
}
function cartValue(string $raw): string {
    if(preg_match('/(?:^|[;}])cart\|(a:[1-9]\d*:\{.*?\})(?=[A-Za-z_][A-Za-z0-9_]*\||$)/s',$raw,$m)) return $m[1];
    return '';
}
$e=$users['customer']['email']; $required='Vui lòng nhập đầy đủ thông tin!';
logCase(1,'Không nhập email',fn()=>rejectLogin('',$pw,$required));
logCase(2,'Không nhập mật khẩu',fn()=>rejectLogin($e,'',$required));
logCase(3,'Không nhập toàn bộ thông tin',fn()=>rejectLogin('','',$required));
logCase(4,'Email sai định dạng',fn()=>rejectLogin('abc@',$pw,'Địa chỉ email không hợp lệ!'));
logCase(5,'Email chỉ chứa khoảng trắng',fn()=>rejectLogin('   ',$pw,$required));
logCase(6,'Email không tồn tại',fn()=>rejectLogin($run.'-missing@example.com',$pw,'Email không tồn tại!'));
logCase(7,'Sai mật khẩu',fn()=>rejectLogin($e,$pw.'wrong','Sai mật khẩu!'));
logCase(8,'Đăng nhập bằng tài khoản khách hàng',function(){successLogin('customer');return 'Xác thực đúng tài khoản customer; chuyển đến index.php.';});
logCase(9,'Đăng nhập bằng tài khoản quản trị viên',function(){successLogin('admin');return 'Xác thực đúng tài khoản admin; chuyển đến admin_users.php.';});
logCase(10,'Đăng nhập bằng tài khoản nhân viên',function(){successLogin('staff');return 'Xác thực đúng tài khoản staff; chuyển đến staff_dashboard.php.';});
logCase(11,'Email có khoảng trắng đầu và cuối',function()use($e){successLogin('customer',null,' '.$e.' ');return 'Email được chuẩn hóa; xác thực đúng tài khoản.';});
logCase(12,'Phân biệt chữ hoa và chữ thường trong mật khẩu',fn()=>rejectLogin($e,strtolower($pw),'Sai mật khẩu!'));
logCase(13,'Đăng nhập lại sau khi nhập sai mật khẩu',function()use($e,$pw){$j=jar();rejectLogin($e,$pw.'wrong','Sai mật khẩu!',$j);successLogin('customer',$j);return 'Lần đầu bị từ chối; lần sau tạo đúng phiên.';});
logCase(14,'Kiểm tra thông tin phiên đăng nhập',function(){successLogin('customer');return 'ID, họ tên, email và role trong phiên khớp MySQL.';});
logCase(15,'Duy trì phiên khi chuyển trang',function()use($base,$cfg){[$j]=successLogin('customer');foreach(['index.php',$cfg['product'],$cfg['cart'],'index.php'] as $p){$r=request($base.$p,$j);check($r['status']===200,'Không mở được '.$p.'; HTTP '.$r['status']);verifyUser($r,'customer');}return 'Phiên đúng tài khoản qua các trang.';});
logCase(16,'Giữ giỏ hàng khi đăng nhập',function()use($base,$cfg){
    global $db;
    $product = $db->query('SELECT id, name FROM products WHERE id > 0 ORDER BY id LIMIT 1')->fetch_assoc();
    check(is_array($product), 'Không có sản phẩm thử nghiệm trong bảng products.');
    $id = (int)$product['id'];
    $j = jar();
    $guest = request($base.$cfg['cart'], $j);
    check($guest['status'] === 200, 'Không mở được giỏ hàng khách.');
    check(!authenticated(rawSession($guest, 'customer')), 'Phiên khách đã đăng nhập ngoài dự kiến.');
    for ($qty = 1; $qty <= 2; $qty++) {
        $r = request($base.$cfg['cart'], $j, ['add_to_cart_id' => $id]);
        check($r['status'] === 200 && trim($r['body']) === (string)$qty, 'Thêm sản phẩm thất bại hoặc số lượng phản hồi không đúng: HTTP '.$r['status']);
    }
    $guest = request($base.$cfg['cart'], $j);
    check($guest['status'] === 200, 'Không đọc được giỏ hàng trước đăng nhập.');
    $before = cartValue(rawSession($guest, 'customer'));
    check($before === serialize([$id => 2]), 'Giỏ khách chưa chứa đúng sản phẩm và số lượng 2.');
    successLogin('customer', $j);
    $afterResponse = request($base.$cfg['cart'], $j);
    check($afterResponse['status'] === 200, 'Không mở được giỏ sau đăng nhập.');
    verifyUser($afterResponse, 'customer');
    $after = cartValue(rawSession($afterResponse, 'customer'));
    check($after === $before, 'Sản phẩm hoặc số lượng trong giỏ thay đổi sau đăng nhập.');
    return 'Sản phẩm '.$product['name'].' (ID '.$id.') được giữ nguyên số lượng 2 sau khi đăng nhập.';
});
logCase(17,'Giới hạn quyền truy cập của khách hàng',function()use($base,$cfg){[$j]=successLogin('customer');check(denied(request($base.$cfg['admin'],$j)),'Chưa xác nhận trang quản trị bị chặn.');return 'Trang quản trị từ chối tài khoản customer.';});
logCase(18,'Chuyển từ khách hàng sang quản trị viên',function(){[$j]=successLogin('customer');[, $r]=successLogin('admin',$j);check(!authenticated(rawSession($r,'customer')),'Phiên customer cũ còn hiệu lực.');return 'Phiên admin đúng; phiên customer cũ không còn xác thực.';});
logCase(19,'Chuyển từ quản trị viên sang khách hàng',function()use($base,$cfg){[$j]=successLogin('admin');[, $r]=successLogin('customer',$j);check(!authenticated(rawSession($r,'office')),'Phiên office cũ còn hiệu lực.');check(denied(request($base.$cfg['admin'],$j)),'Trang quản trị chưa từ chối truy cập.');return 'Phiên customer đúng; phiên office cũ không còn xác thực; quản trị bị chặn.';});
logCase(20,'Đăng xuất và kết thúc phiên',function()use($base,$cfg){[$j]=successLogin('admin');$r=request($base.$cfg['logout'],$j);check($r['status']>=200&&$r['status']<400,'Logout HTTP '.$r['status']);$r=request($base.$cfg['admin'],$j);check(denied($r),'Trang quản trị chưa chặn sau đăng xuất.');check(!authenticated(rawSession($r,'office')),'Phiên office còn hiệu lực.');return 'Phiên office bị hủy, trang quản trị từ chối truy cập.';});
foreach($jars as $j) if(is_file($j)) unlink($j);
foreach($users as $u) { $stmt=$db->prepare('DELETE FROM users WHERE id=? AND email=?');$id=$u['id'];$mail=$u['email'];$stmt->bind_param('is',$id,$mail);$stmt->execute();$stmt->close(); }
vdp_render($title,$tests);
