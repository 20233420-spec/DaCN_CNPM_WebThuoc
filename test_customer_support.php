<?php
declare(strict_types=1);
require_once __DIR__.'/test_helper_fixed.php';
if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1','::1'], true)) { http_response_code(403); exit; }
header('Content-Type: text/html; charset=UTF-8');
set_time_limit(480);
$title='KIỂM THỬ TƯ VẤN VÀ HỖ TRỢ KHÁCH HÀNG';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
 echo '<meta charset="utf-8"><h2>'.$title.'</h2><p>Chỉ chạy với shop_db_test. Tạo yêu cầu tư vấn thử trực tiếp trong CSDL để kiểm tra tiếp nhận, cập nhật và phân quyền. Không gọi điện hoặc gửi Zalo. Có một yêu cầu AI thật; có thể sử dụng hạn mức API.</p><form method="post"><button name="run" value="1">Chạy 25 Test Case</button></form>'; exit;
}
$tests=[]; $jars=[]; $users=[]; $fixtures=[]; $chatFixtures=[];
$port=(int)($_SERVER['SERVER_PORT']??80);
$base='http://127.0.0.1'.($port===80?'':':'.$port).rtrim(str_replace('\\','/',dirname($_SERVER['SCRIPT_NAME'])),'/').'/';
$run='ITSUP'.date('YmdHis').bin2hex(random_bytes(4));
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

function tc(int $n,string $name,callable $f): void {global $tests;try{$detail=$f();$status='PASS';}catch(Throwable $e){$detail=$e->getMessage();$status='FAIL';}$tests[]=['name'=>sprintf('IT-SUP%02d - %s',$n,$name),'status'=>$status,'detail'=>$detail];}
function signin(string $role): string {global $users,$pw;$j=jar();req('login.php',$j);$r=req('login.php',$j,['email'=>$users[$role]['email'],'password'=>$pw,'login'=>1]);$dest=['customer'=>'index.php','admin'=>'admin_users.php','staff'=>'staff_dashboard.php'][$role];ck(in_array($r['status'],[302,303],true)&&basename((string)parse_url($r['location'],PHP_URL_PATH))===$dest,'Đăng nhập '.$role.' thất bại.');return $j;}

function page(string $role): string {return ['admin'=>'admin_users.php?view=consult','staff'=>'staff_dashboard.php?view=consult'][$role];}
function fixture(string $status='Chưa liên hệ',bool $default=false): array {
 global $db,$fixtures;
 do {$phone='000'.str_pad((string)random_int(0,9999999),7,'0',STR_PAD_LEFT);} while(rows('SELECT id FROM consult_requests WHERE phone=?',[$phone]));
 if($default) rows('INSERT INTO consult_requests(phone) VALUES(?)',[$phone]);
 else rows('INSERT INTO consult_requests(phone,status) VALUES(?,?)',[$phone,$status]);
 $f=['id'=>(int)$db->insert_id,'phone'=>$phone]; $fixtures[]=$f; return $f;
}
function stored(array $f): array {return rows('SELECT * FROM consult_requests WHERE id=? AND phone=?',[$f['id'],$f['phone']]);}
function assertStatus(array $f,string $status): void {$a=stored($f);ck(count($a)===1 && $a[0]['status']===$status,'Trạng thái MySQL không khớp: '.($a[0]['status']??'không tồn tại'));}
function rowText(array $r,array $f): ?string {
 ck($r['status']===200,'Trang quản lý trả HTTP '.$r['status']);
 $d=new DOMDocument();ck(@$d->loadHTML('<?xml encoding="UTF-8">'.$r['body']),'Không đọc được HTML');$x=new DOMXPath($d);
 foreach($x->query('//tr[td]') as $tr){$cells=$x->query('./td',$tr);if($cells->length<2)continue;
 if(ltrim(trim($cells->item(0)->textContent),'#')===(string)$f['id'] && trim($cells->item(1)->textContent)===$f['phone'])return preg_replace('/\s+/u',' ',trim($tr->textContent));}
 return null;
}
function visibleStatus(string $role,string $j,array $f,string $status): void {$t=rowText(req(page($role),$j),$f);ck($t!==null,'Không thấy đúng yêu cầu trong trang '.$role);ck(str_contains($t,$status),'Trang '.$role.' không hiển thị trạng thái '.$status);}
function change(string $role,string $j,array $f,string $action,string $expected): void {
 $r=req(page($role).'&'.$action.'='.$f['id'],$j);ck(in_array($r['status'],[302,303],true)&&str_contains($r['location'],'view=consult'),'Phản hồi cập nhật không đúng: HTTP '.$r['status']);assertStatus($f,$expected);visibleStatus($role,$j,$f,$expected);
}
function denied(array $r): bool {return in_array($r['status'],[401,403],true)||(in_array($r['status'],[301,302,303,307,308],true)&&in_array(basename((string)parse_url($r['location'],PHP_URL_PATH)),['login.php','index.php'],true));}
function chatHttp(string $page,string $j,?array $data=null): array {
 global $base;
 ck(in_array(explode('?',$page)[0],['chat_live_api.php','ai_chat.php','admin_chat_api.php'],true),'API không hợp lệ');
 $c=curl_init($base.$page);curl_setopt_array($c,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_COOKIEFILE=>$j,CURLOPT_COOKIEJAR=>$j,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>55]);
 if($data!==null)curl_setopt_array($c,[CURLOPT_POST=>true,CURLOPT_HTTPHEADER=>['Content-Type: application/json'],CURLOPT_POSTFIELDS=>json_encode((object)$data,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]);
 try{$raw=curl_exec($c);ck(is_string($raw),'HTTP: '.curl_error($c));return ['status'=>curl_getinfo($c,CURLINFO_HTTP_CODE),'json'=>json_decode($raw,true)];}finally{curl_setopt($c,CURLOPT_COOKIELIST,'FLUSH');curl_close($c);}
}
function chatOK(string $page,string $j,?array $data=null): array {
 $r=chatHttp($page,$j,$data);$d=$r['json'];ck($r['status']===200 && is_array($d)&&!empty($d['ok']),$page.' HTTP '.$r['status'].': '.(is_array($d)?($d['error']??'API không báo thành công'):'Không trả JSON'));return $d;
}
function live(string $j,string $action,?array $data=null,int $after=0): array {return chatOK('chat_live_api.php?action='.$action.($action==='poll'?'&after='.$after:''),$j,$data);}
function office(string $j,string $action,array $params=[],bool $post=false): array {
 if($post){$r=req('admin_chat.php',$j);ck($r['status']===200 && preg_match('/const\s+csrf\s*=\s*"([a-f0-9]+)"/i',$r['body'],$m)===1,'Không lấy được CSRF trang chat');$params['csrf']=$m[1];}
 return chatOK('admin_chat_api.php?action='.$action.(!$post&&$params?'&'.http_build_query($params):''),$j,$post?$params:null);
}
function conv(int $cid): array {$r=rows('SELECT * FROM chat_conversations WHERE id=?',[$cid]);ck(count($r)===1,'Không tìm thấy hội thoại trong MySQL');return $r[0];}
function msg(int $cid,string $sender,string $text): array {return rows('SELECT * FROM chat_messages WHERE conversation_id=? AND sender=? AND message=?',[$cid,$sender,$text]);}
function chatFixture(): array {
 global $run,$chatFixtures;
 $j=jar();$text=$run.'-'.bin2hex(random_bytes(6)).' Xin chào';
 live($j,'init');
 try{$d=live($j,'send',['message'=>$text]);}finally{
 $r=rows("SELECT c.id,c.visitor_token FROM chat_conversations c JOIN chat_messages m ON m.conversation_id=c.id WHERE m.sender='visitor' AND m.message=?",[$text]);
 if(count($r)===1)$chatFixtures[(int)$r[0]['id']]=$r[0]['visitor_token'];
 }
 ck(count($r)===1,'Không xác minh được hội thoại mới qua tin nhắn duy nhất');$cid=(int)$r[0]['id'];$mid=(int)($d['message_id']??0);$stored=msg($cid,'visitor',$text);ck(count($stored)===1 && $mid===(int)$stored[0]['id'],'Mã tin nhắn không khớp MySQL');return ['j'=>$j,'cid'=>$cid,'text'=>$text,'mid'=>$mid];
}
function containsMsg(array $d,string $sender,string $text,int $id=0): bool {foreach($d['messages']??[] as $m)if(($m['sender']??'')===$sender&&($m['message']??'')===$text&&(!$id||(int)$m['id']===$id))return true;return false;}
function setMode(string $j,array $f,string $mode,?int $uid): void {$d=office($j,'mode',['conversation_id'=>$f['cid'],'mode'=>$mode],true);$c=conv($f['cid']);ck(($d['mode']??'')===$mode && $c['status']===$mode && ($uid===null?$c['assigned_to']===null:(int)$c['assigned_to']===$uid),'Trạng thái hoặc người tiếp nhận không khớp');}

try {
 ck(extension_loaded('curl')&&class_exists('DOMDocument'),'Cần cURL và DOM.');$db=vdp_db();ck($db instanceof mysqli,'Không kết nối được MySQL.');ck($db->query('SELECT DATABASE()')->fetch_row()[0]==='shop_db_test','Chỉ chạy với shop_db_test.');$db->set_charset('utf8mb4');
 $pw='Test!'.bin2hex(random_bytes(12));
 foreach(['customer','admin','staff'] as $role){$email=strtolower($run).$role.'@example.com';rows('INSERT INTO users(fullname,email,password,role) VALUES(?,?,?,?)',[$run.$role,$email,password_hash($pw,PASSWORD_DEFAULT),$role]);$users[$role]=['id'=>$db->insert_id,'email'=>$email];}
 $admin=signin('admin');$staff=signin('staff');$customer=signin('customer');
 tc(1,'Trạng thái mặc định của yêu cầu tư vấn',function(){$f=fixture('Chưa liên hệ',true);assertStatus($f,'Chưa liên hệ');ck(!empty(stored($f)[0]['created_at']),'Thiếu ngày gửi');return 'CSDL đặt trạng thái chưa liên hệ và ngày tạo cho dữ liệu thử.';});
 tc(2,'Admin tiếp nhận yêu cầu tư vấn',function()use($admin){$f=fixture();visibleStatus('admin',$admin,$f,'Chưa liên hệ');return 'Admin thấy đúng mã yêu cầu, số điện thoại và trạng thái.';});
 tc(3,'Staff tiếp nhận yêu cầu tư vấn',function()use($staff){$f=fixture();visibleStatus('staff',$staff,$f,'Chưa liên hệ');return 'Staff thấy đúng yêu cầu mới.';});
 tc(4,'Admin đánh dấu đã liên hệ',function()use($admin){$f=fixture();change('admin',$admin,$f,'approve_consult','Đã liên hệ');return 'Trạng thái mới khớp giao diện và MySQL.';});
 tc(5,'Staff đánh dấu đã liên hệ',function()use($staff){$f=fixture();change('staff',$staff,$f,'approve_consult','Đã liên hệ');return 'Staff cập nhật thành công.';});
 tc(6,'Admin hủy trạng thái đã liên hệ',function()use($admin){$f=fixture('Đã liên hệ');change('admin',$admin,$f,'cancel_consult','Chưa liên hệ');return 'Trở về chưa liên hệ.';});
 tc(7,'Staff hủy trạng thái đã liên hệ',function()use($staff){$f=fixture('Đã liên hệ');change('staff',$staff,$f,'cancel_consult','Chưa liên hệ');return 'Trở về chưa liên hệ.';});
 tc(8,'Đồng bộ từ Admin sang Staff',function()use($admin,$staff){$f=fixture();visibleStatus('staff',$staff,$f,'Chưa liên hệ');change('admin',$admin,$f,'approve_consult','Đã liên hệ');visibleStatus('staff',$staff,$f,'Đã liên hệ');return 'Staff thấy trạng thái Admin vừa cập nhật.';});
 tc(9,'Đồng bộ từ Staff sang Admin',function()use($admin,$staff){$f=fixture('Đã liên hệ');visibleStatus('admin',$admin,$f,'Đã liên hệ');change('staff',$staff,$f,'cancel_consult','Chưa liên hệ');visibleStatus('admin',$admin,$f,'Chưa liên hệ');return 'Admin thấy trạng thái Staff vừa cập nhật.';});
 tc(10,'Admin xóa yêu cầu tư vấn',function()use($admin,$staff){$f=fixture();$other=fixture();visibleStatus('admin',$admin,$f,'Chưa liên hệ');$r=req(page('admin').'&delete_consult='.$f['id'],$admin);ck(in_array($r['status'],[302,303],true)&&str_contains($r['location'],'view=consult'),'Xóa không chuyển hướng đúng');ck(stored($f)===[],'Yêu cầu chưa bị xóa');foreach(['admin'=>$admin,'staff'=>$staff] as $role=>$j){ck(rowText(req(page($role),$j),$f)===null,'Yêu cầu vẫn hiển thị');visibleStatus($role,$j,$other,'Chưa liên hệ');}assertStatus($other,'Chưa liên hệ');return 'Chỉ yêu cầu được chọn bị xóa; hai trang đồng bộ.';});
 tc(11,'Khách hàng không truy cập trang quản lý tư vấn',function()use($customer){foreach(['admin','staff'] as $role)ck(denied(req(page($role),$customer)),'Chưa xác nhận chặn khách tại '.$role);return 'Cả hai trang từ chối customer.';});
 tc(12,'Khách chưa đăng nhập không truy cập quản lý tư vấn',function(){$j=jar();foreach(['admin','staff'] as $role)ck(denied(req(page($role),$j)),'Chưa xác nhận chặn khách vãng lai tại '.$role);return 'Cả hai trang từ chối phiên chưa xác thực.';});
 tc(13,'Khách hàng không được cập nhật hoặc xóa yêu cầu',function()use($customer){$f=fixture();foreach(['admin','staff'] as $role){ck(denied(req(page($role).'&approve_consult='.$f['id'],$customer)),'Không chặn cập nhật tại '.$role);assertStatus($f,'Chưa liên hệ');}ck(denied(req(page('admin').'&delete_consult='.$f['id'],$customer)),'Không chặn xóa');assertStatus($f,'Chưa liên hệ');return 'Yêu cầu không đổi và không bị xóa.';});

 tc(14,'Khách gửi câu hỏi đến hệ thống chat',function(){ $f=chatFixture();ck(conv($f['cid'])['status']==='bot','Hội thoại mới không ở chế độ bot');return 'API nhận câu hỏi, mã tin nhắn khớp MySQL.';});
 $aiFixture=null;$aiReply=null;
 tc(15,'Chatbot AI trả về phản hồi',function()use(&$aiFixture,&$aiReply){$aiFixture=chatFixture();$d=chatOK('ai_chat.php',$aiFixture['j'],['message'=>$aiFixture['text']]);$reply=trim((string)($d['reply']??''));ck($reply!==''&&($d['mode']??'bot')!=='human','Không nhận được phản hồi AI');$aiReply=(string)$d['reply'];return 'API AI trả phản hồi không rỗng; chưa đánh giá độ chính xác nội dung.';});
 tc(16,'Lưu lịch sử câu hỏi và phản hồi AI',function()use(&$aiFixture,&$aiReply){ck($aiFixture!==null&&$aiReply!==null,'Ca AI trước chưa thành công');$f=$aiFixture;$d=live($f['j'],'ai_reply',['message'=>$aiReply]);ck(!empty($d['accepted']),'API không chấp nhận lưu phản hồi');$m=msg($f['cid'],'ai',$aiReply);ck(count($m)===1&&(int)$m[0]['id']===(int)($d['message_id']??0),'Phản hồi AI chưa khớp MySQL');$h=live($f['j'],'init');ck(containsMsg($h,'visitor',$f['text'],$f['mid'])&&containsMsg($h,'ai',$aiReply,(int)$m[0]['id']),'Lịch sử tải lại thiếu tin nhắn');return 'Câu hỏi và phản hồi AI được lưu và tải lại.';});
 tc(17,'Khách yêu cầu nhân viên tư vấn',function(){ $f=chatFixture();$d=live($f['j'],'request_staff',[]);$c=conv($f['cid']);ck(($d['mode']??'')==='human'&&$c['status']==='human'&&$c['assigned_to']===null,'Chưa chuyển sang chờ nhân viên');return 'Hội thoại chuyển sang human, chưa có người tiếp nhận.';});
 foreach(['admin'=>18,'staff'=>19] as $role=>$n){tc($n,ucfirst($role).' tiếp nhận hội thoại',function()use($role,$admin,$staff,$users){$j=$role==='admin'?$admin:$staff;$f=chatFixture();live($f['j'],'request_staff',[]);$list=office($j,'list');$found=false;foreach($list['conversations']??[] as $c)if((int)$c['id']===$f['cid']&&$c['status']==='human')$found=true;ck($found,'Không thấy hội thoại chờ trong danh sách');setMode($j,$f,'human',(int)$users[$role]['id']);return 'Hội thoại được gán đúng tài khoản tiếp nhận.';});}
 $replyFixture=null;$staffReply=null;$replyId=0;
 tc(20,'Nhân viên gửi phản hồi',function()use($staff,$users,$run,&$replyFixture,&$staffReply,&$replyId){$replyFixture=chatFixture();$f=$replyFixture;live($f['j'],'request_staff',[]);setMode($staff,$f,'human',(int)$users['staff']['id']);$staffReply=$run.' Phản hồi thử nghiệm';$d=office($staff,'reply',['conversation_id'=>$f['cid'],'message'=>$staffReply],true);$replyId=(int)($d['message_id']??0);$m=msg($f['cid'],'staff',$staffReply);ck(count($m)===1&&(int)$m[0]['id']===$replyId&&(int)$m[0]['staff_id']===(int)$users['staff']['id'],'Phản hồi không khớp MySQL');return 'Tin nhắn nhân viên được lưu đúng hội thoại và người gửi.';});
 tc(21,'Khách nhận tin nhắn phản hồi',function()use(&$replyFixture,&$staffReply,&$replyId){ck($replyFixture!==null&&$staffReply!==null&&$replyId>0,'Ca gửi phản hồi trước chưa thành công');$f=$replyFixture;$d=live($f['j'],'poll',null,$f['mid']);ck(containsMsg($d,'staff',$staffReply,$replyId),'API khách không trả tin nhắn nhân viên');return 'API poll trả đúng phản hồi của nhân viên.';});
 tc(22,'Chuyển hội thoại về Chatbot AI',function()use($staff,$users){$f=chatFixture();setMode($staff,$f,'human',(int)$users['staff']['id']);setMode($staff,$f,'bot',null);ck((live($f['j'],'poll')['mode']??'')==='bot','Khách chưa nhận chế độ bot');return 'MySQL và API khách đồng bộ chế độ bot.';});
 tc(23,'Đóng hội thoại',function()use($admin){$f=chatFixture();setMode($admin,$f,'closed',null);ck((live($f['j'],'poll')['mode']??'')==='closed','Khách chưa nhận chế độ closed');return 'Hội thoại đóng, API khách nhận trạng thái mới.';});
 tc(24,'Kiểm tra riêng tư giữa hai hội thoại',function(){ $a=chatFixture();$b=chatFixture();ck($a['cid']!==$b['cid'],'Hai phiên dùng chung hội thoại');foreach([[$a,$b],[$b,$a]] as [$f,$other]){$d=live($f['j'],'init');ck(containsMsg($d,'visitor',$f['text'],$f['mid']),'Thiếu tin nhắn của chính phiên');ck(!containsMsg($d,'visitor',$other['text']),'Rò rỉ tin nhắn giữa hai phiên');}return 'Hai phiên độc lập; lịch sử không lẫn tin nhắn thử.';});
 tc(25,'Phân quyền API quản lý hội thoại',function()use($customer){$f=chatFixture();foreach([$customer,jar()] as $j){foreach([['admin_chat_api.php?action=list',null],['admin_chat_api.php?action=mode',['conversation_id'=>$f['cid'],'mode'=>'closed']]] as [$url,$data]){$r=chatHttp($url,$j,$data);ck(in_array($r['status'],[401,403],true),'API chưa trả 401/403 cho phiên không có quyền');}ck(conv($f['cid'])['status']==='bot','Hội thoại bị thay đổi trái quyền');}return 'API từ chối khách và phiên chưa đăng nhập; dữ liệu không đổi.';});

} catch(Throwable $e){echo htmlspecialchars('Không thể chuẩn bị kiểm thử: '.$e->getMessage(),ENT_QUOTES,'UTF-8');}
finally {
 if(isset($db) && $db instanceof mysqli){
 foreach($chatFixtures as $cid=>$token){try{$db->begin_transaction();if(rows('SELECT id FROM chat_conversations WHERE id=? AND visitor_token=? FOR UPDATE',[$cid,$token])){rows('DELETE FROM chat_messages WHERE conversation_id=?',[$cid]);rows('DELETE FROM chat_conversations WHERE id=? AND visitor_token=?',[$cid,$token]);}$db->commit();}catch(Throwable $e){$db->rollback();echo htmlspecialchars('Lỗi dọn hội thoại thử: '.$e->getMessage(),ENT_QUOTES,'UTF-8');}}
 foreach($fixtures as $f){try{rows('DELETE FROM consult_requests WHERE id=? AND phone=?',[$f['id'],$f['phone']]);}catch(Throwable $e){echo htmlspecialchars('Lỗi dọn yêu cầu thử: '.$e->getMessage(),ENT_QUOTES,'UTF-8');}}
 foreach($users as $u){try{rows('DELETE FROM users WHERE id=? AND email=?',[$u['id'],$u['email']]);}catch(Throwable $e){echo htmlspecialchars('Lỗi dọn tài khoản thử: '.$e->getMessage(),ENT_QUOTES,'UTF-8');}}
 }
 foreach($jars as $j)if(is_file($j))unlink($j);
}
if($tests)vdp_render($title,$tests);
