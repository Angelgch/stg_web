<?php
require __DIR__ . '/inc/auth.php';
redirect(empty($_SESSION['uid']) ? 'login.php' : 'mensajes.php');
