<?php
require __DIR__ . '/inc/auth.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $uid = (int)($_SESSION['uid'] ?? 0);
    if ($uid) audit($uid, 'logout');
    cerrar_sesion();
}
redirect('login.php');
