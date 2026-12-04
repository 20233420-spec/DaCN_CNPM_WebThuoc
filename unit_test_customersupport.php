<?php
require_once __DIR__ . '/customersupport_logic.php';
// strlen is a test double for chat_text_length; fixtures use ASCII only.
$length = 'strlen';
$err = 'Tin nhắn phải có từ 1 đến 3.000 ký tự.';
$modeErr = 'Trạng thái không hợp lệ.';
$cases = [
['Quyền Admin','N',fn()=>vdp_support_role(7,'admin'),true],
['Quyền Staff','N',fn()=>vdp_support_role(7,'staff'),true],
['Từ chối Customer','A',fn()=>vdp_support_role(7,'customer'),false],
['Chưa đăng nhập','A',fn()=>vdp_support_role(0,'admin'),false],
['CSRF khớp','N',fn()=>vdp_support_csrf('token-a','token-a'),true],
['CSRF không khớp','A',fn()=>vdp_support_csrf('token-a','token-b'),false],
['CSRF phiên rỗng','A',fn()=>vdp_support_csrf('',''),false],
['Mã hội thoại hợp lệ','N',fn()=>vdp_support_id('12'),12],
['Mã hội thoại bằng 0','B',fn()=>vdp_support_id(0),0],
['Mã hội thoại âm','A',fn()=>vdp_support_id(-3),0],
['Tin nhắn rỗng','A',fn()=>vdp_support_message('',$length),['message'=>'','error'=>$err]],
['Tin nhắn toàn khoảng trắng','A',fn()=>vdp_support_message('   ',$length),['message'=>'','error'=>$err]],
['Tin nhắn hợp lệ','N',fn()=>vdp_support_message('Hello',$length),['message'=>'Hello','error'=>null]],
['Chuẩn hóa tin nhắn','N',fn()=>vdp_support_message('  Hello  ',$length),['message'=>'Hello','error'=>null]],
['Tin nhắn 1 ký tự','B',fn()=>vdp_support_message('A',$length),['message'=>'A','error'=>null]],
['Tin nhắn 3000 ký tự','B',fn()=>vdp_support_message(str_repeat('A',3000),$length),['message'=>str_repeat('A',3000),'error'=>null]],
['Tin nhắn 3001 ký tự','B',fn()=>vdp_support_message(str_repeat('A',3001),$length),['message'=>str_repeat('A',3001),'error'=>$err]],
['Chế độ bot','N',fn()=>vdp_support_mode('bot',7),['error'=>null,'assigned_to'=>null]],
['Chế độ human','N',fn()=>vdp_support_mode('human',7),['error'=>null,'assigned_to'=>7]],
['Chế độ closed','N',fn()=>vdp_support_mode('closed',7),['error'=>null,'assigned_to'=>null]],
['Chế độ không hợp lệ','A',fn()=>vdp_support_mode('unknown',7),['error'=>$modeErr,'assigned_to'=>null]],
];
$rows=[];$pass=0;
foreach($cases as $i=>$case){
    [$name,$type,$run,$expected]=$case;
    try {$ok=$run()===$expected;} catch(Throwable $e){$ok=false;}
    $pass+=(int)$ok;
    $rows[]=[sprintf('UT-CS%02d',$i+1),$name,$type,$ok?'PASS':'FAIL'];
}
$total=count($rows);$fail=$total-$pass;
if(PHP_SAPI==='cli'){
    foreach($rows as $row) echo implode(' | ',$row).PHP_EOL;
    echo "Total: $total | Passed: $pass | Failed: $fail".PHP_EOL;
    exit($fail?1:0);
}
?>
<!doctype html><html lang="vi"><head><meta charset="utf-8"><title>Unit Test Customer Support</title>
<style>body{font:16px Arial;color:#17233d;margin:30px auto;max-width:1000px;padding:0 15px}table{border-collapse:collapse;width:100%}td,th{border:1px solid #ccc;padding:9px;text-align:left}th{background:#142449;color:white}tr:nth-child(even){background:#f2f4f7}.PASS{color:green;font-weight:bold}.FAIL{color:red;font-weight:bold}</style></head><body>
<h1>UNIT TEST – CUSTOMER SUPPORT</h1>
<p>Kiểm thử độc lập: không gọi HTTP, không kết nối MySQL, không gửi tin nhắn thực tế. Dữ liệu độ dài dùng ASCII và hàm đếm giả lập.</p>
<p>Total: <?=$total?> | Passed: <?=$pass?> | Failed: <?=$fail?></p>
<table><tr><th>ID</th><th>Nội dung</th><th>Type</th><th>Result</th></tr>
<?php foreach($rows as $r): ?><tr><?php foreach($r as $v): ?><td class="<?=htmlspecialchars($v,ENT_QUOTES,'UTF-8')?>"><?=htmlspecialchars($v,ENT_QUOTES,'UTF-8')?></td><?php endforeach; ?></tr><?php endforeach; ?>
</table></body></html>
