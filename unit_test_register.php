<?php
require_once __DIR__ . '/register_logic.php';
$tests = [];
function runUnit(string $id, string $name, string $type, callable $test): void {
    global $tests;
    try { $ok = $test() === true; $detail = $ok ? 'Khớp kết quả mong đợi.' : 'Không khớp kết quả mong đợi.'; }
    catch (Throwable $e) { $ok = false; $detail = $e->getMessage(); }
    $tests[] = [$id, $name, $type, $ok ? 'PASS' : 'FAIL', $detail];
}
function validData(string $name='Nguyễn Văn A', string $email='test@example.com', string $password='Test123!'): array {
    return vdp_register_validate($name, $email, $password);
}
$missing = 'Vui lòng nhập đầy đủ thông tin!';
runUnit('UT-REG01','Họ tên rỗng','A',fn()=>validData('')['error']===$missing);
runUnit('UT-REG02','Email rỗng','A',fn()=>validData('Nguyễn Văn A','')['error']===$missing);
runUnit('UT-REG03','Mật khẩu rỗng','A',fn()=>validData('Nguyễn Văn A','test@example.com','')['error']===$missing);
runUnit('UT-REG04','Email hợp lệ','N',fn()=>validData()['error']===null);
runUnit('UT-REG05','Email sai định dạng','A',fn()=>validData('Nguyễn Văn A','abc@')['error']==='Địa chỉ email không hợp lệ!');
runUnit('UT-REG06','Chuẩn hóa họ tên','N',fn()=>validData('  Nguyễn Văn A  ')['fullname']==='Nguyễn Văn A');
runUnit('UT-REG07','Chuẩn hóa email','N',fn()=>validData('Nguyễn Văn A','  test@example.com  ')['email']==='test@example.com');
runUnit('UT-REG08','Băm mật khẩu','N',function(){ $h=vdp_register_account(validData())['password']; return $h!=='Test123!' && password_get_info($h)['algoName']==='bcrypt'; });
runUnit('UT-REG09','Xác thực mật khẩu đã băm','N',function(){ $h=vdp_register_account(validData())['password']; return password_verify('Test123!',$h) && !password_verify('Wrong123!',$h); });
runUnit('UT-REG10','Gán vai trò mặc định','N',fn()=>vdp_register_account(validData())['role']==='customer');
$pass=count(array_filter($tests,fn($t)=>$t[3]==='PASS')); $total=count($tests); $fail=$total-$pass;
if(PHP_SAPI==='cli'){foreach($tests as $t) echo implode(' | ',$t).PHP_EOL; echo "$pass/$total PASS\n"; exit($fail?1:0);}
function e($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
?><!doctype html><html lang="vi"><head><meta charset="utf-8"><title>Unit Test Register</title><style>body{font:15px Arial;background:#f3f5f9;color:#182435}main{max-width:1050px;margin:30px auto;background:white;padding:24px;border-radius:12px}h2{font-size:21px}.stats{display:flex;gap:12px}.stats div{flex:1;background:#edf1f6;padding:16px;border-radius:6px}strong{font-size:23px}table{width:100%;border-collapse:collapse;margin-top:22px}td,th{border:1px solid #d8dde5;padding:10px;text-align:left}th{background:#10105c;color:white}tr:nth-child(even){background:#f3f5f8}.PASS{color:#087443;font-weight:bold}.FAIL{color:#b91c1c;font-weight:bold}</style></head><body><main><h2>KIỂM THỬ ĐƠN VỊ – ĐĂNG KÝ TÀI KHOẢN</h2><div class="stats"><div><strong><?= $total ?></strong><br>Tổng Test Case</div><div><strong class="PASS"><?= $pass ?></strong><br>PASS</div><div><strong class="FAIL"><?= $fail ?></strong><br>FAIL</div><div><strong><?= round(100*$pass/$total,2) ?>%</strong><br>Tỷ lệ PASS</div></div><table><thead><tr><?php foreach(['ID','Test Case','Loại','Result','Chi tiết'] as $h):?><th><?= e($h) ?></th><?php endforeach;?></tr></thead><tbody><?php foreach($tests as $t):?><tr><?php foreach($t as $i=>$v):?><td class="<?= $i===3?e($v):'' ?>"><?= e($v) ?></td><?php endforeach;?></tr><?php endforeach;?></tbody></table><p>N: Normal; A: Abnormal; B: Boundary. Không sử dụng HTTP hoặc MySQL.</p></main></body></html>
