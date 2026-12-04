<?php
require_once __DIR__ . '/config/session.php';
vd_session_start('office');
vd_require_role(['admin','staff']);

if(!isset($_SESSION['user_id'])){
    header("Location: login.php?scope=office");
}

echo "Xin chào: ".$_SESSION['fullname']."<br>";
echo "Quyền: ".$_SESSION['role']."<br><br>";

if($_SESSION['role'] == "admin"){
    echo "Trang quản trị hệ thống";
}

elseif($_SESSION['role'] == "staff"){
    echo "Trang nhân viên";
}

else{
    echo "Trang khách hàng";
}
?>