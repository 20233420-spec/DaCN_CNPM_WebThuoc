<?php
require_once __DIR__ . '/orderprocessing_logic.php';
$tests = [];
function test_case($name, $type, $expected, callable $run) {
    global $tests;
    try { $actual = $run(); $pass = $actual === $expected; }
    catch (Throwable $e) { $pass = false; }
    $tests[] = ['UT-ORD'.str_pad((string)(count($tests)+1),2,'0',STR_PAD_LEFT),$name,$type,$pass?'PASS':'FAIL'];
}
foreach ([
 ['Chờ xác nhận → Đang chuẩn bị','N','pending','processing',true],
 ['Chờ xác nhận → Đã hủy','N','pending','cancelled',true],
 ['Đang chuẩn bị → Đang giao hàng','N','processing','shipping',true],
 ['Đang chuẩn bị → Đã hủy','N','processing','cancelled',true],
 ['Đang giao hàng → Hoàn thành','N','shipping','completed',true],
 ['Chờ xác nhận → Đang giao hàng','A','pending','shipping',false],
 ['Đang chuẩn bị → Hoàn thành','A','processing','completed',false],
 ['Đang giao hàng → Đã hủy','A','shipping','cancelled',false],
 ['Đã hoàn thành → Đang chuẩn bị','A','completed','processing',false],
 ['Đã hủy → Chờ xác nhận','A','cancelled','pending',false],
 ['Trạng thái hiện tại không hợp lệ','A','unknown','processing',false],
 ['Trạng thái mới không hợp lệ','A','pending','unknown',false],
 ['Trạng thái mới rỗng','A','pending','',false],
 ['Chuyển về chính trạng thái hiện tại','A','pending','pending',false],
 ['Chuyển từ trạng thái cũ Đã duyệt','N','Đã duyệt','shipping',true],
 ['Chuyển từ trạng thái cũ Chờ xử lý','N','Chờ xử lý','processing',true],
] as [$name,$type,$from,$to,$expected]) {
    test_case($name,$type,$expected,fn()=>vdp_order_can_transition($from,$to));
}
test_case('Chuẩn hóa Đã duyệt','N','processing',fn()=>vdp_order_normalize('Đã duyệt'));
test_case('Chuẩn hóa Chờ xử lý','N','pending',fn()=>vdp_order_normalize('Chờ xử lý'));
test_case('Giữ nguyên trạng thái chuẩn','N','shipping',fn()=>vdp_order_normalize('shipping'));
test_case('Loại bỏ khoảng trắng trạng thái mới','N','processing',fn()=>vdp_order_new_status('  processing  '));
$passed=count(array_filter($tests,fn($t)=>$t[3]==='PASS')); $total=count($tests); $failed=$total-$passed;
if(PHP_SAPI==='cli'){foreach($tests as $t) echo implode(' | ',$t).PHP_EOL; echo "Total: $total | Passed: $passed | Failed: $failed\n"; exit($failed?1:0);}
function esc($s){return htmlspecialchars($s,ENT_QUOTES,'UTF-8');}
?>
<!doctype html><html lang="vi"><head><meta charset="utf-8"><title>Unit Test – OrderProcessing</title><style>body{font:16px Arial;color:#18243a;margin:35px auto;max-width:960px;padding:0 16px}table{border-collapse:collapse;width:100%}th,td{border:1px solid #ddd;padding:10px;text-align:left}th{background:#142449;color:white}tr:nth-child(even){background:#f3f4f7}.PASS{color:green;font-weight:bold}.FAIL{color:#b91c1c;font-weight:bold}</style></head><body><h1>UNIT TEST – ORDER PROCESSING</h1><p>Kiểm thử độc lập: không gọi HTTP, không kết nối MySQL, không cập nhật đơn hàng thực tế.</p><p>Total: <?= $total ?> | Passed: <?= $passed ?> | Failed: <?= $failed ?></p><table><thead><tr><th>ID</th><th>Nội dung</th><th>Type</th><th>Result</th></tr></thead><tbody><?php foreach($tests as $t): ?><tr><?php foreach($t as $v): ?><td class="<?= esc($v) ?>"><?= esc($v) ?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody></table></body></html>
