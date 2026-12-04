<?php
declare(strict_types=1);
require_once __DIR__ . '/test_helper_fixed.php';

$title = 'KIỂM THỬ CHỨC NĂNG ĐĂNG KÝ TÀI KHOẢN';
$cfg = [
    'register' => 'register.php',
    'login' => 'login.php',
    'admin' => 'admin_users.php',
    'session_id_key' => 'user_id',
    'admin_allowed_marker' => '',
    'account' => 'index.php',
];
if (PHP_SAPI === 'cli' || !in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) {
    http_response_code(403);
    exit('Chỉ chạy qua localhost.');
}
header('Content-Type: text/html; charset=UTF-8');
set_time_limit(240);
function regStop(string $message): void {
    echo '<p>' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</p>';
    exit;
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    echo '<meta charset="utf-8"><h2>KIỂM THỬ CHỨC NĂNG ĐĂNG KÝ TÀI KHOẢN</h2><p>Chỉ chạy trên bản sao website kết nối CSDL shop_db_test. Tạo và giữ tài khoản thử nghiệm để đối chiếu.</p><form method="post"><button type="submit" name="run" value="1">Chạy 19 Test Case</button></form>';
    exit;
}
if (!extension_loaded('curl') || !extension_loaded('mysqli') || !class_exists('DOMDocument')) {
    regStop('Cần bật cURL, MySQLi và DOM.');
}
try {
    $db = vdp_db();
    if (!$db instanceof mysqli) throw new RuntimeException('Không kết nối được MySQL.');
    $db->set_charset('utf8mb4');
    $dbName = (string)$db->query('SELECT DATABASE()')->fetch_row()[0];
    if ($dbName !== 'shop_db_test') throw new RuntimeException('CSDL hiện tại: '.$dbName.'. Chỉ chạy trên bản sao shop_db_test.');
    $db->query('SELECT id, fullname, email, password, role FROM users LIMIT 0');
    require_once __DIR__ . '/config/session.php';
    vd_session_start('customer');
    $customerSessionName = session_name();
    $customerSessionPath = session_save_path() ?: sys_get_temp_dir();
    $customerSessionHandler = (string)ini_get('session.save_handler');
    $customerSerializer = (string)ini_get('session.serialize_handler');
    session_write_close();
} catch (Throwable $e) { regStop($e->getMessage()); }
$port=(int)($_SERVER['SERVER_PORT']??80);
$base='http://127.0.0.1'.($port===80?'':':'.$port).rtrim(str_replace('\\','/',dirname($_SERVER['SCRIPT_NAME'])),'/').'/';
$run='itreg'.date('YmdHis').bin2hex(random_bytes(3));
$pw='TestReg!2026#'; $tests=[]; $jars=[];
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
function emailFor(int|string $n): string {global $run;return $run.'-'.$n.'@example.com';}
function nameFor(int|string $n): string {global $run;return 'Nguyễn An '.$run.'-'.$n;}
function regPayload(string $cookie,string $name,string $email,string $password): array {global $cfg;return formData($cfg['register'],$cookie,['fullname'=>$name,'email'=>$email,'password'=>$password]);}
function validHttp(array $r): void {if(in_array($r['status'],[404,405,429,503],true)||$r['status']===0)blocked('Endpoint không sẵn sàng, HTTP '.$r['status']);check(in_array($r['status'],[200,201,302,303,400,409,422],true),'HTTP ngoài dự kiến: '.$r['status']);}
function reg(string $name,string $email,?string $password=null,?string $cookie=null): array {global $cfg,$base,$pw;$cookie=$cookie??jar();$r=request($base.$cfg['register'],$cookie,regPayload($cookie,$name,$email,$password??$pw));validHttp($r);return $r;}
function login(string $email,?string $cookie=null): array {global $cfg,$base,$pw;$cookie=$cookie??jar();$r=request($base.$cfg['login'],$cookie,formData($cfg['login'],$cookie,['email'=>$email,'password'=>$pw]));validHttp($r);return [$cookie,$r];}
function rows(string $email): array {global $db;$s=$db->prepare('SELECT id,fullname,email,password,role,created_at FROM users WHERE email=?');$s->bind_param('s',$email);$s->execute();$a=$s->get_result()->fetch_all(MYSQLI_ASSOC);$s->close();return $a;}
function totalUsers(): int {global $db;return (int)$db->query('SELECT COUNT(*) FROM users')->fetch_row()[0];}
function one(string $email): array {$a=rows($email);check(count($a)===1,'Số bản ghi theo email: '.count($a).' (mong đợi 1).');return $a[0];}
function newUser(int|string $n,?string $name=null): array {global $pw,$cfg;$e=emailFor($n);$name=$name??nameFor($n);$r=reg($name,$e);check($r['status']<500,'Đăng ký HTTP '.$r['status']);$u=one($e);check($u['fullname']===$name,'Họ tên trong DB không khớp.');check(strtolower($u['email'])===strtolower($e),'Email trong DB không khớp.');return $u;}
function sessionHasId(array $response, int|string $id): bool {
    global $customerSessionName, $customerSessionPath, $customerSessionHandler, $customerSerializer;
    $sid = null;
    foreach ($response['cookies'] as $line) {
        $parts = explode("\t", $line);
        if (count($parts) >= 7 && $parts[5] === $customerSessionName) {
            $sid = $parts[6];
        }
    }
    check(is_string($sid) && preg_match('/^[a-zA-Z0-9,-]{1,128}$/D', $sid) === 1,
        'Không nhận được cookie phiên khách hàng: '.$customerSessionName);
    if ($customerSessionHandler !== 'files' || $customerSerializer !== 'php' || str_contains($customerSessionPath, ';')) {
        blocked('Bộ test chưa hỗ trợ cấu hình lưu session này.');
    }
    $file = rtrim($customerSessionPath, '/\\').DIRECTORY_SEPARATOR.'sess_'.$sid;
    if (!is_readable($file)) blocked('Không đọc được phiên khách hàng vừa tạo.');
    $raw = file_get_contents($file);
    if ($raw === false) blocked('Không đọc được dữ liệu phiên khách hàng.');
    $v = preg_quote((string)$id, '/');
    return preg_match('/(?:^|[;}])user_id\|i:'.$v.';/', $raw) === 1
        && preg_match('/(?:^|[;}])role\|s:8:"customer";/', $raw) === 1;
}
function verifiedLogin(array $u): array {
    [$j, $r] = login($u['email']);
    check(in_array($r['status'], [302,303], true), 'Đăng nhập không chuyển hướng; HTTP '.$r['status']);
    check(preg_match('~^Location:\s*(?:[^\r\n]*/)?index\.php(?:[?#][^\r\n]*)?\s*$~mi', $r['header']) === 1,
        'Đăng nhập không chuyển đến index.php.');
    check(sessionHasId($r, $u['id']), 'Phiên khách hàng không chứa đúng ID và role.');
    return [$j, $r];
}

function regCase(int $n, string $name, callable $fn): void {
    global $tests;
    $id = 'IT-REG' . str_pad((string)$n, 2, '0', STR_PAD_LEFT) . ' - ' . $name;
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
function rejectRegistration(string $name,string $email,string $password,string $pattern): string {
    $before = totalUsers();
    $r = reg($name,$email,$password);
    $after = totalUsers();
    check($before === $after, 'Số bản ghi users thay đổi: '.$before.' → '.$after);
    if (!preg_match($pattern,visibleText($r))) {
        blocked('DB không tạo tài khoản mới; chưa xác nhận được thông báo trên giao diện (HTTP '.$r['status'].').');
    }
    return 'Không tạo tài khoản; tìm thấy thông báo từ chối trong phản hồi HTTP '.$r['status'].'.';
}
function needUser(int $n): array {
    $a = rows(emailFor($n));
    if (count($a)!==1) blocked('Tài khoản tiên quyết chưa được tạo thành công.');
    return $a[0];
}
$required = '~Vui lòng nhập|không được để trống|bắt buộc|đầy đủ thông tin|không được bỏ trống~iu';
$emailInvalid = '~email.{0,60}(không hợp lệ|sai định dạng)|địa chỉ email.{0,60}không hợp lệ~iu';
$duplicate = '~email.{0,100}(đã tồn tại|đã được sử dụng|đã đăng ký)|đã tồn tại.{0,100}email~isu';
regCase(1,'Không nhập họ tên',fn()=>rejectRegistration('',emailFor(1),$pw,$required));
regCase(2,'Không nhập email',fn()=>rejectRegistration(nameFor(2),'',$pw,$required));
regCase(3,'Không nhập mật khẩu',fn()=>rejectRegistration(nameFor(3),emailFor(3),'',$required));
regCase(4,'Không nhập toàn bộ thông tin',fn()=>rejectRegistration('','','',$required));
regCase(5,'Nhập email sai định dạng',fn()=>rejectRegistration(nameFor(5),$run.'@',$pw,$emailInvalid));
regCase(6,'Họ tên chỉ chứa khoảng trắng',fn()=>rejectRegistration('   ',emailFor(6),$pw,$required));
regCase(7,'Đăng ký với thông tin hợp lệ',function(){
    $u=newUser(7); return 'Tạo đúng một tài khoản, ID '.$u['id'].', họ tên và email khớp.';
});
regCase(8,'Đăng ký bằng email đã tồn tại',function()use($pw,$duplicate){
    $u=needUser(7); $note=rejectRegistration(nameFor(8),$u['email'],$pw,$duplicate);
    check(one($u['email'])===$u,'Bản ghi cũ bị thay đổi.'); return $note.' Tài khoản cũ giữ nguyên.';
});
regCase(9,'Email có khoảng trắng đầu và cuối',function(){
    $e=emailFor(9); reg(nameFor(9),' '.$e.' '); $u=one($e);
    check($u['email']===$e,'Email chưa được chuẩn hóa.'); return 'Email lưu trong DB không còn khoảng trắng.';
});
regCase(10,'Họ tên tiếng Việt có dấu',function(){
    $u=newUser(10,'Nguyễn Văn An');return 'Đã lưu chính xác họ tên: '.$u['fullname'];
});
regCase(11,'Họ tên có dấu nháy',function(){
    $u=newUser(11,"An O'Neil");return 'Đã lưu chính xác họ tên: '.$u['fullname'];
});
regCase(12,'Đăng ký nhiều tài khoản khác nhau',function(){
    $a=newUser('12a');$b=newUser('12b');check($a['id']!==$b['id'],'Hai tài khoản trùng ID.');return 'Hai ID độc lập: '.$a['id'].' và '.$b['id'];
});
regCase(13,'Đăng ký lại thông tin vừa sử dụng',function()use($pw,$duplicate){
    $u=newUser(13);$note=rejectRegistration($u['fullname'],$u['email'],$pw,$duplicate);
    check(one($u['email'])===$u,'Bản ghi cũ thay đổi.');return $note;
});
regCase(14,'Kiểm tra lưu thông tin tài khoản',function(){
    $u=needUser(7);check($u['fullname']===nameFor(7)&&$u['email']===emailFor(7),'Họ tên hoặc email không khớp.');return 'Dữ liệu MySQL khớp với dữ liệu gửi đăng ký.';
});
regCase(15,'Kiểm tra mật khẩu sau đăng ký',function()use($pw){
    $u=needUser(7);check($u['password']!==$pw&&password_verify($pw,$u['password']),'Mật khẩu không được băm đúng.');return 'Mật khẩu trong DB là hash xác thực được; không lưu nguyên văn.';
});
regCase(16,'Kiểm tra vai trò tài khoản mới',function(){
    $u=needUser(7);check($u['role']==='customer','Role không phải customer.');return 'Vai trò lưu trong MySQL: customer.';
});
regCase(17,'Chuyển hướng sau đăng ký',function()use($cfg){
    $e=emailFor(17);$r=reg(nameFor(17),$e);one($e);
    if(in_array($r['status'],[301,302,303,307,308],true)&&preg_match('/^Location:\s*([^\r\n]+)/mi',$r['header'],$m)){
        $target=trim($m[1]);
        check(preg_match('~(?:^|/)login\.php(?:[?#]|$)~i',$target)===1,'Trang chuyển hướng không phải login.php: '.$target);
        return 'Tài khoản được tạo; chuyển hướng: '.$target;
    }
    blocked('Đã tạo tài khoản; chưa xác nhận được chuyển hướng trình duyệt.');
});
regCase(18,'Đăng nhập bằng tài khoản vừa đăng ký',function(){
    $u=needUser(7);verifiedLogin($u);return 'Phiên đăng nhập chứa đúng ID '.$u['id'].' của tài khoản mới.';
});
regCase(19,'Kiểm tra quyền tài khoản vừa đăng ký',function()use($cfg,$base){
    $u=needUser(7);check($u['role']==='customer','Role không đúng.');[$j,$r]=verifiedLogin($u);
    $admin=request($base.$cfg['admin'],$j);
    $denied=in_array($admin['status'],[401,403],true);
    if(in_array($admin['status'],[301,302,303,307,308],true)&&preg_match('/^Location:\s*([^\r\n]+)/mi',$admin['header'],$m)){
        $denied=preg_match('~(?:^|/)(?:login|index)\.php(?:[?#]|$)~i',trim($m[1]))===1;
    }
    if(!$denied&&$cfg['admin_allowed_marker']!==''&&str_contains($admin['body'],$cfg['admin_allowed_marker']))check(false,'Tài khoản customer truy cập được nội dung quản trị.');
    if(!$denied)check(false,'Không xác nhận được trang quản trị từ chối truy cập; HTTP '.$admin['status'].'.');
    if($cfg['account']==='')blocked('Đã xác nhận admin bị chặn. Cần cấu hình trang khách hàng được bảo vệ để kiểm tra đủ hai quyền.');
    $account=request($base.$cfg['account'],$j);check($account['status']===200,'Không mở được trang chủ khách hàng.');
    check(sessionHasId($account,$u['id']), 'Phiên khách hàng không còn đúng ID sau khi chuyển trang.');
    return 'Phiên chứa đúng ID và role customer, trang chủ HTTP 200, trang quản trị từ chối truy cập.';
});
foreach($jars as $j) if(is_file($j)) unlink($j);
vdp_render($title,$tests);
