<?php
require_once __DIR__ . '/login_logic.php';
$hash = password_hash('Test123!', PASSWORD_DEFAULT);
$required = 'Vui lòng nhập đầy đủ thông tin!';
$tests = [
 ['UT-LOG01','Email rỗng','A', vdp_login_validate('', 'Test123!')['error'] === $required],
 ['UT-LOG02','Mật khẩu rỗng','A', vdp_login_validate('test@example.com', '')['error'] === $required],
 ['UT-LOG03','Email sai định dạng','A', vdp_login_validate('abc@', 'Test123!')['error'] === 'Địa chỉ email không hợp lệ!'],
 ['UT-LOG04','Email hợp lệ','N', vdp_login_validate('test@example.com', 'Test123!')['error'] === null],
 ['UT-LOG05','Chuẩn hóa email','N', vdp_login_validate('  test@example.com  ', 'Test123!') === ['email'=>'test@example.com','password'=>'Test123!','error'=>null]],
 ['UT-LOG06','Mật khẩu đúng','N', vdp_login_verify('Test123!', $hash) === true],
 ['UT-LOG07','Mật khẩu sai','A', vdp_login_verify('Wrong123!', $hash) === false],
 ['UT-LOG08','Phân quyền Customer','N', vdp_login_role('customer') === ['scope'=>'customer','otherScope'=>'office','redirect'=>'index.php']],
 ['UT-LOG09','Phân quyền Admin','N', vdp_login_role('admin') === ['scope'=>'office','otherScope'=>'customer','redirect'=>'admin_users.php']],
 ['UT-LOG10','Phân quyền Staff','N', vdp_login_role('staff') === ['scope'=>'office','otherScope'=>'customer','redirect'=>'staff_dashboard.php']],
 ['UT-LOG11','Vai trò không hợp lệ','A', vdp_login_role('unknown') === null],
];
$pass = count(array_filter($tests, function($t){return $t[3];}));
if (PHP_SAPI === 'cli') {
 foreach ($tests as $t) echo implode(' | ', array_slice($t,0,3)).' | '.($t[3]?'PASS':'FAIL').PHP_EOL;
 echo "$pass/".count($tests)." PASS\n"; exit($pass === count($tests)?0:1);
}
header('Content-Type: text/html; charset=UTF-8');
?>
<!doctype html><html lang="vi"><meta charset="utf-8"><title>Unit Test Login</title><style>body{font:16px Arial;max-width:950px;margin:40px auto;padding:15px}table{border-collapse:collapse;width:100%}td,th{border:1px solid #ccc;padding:12px;text-align:left}th{background:#14264b;color:white}.pass{color:green;font-weight:bold}.fail{color:red;font-weight:bold}</style><h1>UNIT TEST – LOGIN</h1><p>Kiểm thử độc lập: không sử dụng HTTP để gọi chức năng đăng nhập, không kết nối MySQL.</p><p>Total: <?=count($tests)?> | Passed: <?=$pass?> | Failed: <?=count($tests)-$pass?></p><table><tr><th>ID</th><th>Nội dung</th><th>Type</th><th>Result</th></tr><?php foreach($tests as $t): ?><tr><td><?=htmlspecialchars($t[0])?></td><td><?=htmlspecialchars($t[1])?></td><td><?=$t[2]?></td><td class="<?=$t[3]?'pass':'fail'?>"><?=$t[3]?'PASS':'FAIL'?></td></tr><?php endforeach; ?></table></html>
