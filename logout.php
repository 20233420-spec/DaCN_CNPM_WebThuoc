<?php
require_once __DIR__ . '/config/session.php';
$scope = ($_GET['scope'] ?? '') === 'office' ? 'office' : 'customer';
vd_session_start($scope);
$_SESSION = [];
$p = session_get_cookie_params();
setcookie(session_name(), '', ['expires'=>time()-3600,'path'=>$p['path'],'secure'=>$p['secure'],'httponly'=>true,'samesite'=>'Lax']);
session_destroy();
header('Location: login.php' . ($scope === 'office' ? '?scope=office' : ''));
exit;
